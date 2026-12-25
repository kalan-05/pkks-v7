<?php
declare(strict_types=1);

require_once __DIR__ . '/json-storage.php';

function pkks_defaults(): array
{
    static $values;
    return $values ??= require __DIR__ . '/site-defaults.php';
}

function pkks_content_path(string $section): string
{
    if (!in_array($section, ['team', 'prices', 'services', 'organization', 'texts', 'payment'], true)) {
        throw new InvalidArgumentException('Неизвестный раздел.');
    }
    return dirname(__DIR__) . '/data/' . $section . '.json';
}

function pkks_content(string $section): array
{
    $path = pkks_content_path($section);
    $initial = pkks_defaults()[$section] ?? null;
    if ($initial !== null && !is_file($path)) {
        return $initial;
    }
    $data = pkks_load_json($path) + ($initial ?? []);
    if ($section === 'payment' && !pkks_payment_matches($data)) {
        $data['enabled'] = false;
        $data['image'] = '';
        unset($data['imageBinding']);
    }
    return $data;
}

// Сохраняем связь с точными байтами адреса и PNG после проверки содержимого кода.
function pkks_payment_binding(string $url, string $png): string
{
    return hash('sha256', $url . "\0" . $png);
}

function pkks_payment_matches(array $payment, ?string &$png = null): bool
{
    $image = $payment['image'] ?? '';
    if ($image === '') {
        return empty($payment['enabled']);
    }
    if (!is_string($image) || !preg_match('~^img/team/payment-[a-f0-9]{24}\.png$~D', $image)) {
        return false;
    }
    $png = @file_get_contents(dirname(__DIR__) . '/' . $image, false, null, 0, 1048577);
    return is_string($png) && strlen($png) <= 1048576 && is_string($payment['url'] ?? null)
        && ($payment['imageBinding'] ?? '') === pkks_payment_binding($payment['url'], $png);
}

// Публичная страница получает только путь и отпечаток проверенного PNG.
// Отсутствие настроек не должно включать оплату из исходных данных.
function pkks_public_qr(): ?array
{
    $path = pkks_content_path('payment');
    if (!is_readable($path)) { return null; }
    try {
        $data = @pkks_load_json($path);
    } catch (RuntimeException $e) {
        return null;
    }
    $url = $data['url'] ?? null;
    if (($data['enabled'] ?? null) !== true || !is_string($url)
        || !str_starts_with($url, 'https://qr.nspk.ru/') || !filter_var($url, FILTER_VALIDATE_URL)
        || !pkks_payment_matches($data, $png) || !is_string($png)) {
        return null;
    }
    $info = @getimagesizefromstring($png);
    if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] !== $info[1] || !$info[0]) {
        return null;
    }
    return ['image'=>$data['image'], 'sha256'=>hash('sha256', $png)];
}

function pkks_json_public(array $data): string
{
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
}

function pkks_organization(): array
{
    $org = pkks_content('organization');
    // Пока собственник не утвердил общий текст, оставляем обе исходные подписи.
    $org['taxation'] = trim($org['tax'] . ' ' . ($org['vat'] !== '' ? $org['vat'] : pkks_defaults()['legacyTax']));
    return $org;
}

function pkks_prices_public(array $data, array $org, array $texts): array
{
    $notes = $data['notes'];
    $original = $data['originalVat'] ?? null;
    if ($original === null) {
        $original = $notes[1] ?? '';
        array_splice($notes, 1, 1);
    }
    $vat = $org['vat'] !== '' ? $org['vat'] : $original;
    if ($vat !== '') {
        array_splice($notes, 1, 0, [$vat]);
    }
    $data['notes'] = $notes;
    $data['header'] = $texts['priceHeader'];
    $data['noteHeader'] = $texts['noteHeader'];
    return $data;
}

function pkks_meta(string $line, array $org): string
{
    return pkks_escape(strtr($line, ['{название}' => $org['short'], '{телефон}' => $org['phone']]));
}

function pkks_phone_uri(string $value): string
{
    return preg_replace('/[^\d+]/', '', $value);
}

function pkks_phones(array $org, string $class): string
{
    $links = [];
    foreach ([$org['phone'], $org['otherPhone']] as $phone) {
        if ($phone !== '') {
            $links[] = '<a class="' . pkks_escape($class) . '" href="tel:' . pkks_phone_uri($phone) . '">' . pkks_escape($phone) . '</a>';
        }
    }
    return implode(', ', $links) . ' ' . pkks_escape($org['phoneNote']);
}

// Схема привязана к корпусу. Редактор по-прежнему принимает любой корректный адрес.
function pkks_map_matches_office(string $office): bool
{
    $address = preg_replace('/[\s,.\x{00a0}]+/u', '', $office);
    return preg_match('/^(?:197374)?(?:г(?:ород)?)?Санкт[-–—]?Петербург(?:ул(?:ица)?)?Савушкина'
        . '(?:д(?:ом)?)?115к(?:орп(?:ус)?)?1(?:пом(?:ещение)?24[НH])?(?:лит(?:ера?)?А)?$/iuD', $address) === 1;
}

function pkks_route(array $org): string
{
    return $org['route'] ?: 'https://yandex.ru/maps/?rtext=~' . rawurlencode($org['office']);
}

function pkks_structured(array $org): array
{
    $days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
    $address = preg_split('/,\s*/u', $org['office'], 3);
    $postal = ['@type'=>'PostalAddress','addressCountry'=>'RU','streetAddress'=>$org['office']];
    if (count($address) === 3 && preg_match('/^\d{6}$/D', $address[0])) {
        $postal = ['postalCode'=>$address[0], 'addressLocality'=>preg_replace('/^г\.\s*/u', '', $address[1]), 'streetAddress'=>$address[2]] + $postal;
    }
    $schema = [
        '@context'=>'https://schema.org', '@type'=>'LegalService', 'name'=>$org['short'], 'legalName'=>$org['company'],
        'url'=>'https://pkks.spb.ru/', 'telephone'=>$org['otherPhone'] ? [$org['phone'],$org['otherPhone']] : $org['phone'],
        'email'=>$org['email'], 'image'=>'/img/og-cover.png', 'address'=>$postal, 'priceRange'=>'₽₽',
    ];
    if ($org['days'] !== '') {
        $schema['openingHoursSpecification'] = [
            '@type'=>'OpeningHoursSpecification',
            'dayOfWeek'=>array_map(fn($n) => $days[(int)$n-1], explode(',', $org['days'])),
            'opens'=>$org['opens'], 'closes'=>$org['closes'],
        ];
    }
    return $schema;
}

function pkks_export(array $o): string
{
    $lines = [$o['company']];
    if ($o['legal'] !== '') {
        $lines[] = 'Юридический адрес: ' . $o['legal'];
    }
    $lines[] = 'Адрес: ' . $o['address'];
    $lines[] = 'Телефон: ' . trim($o['phone'] . ($o['otherPhone'] ? ', ' . $o['otherPhone'] : '') . ' ' . $o['phoneNote']);
    foreach (['email'=>'E-mail','ogrn'=>'ОГРН','inn'=>'ИНН','kpp'=>'КПП','okpo'=>'ОКПО','account'=>'Расчётный счёт',
        'bank'=>'Банк','correspondent'=>'Корреспондентский счёт','bic'=>'БИК','director'=>'Генеральный директор',
        'taxation'=>'Система налогообложения','extra'=>'Дополнительные сведения'] as $key=>$title) {
        if ($o[$key] !== '') {
            $lines[] = $title . ': ' . $o[$key];
        }
    }
    return implode("\n", $lines);
}

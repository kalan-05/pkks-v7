<?php
declare(strict_types=1);

function pkks_check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new InvalidArgumentException($message);
    }
}

function pkks_plain(mixed $v, string $label, int $max = 300, bool $required = true): string
{
    pkks_check(is_string($v), "Проверьте поле «{$label}».");
    $v = trim(str_replace(["\r\n", "\r"], "\n", $v));
    pkks_check(!$required || $v !== '', "Заполните поле «{$label}».");
    pkks_check(!preg_match('/[<>\x00-\x08\x0b\x0c\x0e-\x1f]/u', $v), "В поле «{$label}» допускается только обычный текст.");
    pkks_check(preg_match_all('/./us', $v) <= $max, "Поле «{$label}» — максимум $max символов.");
    return $v;
}

function pkks_validate_org(array $input, array $old): array
{
    $out = [];
    $optional = ['otherPhone','legal','phoneNote','schedule','vat','route','extra','days'];
    foreach (pkks_defaults()['organization'] as $key=>$unused) {
        $out[$key] = pkks_plain($input[$key] ?? null, 'Сведения организации', 600, !in_array($key, $optional, true));
    }
    foreach (['inn'=>[10,12],'kpp'=>[9],'ogrn'=>[13,15],'okpo'=>[8,10],'account'=>[20],'correspondent'=>[20],'bic'=>[9]] as $key=>$sizes) {
        $label = ['inn'=>'ИНН','kpp'=>'КПП','ogrn'=>'ОГРН','okpo'=>'ОКПО','account'=>'Расчётный счёт','correspondent'=>'Корреспондентский счёт','bic'=>'БИК'][$key];
        pkks_check(ctype_digit($out[$key]) && in_array(strlen($out[$key]), $sizes, true), "$label — нужно " . implode(' или ', $sizes) . ' цифр.');
    }
    foreach (['phone','otherPhone'] as $k) {
        pkks_check($out[$k] === '' || (preg_match('/^\+?[\d ()-]+$/D', $out[$k]) && preg_match('/^\+?\d{10,15}$/D', pkks_phone_uri($out[$k]))), 'Проверьте номер телефона и код города.');
    }
    pkks_check((bool)filter_var($out['email'], FILTER_VALIDATE_EMAIL), 'Проверьте адрес электронной почты.');
    foreach (['plan','route'] as $key) {
        $url=$out[$key];
        if ($url === '') { continue; }
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        pkks_check(filter_var($url, FILTER_VALIDATE_URL) && str_starts_with($url, 'https://') && !str_contains($url, '\\')
            && !parse_url($url, PHP_URL_USER) && ($key !== 'route' || (in_array($host, ['yandex.ru','yandex.com','www.yandex.ru','maps.yandex.ru','yandex.by'], true)
            && (str_starts_with((string)parse_url($url, PHP_URL_PATH), '/maps/') || $host === 'maps.yandex.ru'))),
            $key === 'route' ? 'Укажите защищённую ссылку на Яндекс Карты или оставьте поле пустым.' : 'Для схемы проезда нужна ссылка с https://');
    }
    pkks_check($out['days'] === '' || preg_match('/^[1-7](,[1-7]){0,6}$/D', $out['days']), 'Дни недели укажите цифрами от 1 до 7 через запятую.');
    foreach (['opens','closes'] as $key) {
        pkks_check((bool)preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $out[$key]), 'Время укажите в формате ЧЧ:ММ.');
    }
    pkks_check($old['vat'] === '' || $out['vat'] !== '', 'После согласования укажите единый текст об НДС.');
    return $out;
}

function pkks_list(mixed $v): array
{
    pkks_check(is_array($v) && array_is_list($v) && count($v) <= 200, 'Проверьте список записей. Допускается до 200 строк.');
    return $v;
}

function pkks_lines(mixed $v, int $limit, string $label): array
{
    $lines = [];
    foreach (pkks_list($v) as $line) {
        $text = pkks_plain($line, $label, $limit, false);
        if ($text !== '') { $lines[] = $text; }
    }
    return $lines;
}

function pkks_rows(string $type, mixed $rows, array $old, array $categories = []): array
{
    $prior = array_column($old, null, 'id');
    $result = [];
    foreach (pkks_list($rows) as $i=>$r) {
        $id = $r['id'] ?? '';
        $number = $i + 1;
        pkks_check(is_string($id) && preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $id) && !isset($result[$id]), "Проверьте запись № $number.");
        $order = filter_var($r['sortOrder'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>9999]]);
        pkks_check($order !== false && is_bool($r['visible'] ?? null), "Проверьте порядок в записи № $number (от 1 до 9999).");
        $row = ['id'=>$id, 'visible'=>$r['visible'], 'sortOrder'=>$order];
        if ($type === 'employees') {
            foreach (['fullName'=>'ФИО','position'=>'Должность','qualification'=>'Квалификация','description'=>'Описание','photoAlt'=>'Описание фотографии','photoTitle'=>'Подсказка фотографии'] as $key=>$name) {
                $limit = ['fullName'=>120,'position'=>160,'photoAlt'=>180,'photoTitle'=>180][$key] ?? 2000;
                $row[$key] = pkks_plain($r[$key] ?? '', "$name, запись № $number", $limit, in_array($key, ['fullName','position'], true));
            }
            $row['education'] = pkks_lines($r['education'] ?? null, 300, 'Образование');
            pkks_check(!$row['visible'] || $row['education'] || $row['qualification'] !== '', 'Укажите образование или квалификацию для публикации сотрудника.');
            // Путь к изображению может назначить только обработчик загрузки.
            $row['photo'] = !empty($r['removePhoto']) ? '' : ($prior[$id]['photo'] ?? '');
        } else {
            $row['title'] = pkks_plain($r['title'] ?? null, "Название, запись № $number", 240);
        }
        if ($type === 'serviceGroups') {
            $row['cards'] = pkks_rows('cards', $r['cards'] ?? null, $prior[$id]['cards'] ?? []);
        }
        if ($type === 'cards') {
            $row['items'] = pkks_lines($r['items'] ?? null, 500, 'Пункт услуги');
            pkks_check(!$row['visible'] || $row['items'], 'Добавьте хотя бы один пункт либо скройте пустую карточку услуги.');
        }
        if ($type === 'prices') {
            $mode = $r['mode'] ?? 'text';
            pkks_check(in_array($mode, ['fixed','from','agreement','text'], true), 'Выберите тип цены.');
            $row['mode'] = $mode;
            $row['category'] = $r['category'] ?? '';
            pkks_check(in_array($row['category'], array_merge([''], array_column($categories,'id')), true), 'Для тарифа нужно выбрать существующую категорию.');
            $row['description'] = pkks_plain($r['description'] ?? '', 'Пояснение тарифа', 900, false);
            $row['price'] = $mode === 'agreement' ? '' : pkks_plain($r['price'] ?? '', 'Стоимость', 120);
            $row['unit'] = $mode === 'agreement' ? '' : pkks_plain($r['unit'] ?? '', 'Единица измерения', 80, false);
            if (in_array($mode,['fixed','from'],true)) {
                pkks_check((bool)preg_match('/^(?:\d+|\d{1,3}(?:[ \x{a0}]\d{3})+)(?:[.,]\d{1,2})?$/uD', $row['price']), 'Укажите неотрицательную сумму с точностью до копеек. Для слов выберите «Текст».');
            }
        }
        $result[$id] = $row;
    }
    return array_values($result);
}

function pkks_validate_section(string $section, array $data, array $current): array
{
    if ($section === 'organization') {
        return pkks_validate_org($data, $current);
    }
    if ($section === 'texts') {
        $out = [];
        foreach (pkks_defaults()['texts'] as $name=>$default) {
            $out[$name] = pkks_plain($data[$name] ?? null, 'Текст страницы', 4000, $name !== 'aboutLead');
        }
        return $out;
    }
    if ($section === 'payment') {
        pkks_check(is_bool($data['enabled'] ?? null), 'Проверьте состояние показа кода.');
        return ['url'=>$current['url'], 'image'=>$current['image'], 'enabled'=>$data['enabled']];
    }
    $key = ['team'=>'employees','services'=>'serviceGroups','prices'=>'prices'][$section];
    $out = $current;
    if ($section === 'prices') {
        $out['categories'] = pkks_rows('categories', $data['categories'] ?? null, $current['categories'] ?? []);
        $out['notes'] = pkks_lines($data['notes'] ?? null, 900, 'Примечание');
        $out['originalVat'] = $current['originalVat'] ?? $current['notes'][1] ?? '';
    }
    $out[$key] = pkks_rows($key, $data[$key] ?? null, $current[$key], $out['categories'] ?? []);
    $out['updatedAt'] = date(DATE_ATOM);
    return $out;
}

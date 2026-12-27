<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/content.php';
require_once __DIR__ . '/../admin/includes/content-validation.php';

function check_map(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}

// Только синтетические значения в памяти. Записи в каталог данных нет.
$org = pkks_defaults()['organization'];
$org['route'] = 'https://yandex.ru/maps/?rtext=~test&mode=routes';
$org['plan'] = 'https://dev.polymap.ru/pkks?test=1&mode=preview';
$valid = pkks_validate_org($org, $org);
check_map($valid['route'] === $org['route'] && $valid['plan'] === $org['plan'], 'Ссылки подменены.');
check_map(pkks_safe_https_url($valid['plan']), 'Допустимая ссылка не открывается.');

foreach (['', 'Новый адрес', 'Санкт-Петербург, другой корпус'] as $address) {
    $changed = $address === '' ? $org : ['office'=>$address] + $org;
    $without = pkks_validate_org(['plan'=>''] + $changed, $org);
    check_map($without['plan'] === '' && $without['route'] === $org['route'], 'Очистка ссылки затронула маршрут.');
    check_map(pkks_validate_org($changed, $org)['plan'] === $org['plan'], 'Изменение адреса затронуло ссылку.');
}
check_map(!pkks_safe_https_url(null) && !pkks_safe_https_url(''), 'Ссылка должна отсутствовать.');
foreach (['javascript:void(0)', 'http://example.invalid/', 'https://user@example.invalid/', 'https://bad\\path/'] as $url) {
    check_map(!pkks_safe_https_url($url), 'Опасная ссылка попала на фотографию.');
    try {
        pkks_validate_org(['plan'=>$url] + $org, $org);
    } catch (InvalidArgumentException $expected) {
        continue;
    }
    throw new RuntimeException('Редактор принял недопустимую ссылку.');
}
try {
    pkks_validate_org(['route'=>'https://example.invalid/maps/'] + $org, $org);
    throw new RuntimeException('Редактор принял недопустимый маршрут.');
} catch (InvalidArgumentException $expected) {
}
echo "Проверка ссылки на фотографии и сохранности маршрута пройдена.\n";

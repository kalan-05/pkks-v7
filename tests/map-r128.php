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
$office = '197374, г. Санкт-Петербург, ул. Савушкина, д. 115, к. 1, пом. 24Н';
check_map(pkks_map_matches_office($office), 'Не распознано здание.');
check_map(pkks_map_matches_office('Санкт-Петербург, улица Савушкина, дом 115, корпус 1, помещение 24Н, литера А'), 'Ошибка при уточнении адреса.');
foreach (['115'=>'117', 'к. 1'=>'к. 2', '24Н'=>'23Н', 'Савушкина'=>'Школьная', 'Петербург'=>'Петергоф'] as $from=>$to) {
    check_map(!pkks_map_matches_office(str_replace((string)$from, $to, $office)), 'После переезда осталась старая карта.');
}
$org['office'] = $office;
$org['route'] = '';
check_map(pkks_route($org) === 'https://yandex.ru/maps/?rtext=~' . rawurlencode($office), 'Неверный конечный адрес.');
$org['route'] = 'https://yandex.ru/maps/?rtext=~test&mode=routes';
$org['plan'] = 'https://dev.polymap.ru/pkks?test=1&mode=preview';
$valid = pkks_validate_org($org, $org);
check_map(pkks_route($valid) === $org['route'] && $valid['plan'] === $org['plan'], 'Ссылки подменены.');
foreach (['route'=>'https://example.invalid/maps/', 'plan'=>'javascript:void(0)'] as $key=>$url) {
    try {
        pkks_validate_org([$key=>$url] + $org, $org);
    } catch (InvalidArgumentException $expected) {
        continue;
    }
    throw new RuntimeException('Принята недопустимая ссылка.');
}
echo "Проверка адреса и ссылок пройдена.\n";

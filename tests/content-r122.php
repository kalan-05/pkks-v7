<?php
declare(strict_types=1);

// Проверки без доступа к учётным записям и без записи содержимого сайта.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require_once $root . '/includes/bootstrap.php';
require_once $root . '/admin/includes/content-store.php';
require_once $root . '/admin/includes/qr.php';

function verify122(bool $ok, string $name): void
{
    if (!$ok) { throw new RuntimeException($name); }
}

$org = pkks_defaults()['organization'];
$text = pkks_defaults()['texts'];
$base = ['notes'=>['Примечание','Прежний вариант','Другое'], 'prices'=>[]];
verify122(pkks_prices_public($base,$org,$text)['notes'] === $base['notes'], 'D01. Старые значения');
$org['vat'] = 'Новая общая строка';
$org['bic'] = '000123456';
$org = pkks_validate_org($org, pkks_defaults()['organization']);
$after = pkks_prices_public($base,$org,$text);
verify122($after['notes'][1] === $org['vat'] && $org['bic'] === '000123456', 'D01. Общий текст, ведущие нули');
$static = file_get_contents($root . '/index.html');
verify122(!str_contains($static,'pricing-table') && str_contains($static,'location.replace'), 'D02. Единственный прайс');
$people = [];
foreach ([1,2,3,4] as $i) {
    $people[] = ['id'=>'test-'.$i, 'fullName'=>'Тест '.$i, 'position'=>'Специалист', 'visible'=>true,
        'sortOrder'=>$i, 'education'=>['Начало','Вторая строка','Третья','Конец'.$i], 'photo'=>''];
}
$html = pkks_render_team(['employees'=>$people]);
foreach ([1,2,3,4] as $i) {
    verify122(str_contains($html,'Конец'.$i), 'D03. Строки образования');
}
$draft = $people;
$draft[0]['photo'] = 'неподтверждённый путь';
$draft[0]['description'] = 'Черновик';
$rows = pkks_rows('employees',$draft,$people);
verify122($rows[0]['photo'] === '' && $rows[0]['description'] === 'Черновик', 'D04. Текст и путь к фото');
verify122(pkks_version($people) !== pkks_version($rows), 'D05. Ревизии');
try {
    pkks_admin_posted_data_revision([]);
    throw new RuntimeException('D05. Отсутствует версия');
} catch (PkksAdminStaleDataException) {}
foreach (['fixed'=>'15,72 руб.', 'from'=>'от 15,72 руб.', 'agreement'=>'По договорённости','text'=>'15,72 руб.'] as $mode=>$label) {
    verify122(pkks_price_label(['mode'=>$mode,'price'=>'15,72','unit'=>'руб.']) === $label, 'D06. Стоимость');
}
foreach (['accept-invite','reset-password','request-password-reset'] as $form) {
    $code = file_get_contents($root . '/admin/'.$form.'.php');
    $session = strpos($code,'pkks_admin_start_session();');
    verify122($session!==false && $session<strpos($code,'pkks_admin_render_header('), 'D07. Сессия до вывода');
}
verify122(!str_contains($html,'<h4') && str_contains($html,'<h3'), 'D08. Заголовок карточки');
$payment = ['url'=>'https://example.invalid/', 'image'=>'', 'enabled'=>false];
$input = ['url'=>'https://example.invalid/other', 'image'=>'подмена', 'enabled'=>false];
verify122(pkks_validate_section('payment',$input,$payment)===$payment, 'Фиксированный получатель');
verify122(pkks_qr_payload(str_repeat('0',441))==='', 'Некорректный код');
echo "Проверки содержимого №122 пройдены.\n";

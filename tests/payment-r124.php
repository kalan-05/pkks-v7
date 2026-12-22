<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/content.php';
require_once dirname(__DIR__) . '/admin/includes/qr.php';
require_once dirname(__DIR__) . '/admin/includes/content-validation.php';

function check124(bool $ok, string $label): void
{
    if (!$ok) { throw new RuntimeException($label); }
}

// Автономный контрольный пример без банковского идентификатора.
$url = 'https://example.invalid/?a=1&b=2';
$matrix = implode('', [
    '11111110001011110011101111111',
    '10000010001001111000101000001',
    '10111010101001010010001011101',
    '10111010110100110111001011101',
    '10111010100010011111101011101',
    '10000010101010000100001000001',
    '11111110101010101010101111111',
    '00000000111000101000100000000',
    '10111110010010001111001111100',
    '01100100010001110101101110001',
    '00000011100101111100110110000',
    '01010000110111010000010101010',
    '11010010000010110100000001100',
    '11111101001000011011111110001',
    '00011010011010000010001111100',
    '00100001000100101001110010010',
    '10011111111010000110100001100',
    '11110101100101110101111110101',
    '10101110110101110000000010100',
    '10110100110111000001100000010',
    '10010010011110111111111110111',
    '00000000101000000000100011111',
    '11111110010110011011101011100',
    '10000010100000111001100010010',
    '10111010110110001110111110110',
    '10111010101101100011010101111',
    '10111010110100110100111111110',
    '10000010011010000010101111010',
    '11111110101011010101011110100',
]);
$png = pkks_checked_qr($matrix, $url);
check124(str_starts_with($png, "\x89PNG\r\n\x1a\n"), 'Формат изображения');
foreach ([$url . '0', htmlspecialchars($url)] as $wrong) {
    try {
        pkks_checked_qr($matrix, $wrong);
        throw new RuntimeException('Принят другой адрес');
    } catch (InvalidArgumentException) {}
    check124(pkks_payment_binding($url, $png) !== pkks_payment_binding($wrong, $png), 'Смена адреса');
}
check124(pkks_payment_binding($url, $png) !== pkks_payment_binding($url, $png . '0'), 'Смена изображения');
$initial = ['enabled'=>false, 'image'=>'', 'url'=>$url];
check124(pkks_payment_matches($initial), 'Режим прямого перехода');
check124(!pkks_payment_matches(['enabled'=>true] + $initial), 'Нет файла');
check124(!pkks_payment_matches(['image'=>'../outside.png'] + $initial), 'Файл вне каталога');
$forged = ['url'=>'https://example.invalid/other', 'enabled'=>true, 'image'=>'other.png'];
$result = pkks_validate_section('payment', $forged, $initial);
check124($result['url'] === $url && $result['image'] === '', 'Сохранение адреса при редактировании');
echo "Проверки оплаты №124 пройдены.\n";

<?php
declare(strict_types=1);

// Читаем чистые QR Model 2 версий 1–10 без исправления повреждённых модулей.
// Восстанавливаем поток данных из блоков в порядке стандарта QR.
function pkks_qr_payload(string $grid): string
{
    $n = (int)sqrt(strlen($grid));
    if ($n < 21 || $n > 57 || $n % 4 !== 1 || $n*$n !== strlen($grid) || !preg_match('/^[01]+$/D', $grid)) {
        return '';
    }
    $v = intdiv($n-17,4);
    $bit = static fn(int $x,int $y) => (int)$grid[$y*$n+$x];
    $a = $b = 0;
    for ($i=0; $i<15; $i++) {
        $a |= $bit($i<8 ? 8 : ($i===8 ? 7 : 14-$i), $i<6 ? $i : min(8,$i+1)) << $i;
        $b |= $bit($i<8 ? $n-1-$i : 8, $i<8 ? 8 : $n-15+$i) << $i;
    }
    $format = ($a ^ 0x5412) >> 10;
    $rem = $format;
    for ($i=0; $i<10; $i++) { $rem=($rem<<1) ^ (($rem>>9)*0x537); }
    if ($a!==$b || (($format<<10)|$rem)!==($a^0x5412)) { return ''; }
    $level = $format>>3;
    $mask = $format&7;
    // Вне потока данных находятся маркеры, синхронизация, версия и формат.
    $centres = $v===1 ? [] : ($v<7 ? [6,$n-7] : [6,2*$v+8,$n-7]);
    $alignment = [];
    foreach ($centres as $cx) {
        foreach ($centres as $cy) {
            if (($cx===6 && ($cy===6 || $cy===$n-7)) || ($cy===6 && $cx===$n-7)) { continue; }
            for ($x=$cx-2; $x<=$cx+2; $x++) {
                for ($y=$cy-2; $y<=$cy+2; $y++) { $alignment[$x][$y]=true; }
            }
        }
    }
    $bits = '';
    $up = true;
    for ($right=$n-1; $right>0; $right-=2) {
        if ($right===6) { $right--; }
        for ($i=0; $i<$n; $i++) {
            $y = $up ? $n-1-$i : $i;
            for ($x=$right; $x>=$right-1; $x--) {
                if ($x===6 || $y===6 || ($x<9 && ($y<9 || $y>=$n-8)) || ($x>=$n-8 && $y<9)
                    || isset($alignment[$x][$y]) || ($v>=7 && (($x>=$n-11 && $y<6) || ($y>=$n-11 && $x<6)))) { continue; }
                $xy = $x*$y;
                $test = match ($mask) {
                    0=>($x+$y)%2, 1=>$y%2, 2=>$x%3, 3=>($x+$y)%3, 4=>(intdiv($y,2)+intdiv($x,3))%2,
                    5=>$xy%2+$xy%3, 6=>($xy%2+$xy%3)%2, 7=>(($x+$y)%2+$xy%3)%2
                };
                $bits .= ($bit($x,$y) ^ (int)($test===0));
            }
        }
        $up = !$up;
    }
    $ecc = [[10,16,26,18,24,16,18,22,22,26],[7,10,15,20,26,18,20,24,30,18],
        [17,28,22,16,22,28,26,26,24,28],[13,22,18,26,18,24,18,22,20,24]][$level][$v-1];
    $count = [[1,1,1,2,2,4,4,4,5,5],[1,1,1,1,1,2,2,2,2,4],
        [1,1,2,4,4,4,5,6,8,8],[1,1,2,2,4,4,6,6,8,8]][$level][$v-1];
    $total = intdiv(strlen($bits),8);
    $short = intdiv($total,$count)-$ecc;
    $blocks = array_fill(0,$count,'');
    $offset = 0;
    for ($i=0; $i<=$short; $i++) {
        for ($j=0; $j<$count; $j++) {
            if ($i===$short && $j<$count-$total%$count) { continue; }
            $blocks[$j] .= substr($bits,$offset,8);
            $offset+=8;
        }
    }
    // Требуем целые контрольные блоки, чтобы сканер не исправил данные в другой адрес.
    $pow = [];
    for ($i=0,$x=1; $i<255; $i++) {
        $pow[$i]=$x;
        $log[$x]=$i;
        $x=($x<<1)^(($x>>7)*0x11d);
    }
    foreach ($blocks as $j=>$block) {
        $bytes = array_map('bindec',str_split($block,8));
        for ($i=0; $i<$ecc; $i++) { $bytes[]=bindec(substr($bits,$offset+8*($j+$i*$count),8)); }
        for ($i=0; $i<$ecc; $i++) {
            $sum=0;
            foreach ($bytes as $value) { $sum=($sum ? $pow[($log[$sum]+$i)%255] : 0)^$value; }
            if ($sum!==0) { return ''; }
        }
    }
    $stream = implode('',$blocks);
    $at=0;
    $take=static function(int $n) use (&$at,$stream): int {
        if ($at+$n>strlen($stream)) { throw new InvalidArgumentException('Загрузите неповреждённый код.'); }
        $at+=$n;
        return bindec(substr($stream,$at-$n,$n));
    };
    $alphabet='0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';
    $text='';
    while ($at+4<=strlen($stream) && ($mode=$take(4))!==0) {
        if (!in_array($mode,[1,2,4],true)) { return ''; }
        $len=$take(($v<10 ? [1=>10,2=>9,4=>8] : [1=>12,2=>11,4=>16])[$mode]);
        while ($len>0) {
            $k=min($len,[1=>3,2=>2,4=>1][$mode]);
            if ($mode===4) { $text.=chr($take(8)); }
            elseif ($mode===1) {
                $num=$take(3*$k+1);
                if ($num>=10**$k) { return ''; }
                $text.=str_pad((string)$num,$k,'0',STR_PAD_LEFT);
            } else {
                $num=$take($k===2 ? 11 : 6);
                if ($num>=45**$k) { return ''; }
                if ($k===2) { $text.=$alphabet[intdiv($num,45)]; }
                $text.=$alphabet[$num%45];
            }
            $len-=$k;
        }
    }
    return $text;
}

function pkks_checked_qr(string $matrix,string $url): string
{
    $payload=pkks_qr_payload($matrix);
    if ($payload==='') { throw new InvalidArgumentException('Не удалось прочесть код. Нужен чёткий оригинал QR версий 1–10 без логотипа.'); }
    if ($payload!==$url) { throw new InvalidArgumentException('Адрес в коде не совпадает с платёжной ссылкой.'); }
    // Публикуем только проверенные модули с белой рамкой, без исходных метаданных.
    $n=(int)sqrt(strlen($matrix));
    $width=($n+8)*8;
    $blank=str_repeat("\xff",$width);
    $rows=str_repeat("\0".$blank,32);
    foreach (str_split($matrix,$n) as $line) {
        $row=str_repeat("\xff",32).strtr($line,['0'=>str_repeat("\xff",8),'1'=>str_repeat("\0",8)]).str_repeat("\xff",32);
        $rows.=str_repeat("\0".$row,8);
    }
    $rows.=str_repeat("\0".$blank,32);
    $chunk=static fn($type,$data)=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
    return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$width,$width,8,0,0,0,0)).$chunk('IDAT',gzcompress($rows)).$chunk('IEND','');
}

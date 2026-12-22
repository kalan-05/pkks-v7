<?php
declare(strict_types=1);

// Первичные сведения относятся к данным сайта. Обновление кода их не заменяет.
require_once __DIR__ . '/json-storage.php';
return pkks_load_json(dirname(__DIR__) . '/data/site-defaults.json');

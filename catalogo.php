<?php
declare(strict_types=1);
require_once __DIR__ . '/precos.php';
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');
echo 'window.CAELIS_CATALOG = ' . json_encode(catalogo(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';';

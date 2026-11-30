<?php
/**
 * OG-картинка короткой ссылки для Telegram / соцсетей.
 * Всегда JPEG 1200×630 с go-re.ru — так превью не зависит от чужих CDN.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$code = isset($_GET['c']) ? trim((string)$_GET['c']) : '';
if ($code !== '') {
    $code = rawurldecode($code);
    if (function_exists('normalizeAlias')) {
        $code = normalizeAlias($code);
    }
}

$asset = strtolower(trim((string)($_GET['asset'] ?? '')));
if ($asset === 'image' || $asset === 'photo' || $asset === 'logo') {
    serveOgAsset($code, $asset === 'logo' ? 'logo' : 'image');
}

serveOgImage($code);

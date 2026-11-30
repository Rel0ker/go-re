<?php
/**
 * Router для встроенного PHP сервера
 * Этот файл обрабатывает все запросы и передает их в index.php
 * 
 * Запуск сервера с роутером:
 * php -S 127.0.0.1:9000 router.php
 * php -S 0.0.0.0:9000 router.php
 */

$request_uri = $_SERVER['REQUEST_URI'] ?? '/';
$request_path = parse_url($request_uri, PHP_URL_PATH);
$file_path = __DIR__ . $request_path;

// Список PHP файлов, которые должны обрабатываться напрямую
$direct_php_files = [
    'admin.php',
    'api.php',
    'qr.php',
    'delay.php',
    'stats.php',
    'og.php'
];

// Получаем имя файла из пути
$requested_file = ltrim($request_path, '/');

// Если запрашивается корневая директория или index.php, передаем в index.php
if ($request_path === '/' || $request_path === '/index.php' || empty($requested_file)) {
    require __DIR__ . '/index.php';
    return true;
}

if (strpos((string)$request_path, '/api/') === 0) {
    require __DIR__ . '/api.php';
    return true;
}

// Если запрашивается существующий PHP файл напрямую (admin.php, qr.php и т.д.)
if (in_array($requested_file, $direct_php_files) && file_exists(__DIR__ . '/' . $requested_file)) {
    // Позволяем серверу обработать файл напрямую
    return false;
}

// Если запрашивается существующий статический файл (изображения, CSS, JS)
if (file_exists($file_path) && is_file($file_path)) {
    $ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
    $static_mimes = [
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'json' => 'application/json',
        'txt' => 'text/plain; charset=utf-8',
        'xml' => 'application/xml',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'eot' => 'application/vnd.ms-fontobject',
    ];

    if ($ext !== 'php' && isset($static_mimes[$ext])) {
        header('Content-Type: ' . $static_mimes[$ext]);
        header('Cache-Control: public, max-age=604800');
        readfile($file_path);
        return true;
    }
}

// Все остальные запросы (включая короткие ссылки) передаем в index.php
// Это включает запросы к несуществующим файлам, которые должны обрабатываться как короткие ссылки
require __DIR__ . '/index.php';
return true;


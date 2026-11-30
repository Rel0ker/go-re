<?php
/**
 * RELink Public API
 *
 * QR:    /api.php?mode=qr&format=svg&size=280x280&margin=8&ecc=M&color=17-17-17&bgcolor=255-255-255&data=URL
 * Short: /api.php?mode=short&url=URL&alias=&expiry_days=30&alias_length=6&delay_seconds=0
 */

require_once __DIR__ . '/error_handler.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/includes/publish.php';

// Истекшие API-файлы удаляются физически при любом API-запросе.
// Для гарантированной ежедневной очистки на пустом сайте есть CLI-скрипт.
cleanupExpiredApiMedia();

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Max-Age: 86400');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$params = array_merge($_GET, $_POST);

$rawBody = file_get_contents('php://input');
if ($rawBody !== false && $rawBody !== '') {
    $jsonBody = json_decode($rawBody, true);
    if (is_array($jsonBody)) {
        $params = array_merge($params, $jsonBody);
    }
}

$mode = strtolower(trim((string)($params['mode'] ?? '')));

switch ($mode) {
    case 'qr':
        handleQrMode($params);
        break;

    case 'short':
    case 'shorten':
    case 'link':
        handleShortMode($params);
        break;

    case 'media':
    case 'upload':
        handleMediaMode($params);
        break;

    case 'post':
    case 'article':
    case 'publish':
        handlePostMode($params);
        break;

    case 'help':
    case 'docs':
    case '':
        apiJsonResponse([
            'success' => true,
            'service' => 'RELink API',
            'endpoints' => [
                'qr' => [
                    'method' => 'GET',
                    'url' => SITE_URL . '/api.php?mode=qr&format=svg&size=280x280&margin=8&ecc=M&color=17-17-17&bgcolor=255-255-255&data=https%3A%2F%2Fexample.com',
                    'params' => [
                        'data' => 'Обязательно. Текст или URL для QR-кода',
                        'format' => 'svg|png|gif|jpg|jpeg|eps (по умолчанию svg)',
                        'size' => 'ШиринаxВысота, например 280x280 (по умолчанию 280x280)',
                        'margin' => 'Quiet zone в модулях, 0–100 (по умолчанию 8)',
                        'ecc' => 'L|M|Q|H (по умолчанию M)',
                        'color' => 'Цвет модулей R-G-B или #hex, например 17-17-17',
                        'bgcolor' => 'Цвет фона R-G-B или #hex, например 255-255-255',
                        'charset_source' => 'UTF-8|ISO-8859-1 (по умолчанию UTF-8)',
                        'charset_target' => 'UTF-8|ISO-8859-1 (по умолчанию UTF-8)',
                    ],
                ],
                'short' => [
                    'method' => 'GET|POST',
                    'url' => SITE_URL . '/api.php?mode=short&url=https%3A%2F%2Fexample.com',
                    'params' => [
                        'url' => 'Обязательно. https://…, apple.com или tg:// / ftp://',
                        'alias' => 'Пользовательский алиас: буквы, цифры, -, _, / (например tg/me)',
                        'expiry_days' => 'Срок жизни в днях, 0 = без срока (по умолчанию 30)',
                        'alias_length' => 'Длина случайного кода, 3–20 (по умолчанию ' . SHORT_URL_LENGTH . ')',
                        'delay_seconds' => 'Задержка перед редиректом, 0–300 (по умолчанию 0)',
                        'format' => 'json|text (по умолчанию json)',
                        'include_qr' => '1/true — добавить URL QR-кода в ответ',
                        'qr_format' => 'Формат QR (по умолчанию svg)',
                        'qr_size' => 'Размер QR, например 280x280',
                        'qr_margin' => 'Отступ QR',
                        'qr_ecc' => 'Уровень коррекции QR',
                        'qr_color' => 'Цвет QR R-G-B',
                        'qr_bgcolor' => 'Фон QR R-G-B',
                    ],
                ],
                'media' => [
                    'method' => 'POST multipart/form-data',
                    'url' => SITE_URL . '/api.php?mode=media',
                    'params' => [
                        'files[]' => 'Обязательно. До 20 файлов: jpeg, png, gif, webp, mp4, webm или mov; каждый до 100 МБ',
                        'alias' => 'Необязательно. Публичный код набора файлов',
                        'lifetime' => 'Не настраивается: каждый API-файл удаляется через 7 дней',
                    ],
                ],
                'post' => [
                    'method' => 'POST multipart/form-data',
                    'url' => SITE_URL . '/api.php?mode=post',
                    'params' => [
                        'title' => 'Обязательно. Заголовок до 140 символов',
                        'content' => 'Markdown-текст до 80 000 символов; можно пустым при files[]',
                        'author' => 'Необязательно. Автор до 80 символов',
                        'alias' => 'Необязательно. Публичный код поста',
                        'files[]' => 'Необязательно. Картинки jpeg, png, gif или webp до 18 МБ',
                        'lifetime' => 'Стандартный срок постов: ' . MEDIA_TTL_DAYS . ' дней',
                    ],
                ],
            ],
        ]);
        break;

    default:
        apiJsonResponse([
            'success' => false,
            'error' => 'Неизвестный mode. Доступно: qr, short, media, post, help',
        ], 400);
}

/**
 * Генерация QR-кода (прокси goQR.me / api.qrserver.com)
 */
function handleQrMode(array $params) {
    $data = trim((string)($params['data'] ?? $params['url'] ?? $params['text'] ?? ''));
    if ($data === '') {
        apiJsonResponse(['success' => false, 'error' => 'Параметр data обязателен'], 400);
    }

    if (mb_strlen($data) > 4000) {
        apiJsonResponse(['success' => false, 'error' => 'Слишком длинные данные для QR (макс. 4000 символов)'], 400);
    }

    $format = strtolower(trim((string)($params['format'] ?? 'svg')));
    $allowedFormats = ['svg', 'png', 'gif', 'jpg', 'jpeg', 'eps'];
    if (!in_array($format, $allowedFormats, true)) {
        apiJsonResponse(['success' => false, 'error' => 'Недопустимый format. Доступно: ' . implode(', ', $allowedFormats)], 400);
    }

    $size = trim((string)($params['size'] ?? '280x280'));
    if (!preg_match('/^(\d{1,4})x(\d{1,4})$/', $size, $sizeMatch)) {
        apiJsonResponse(['success' => false, 'error' => 'Неверный size. Пример: 280x280'], 400);
    }
    $width = (int)$sizeMatch[1];
    $height = (int)$sizeMatch[2];
    if ($width < 10 || $height < 10 || $width > 1000 || $height > 1000) {
        apiJsonResponse(['success' => false, 'error' => 'Размер должен быть от 10x10 до 1000x1000'], 400);
    }

    $margin = isset($params['margin']) ? (int)$params['margin'] : (isset($params['qzone']) ? (int)$params['qzone'] : 8);
    if ($margin < 0 || $margin > 100) {
        apiJsonResponse(['success' => false, 'error' => 'margin должен быть от 0 до 100'], 400);
    }

    $ecc = strtoupper(trim((string)($params['ecc'] ?? 'M')));
    if (!in_array($ecc, ['L', 'M', 'Q', 'H'], true)) {
        apiJsonResponse(['success' => false, 'error' => 'ecc должен быть L, M, Q или H'], 400);
    }

    $color = normalizeRgbParam($params['color'] ?? '17-17-17', 'color');
    $bgcolor = normalizeRgbParam($params['bgcolor'] ?? '255-255-255', 'bgcolor');
    if (isset($color['error'])) {
        apiJsonResponse(['success' => false, 'error' => $color['error']], 400);
    }
    if (isset($bgcolor['error'])) {
        apiJsonResponse(['success' => false, 'error' => $bgcolor['error']], 400);
    }

    $charsetSource = strtoupper(trim((string)($params['charset_source'] ?? $params['charset-source'] ?? 'UTF-8')));
    $charsetTarget = strtoupper(trim((string)($params['charset_target'] ?? $params['charset-target'] ?? 'UTF-8')));
    $allowedCharsets = ['UTF-8', 'ISO-8859-1'];
    if (!in_array($charsetSource, $allowedCharsets, true)) {
        apiJsonResponse(['success' => false, 'error' => 'charset_source должен быть UTF-8 или ISO-8859-1'], 400);
    }
    if (!in_array($charsetTarget, $allowedCharsets, true)) {
        apiJsonResponse(['success' => false, 'error' => 'charset_target должен быть UTF-8 или ISO-8859-1'], 400);
    }

    $upstream = 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query([
        'data' => $data,
        'size' => $width . 'x' . $height,
        'ecc' => $ecc,
        'qzone' => $margin,
        'format' => $format,
        'color' => $color['value'],
        'bgcolor' => $bgcolor['value'],
        'charset-source' => $charsetSource,
        'charset-target' => $charsetTarget,
    ]);

    $binary = fetchRemoteBinary($upstream);
    if ($binary === false) {
        apiJsonResponse(['success' => false, 'error' => 'Не удалось сгенерировать QR-код'], 502);
    }

    $contentTypes = [
        'svg' => 'image/svg+xml; charset=utf-8',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'eps' => 'application/postscript',
    ];

    header('Content-Type: ' . $contentTypes[$format]);
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    echo $binary;
    exit;
}

/**
 * Создание короткой ссылки с полной кастомизацией
 */
function handleShortMode(array $params) {
    $originalUrl = trim((string)(
        $params['url']
        ?? $params['data']
        ?? $params['link']
        ?? $params['original_url']
        ?? ''
    ));

    if ($originalUrl === '') {
        apiJsonResponse(['success' => false, 'error' => 'Параметр url обязателен'], 400);
    }

    $normalized = normalizeDestinationUrl($originalUrl);
    if (empty($normalized['ok'])) {
        apiJsonResponse(['success' => false, 'error' => $normalized['error'] ?? 'Некорректный URL'], 400);
    }
    $originalUrl = $normalized['url'];

    $customAlias = trim((string)($params['alias'] ?? $params['custom_alias'] ?? ''));

    $expiryDays = array_key_exists('expiry_days', $params)
        ? (int)$params['expiry_days']
        : (array_key_exists('expires', $params) ? (int)$params['expires'] : 30);
    if ($expiryDays < 0 || $expiryDays > 3650) {
        apiJsonResponse(['success' => false, 'error' => 'expiry_days должен быть от 0 до 3650'], 400);
    }

    $aliasLength = array_key_exists('alias_length', $params)
        ? (int)$params['alias_length']
        : (array_key_exists('length', $params) ? (int)$params['length'] : SHORT_URL_LENGTH);
    if ($aliasLength < MIN_ALIAS_LENGTH || $aliasLength > MAX_ALIAS_LENGTH) {
        apiJsonResponse([
            'success' => false,
            'error' => 'alias_length должен быть от ' . MIN_ALIAS_LENGTH . ' до ' . MAX_ALIAS_LENGTH,
        ], 400);
    }

    $delaySeconds = array_key_exists('delay_seconds', $params)
        ? (int)$params['delay_seconds']
        : (array_key_exists('delay', $params) ? (int)$params['delay'] : 0);
    if ($delaySeconds < 0 || $delaySeconds > 300) {
        apiJsonResponse(['success' => false, 'error' => 'delay_seconds должен быть от 0 до 300'], 400);
    }

    if ($customAlias !== '') {
        $aliasLen = strlen($customAlias);
        if ($aliasLen < MIN_ALIAS_LENGTH || $aliasLen > MAX_ALIAS_LENGTH) {
            apiJsonResponse([
                'success' => false,
                'error' => 'Алиас должен быть от ' . MIN_ALIAS_LENGTH . ' до ' . MAX_ALIAS_LENGTH . ' символов',
            ], 400);
        }
    }

    $result = createShortLink($originalUrl, $customAlias, $expiryDays, $aliasLength, $delaySeconds);
    if (!$result['success']) {
        apiJsonResponse(['success' => false, 'error' => $result['error']], 400);
    }

    $shortCode = $result['short_code'];
    $shortUrl = getShortUrl($shortCode, 'direct');

    $responseFormat = strtolower(trim((string)($params['format'] ?? 'json')));
    if ($responseFormat === 'text' || $responseFormat === 'plain') {
        header('Content-Type: text/plain; charset=utf-8');
        echo $shortUrl;
        exit;
    }

    $payload = [
        'success' => true,
        'short_code' => $shortCode,
        'short_url' => $shortUrl,
        'original_url' => $originalUrl,
        'custom_alias' => $customAlias !== '' ? $customAlias : null,
        'expiry_days' => $expiryDays,
        'delay_seconds' => $delaySeconds,
        'expires_at' => $expiryDays > 0
            ? date('c', strtotime("+{$expiryDays} days"))
            : null,
    ];

    $includeQr = filter_var($params['include_qr'] ?? false, FILTER_VALIDATE_BOOLEAN)
        || in_array((string)($params['include_qr'] ?? ''), ['1', 'yes', 'on'], true);

    if ($includeQr) {
        $qrOptions = [
            'format' => $params['qr_format'] ?? 'svg',
            'size' => $params['qr_size'] ?? '280x280',
            'margin' => isset($params['qr_margin']) ? (int)$params['qr_margin'] : 8,
            'ecc' => $params['qr_ecc'] ?? 'M',
            'color' => $params['qr_color'] ?? '17-17-17',
            'bgcolor' => $params['qr_bgcolor'] ?? '255-255-255',
            'charset_source' => $params['qr_charset_source'] ?? 'UTF-8',
            'charset_target' => $params['qr_charset_target'] ?? 'UTF-8',
        ];
        $payload['qr_url'] = buildQrApiUrl($shortUrl, $qrOptions);
    }

    apiJsonResponse($payload, 201);
}

/**
 * Открытая временная загрузка. Срок жизни намеренно не принимается из запроса.
 */
function handleMediaMode(array $params) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        apiJsonResponse(['success' => false, 'error' => 'Для mode=media используй POST multipart/form-data'], 405);
    }
    try {
        $result = createApiMediaPublish($_FILES['files'] ?? $_FILES['file'] ?? [], (string)($params['alias'] ?? ''));
        apiJsonResponse($result, 201);
    } catch (Exception $e) {
        apiJsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
    }
}

/**
 * Открытая публикация статьи. Срок совпадает с публикациями из интерфейса.
 */
function handlePostMode(array $params) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        apiJsonResponse(['success' => false, 'error' => 'Для mode=post используй POST multipart/form-data'], 405);
    }
    try {
        $result = createHostedPublish([
            'mode' => 'article',
            'title' => $params['title'] ?? '',
            'author' => $params['author'] ?? '',
            'content' => $params['content'] ?? $params['markdown'] ?? '',
            'alias' => $params['alias'] ?? $params['custom_alias'] ?? '',
            'files' => $_FILES['files'] ?? $_FILES['file'] ?? [],
        ]);
        apiJsonResponse($result, 201);
    } catch (Exception $e) {
        apiJsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
    }
}

/**
 * Нормализация цвета R-G-B / hex
 */
function normalizeRgbParam($value, $name) {
    $value = trim((string)$value);
    if ($value === '') {
        return ['error' => "Параметр {$name} пуст"];
    }

    if (preg_match('/^#?([0-9a-fA-F]{6})$/', $value, $m)) {
        $hex = $m[1];
        return [
            'value' => hexdec(substr($hex, 0, 2)) . '-' . hexdec(substr($hex, 2, 2)) . '-' . hexdec(substr($hex, 4, 2)),
        ];
    }

    if (preg_match('/^(\d{1,3})-(\d{1,3})-(\d{1,3})$/', $value, $m)) {
        $r = (int)$m[1];
        $g = (int)$m[2];
        $b = (int)$m[3];
        if ($r > 255 || $g > 255 || $b > 255) {
            return ['error' => "Параметр {$name} должен быть в диапазоне 0-255"];
        }
        return ['value' => "{$r}-{$g}-{$b}"];
    }

    return ['error' => "Неверный {$name}. Пример: 17-17-17 или #111111"];
}

/**
 * Загрузка бинарного ответа удалённого API
 */
function fetchRemoteBinary($url) {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => 'RELink-QR/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body !== false && $code >= 200 && $code < 300) {
            return $body;
        }
        return false;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 20,
            'header' => "User-Agent: RELink-QR/1.0\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $body = @file_get_contents($url, false, $context);
    return $body === false ? false : $body;
}

/**
 * JSON-ответ API
 */
function apiJsonResponse(array $payload, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

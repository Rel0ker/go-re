<?php
require_once 'config.php';

/**
 * Получение соединения с базой данных
 * Использует PDO, если доступен, иначе SQLite3
 * Автоматически создает директорию для БД, если нужно
 */
function getDbConnection() {
    $db_file = DB_FILE;
    $db_dir = dirname($db_file);
    
    // Проверяем и создаем директорию для БД, если нужно
    if (!is_dir($db_dir)) {
        @mkdir($db_dir, 0755, true);
    }
    
    // Проверяем права на запись в директорию
    if (!is_writable($db_dir)) {
        // Пробуем установить права
        @chmod($db_dir, 0755);
        if (!is_writable($db_dir)) {
            throw new Exception('Нет прав на запись в директорию базы данных: ' . $db_dir . '. Установите права 755 или 777.');
        }
    }
    
    // Если файл БД существует, проверяем права на запись
    if (file_exists($db_file) && !is_writable($db_file)) {
        @chmod($db_file, 0644);
        if (!is_writable($db_file)) {
            throw new Exception('Нет прав на запись в файл базы данных: ' . $db_file . '. Установите права 644 или 666.');
        }
    }
    
    // Пробуем использовать PDO (обычно доступен на большинстве серверов)
    if (class_exists('PDO')) {
        try {
            $db = new PDO('sqlite:' . $db_file);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            // Устанавливаем права на файл после создания
            if (file_exists($db_file)) {
                @chmod($db_file, 0644);
            }
            return $db;
        } catch (PDOException $e) {
            error_log("RELink PDO connection error: " . $e->getMessage());
            // Если ошибка связана с правами, выбрасываем понятное исключение
            if (strpos($e->getMessage(), 'readonly') !== false || strpos($e->getMessage(), 'permission') !== false) {
                throw new Exception('Нет прав на запись в базу данных. Проверьте права на файл: ' . $db_file);
            }
            // Пробуем SQLite3 как запасной вариант
        }
    }
    
    // Если PDO не доступен, пробуем SQLite3
    if (class_exists('SQLite3')) {
        try {
            $db = new SQLite3($db_file);
            // Устанавливаем права на файл после создания
            if (file_exists($db_file)) {
                @chmod($db_file, 0644);
            }
            return $db;
        } catch (Exception $e) {
            error_log("RELink SQLite3 connection error: " . $e->getMessage());
            if (strpos($e->getMessage(), 'readonly') !== false || strpos($e->getMessage(), 'permission') !== false) {
                throw new Exception('Нет прав на запись в базу данных. Проверьте права на файл: ' . $db_file);
            }
        }
    }
    
    throw new Exception('Не удалось подключиться к базе данных. Требуется PDO или SQLite3.');
}

/**
 * Закрытие соединения с базой данных
 */
function closeDbConnection($db) {
    if ($db instanceof PDO) {
        $db = null;
    } elseif ($db instanceof SQLite3) {
        @$db->close();
    }
}

/**
 * Создание короткой ссылки
 */
function normalizeAlias($alias) {
    $alias = trim((string)$alias);
    $alias = trim($alias, '/');
    $alias = preg_replace('#/+#', '/', $alias);
    return $alias;
}

function reservedAliasNames() {
    return [
        'admin', 'admin.php', 'api', 'api.php', 'qr', 'qr.php', 'stats', 'stats.php',
        'delay', 'delay.php', 'index', 'index.php', 'includes', 'data', 's', 'go.php',
        'favicon.ico', 'favicon.svg', 'favicon.png', 'robots.txt', 'qrcode.min.js',
        'og.php', 'media', 'photo', 'edit',
    ];
}

function isValidAlias($alias) {
    $alias = normalizeAlias($alias);
    $len = strlen($alias);
    if ($len < MIN_ALIAS_LENGTH || $len > MAX_ALIAS_LENGTH) {
        return 'Алиас должен быть от ' . MIN_ALIAS_LENGTH . ' до ' . MAX_ALIAS_LENGTH . ' символов';
    }
    if (strpos($alias, '..') !== false) {
        return 'Некорректный алиас';
    }
    if (preg_match('/\/photo_[A-Za-z0-9]{6}\.(png|jpe?g|gif|webp)$/i', $alias)) {
        return 'Этот алиас совпадает с адресом фото';
    }
    if (preg_match('/\/edit_[A-Za-z0-9]{16,}$/', $alias)) {
        return 'Этот алиас совпадает со ссылкой редактирования';
    }
    if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.\/-]*$/', $alias)) {
        return 'Алиас: буквы, цифры, дефис, подчёркивание и слэш, например tg/me';
    }
    $first = strtolower((string)explode('/', $alias, 2)[0]);
    if (in_array($first, reservedAliasNames(), true)) {
        return 'Этот алиас зарезервирован';
    }
    return true;
}

function destinationUrlScheme($url) {
    if (preg_match('/^([a-z][a-z0-9+.-]*):/i', (string)$url, $m)) {
        return strtolower($m[1]);
    }
    return '';
}

function isHttpDestinationUrl($url) {
    $scheme = destinationUrlScheme($url);
    return $scheme === 'http' || $scheme === 'https';
}

function isAppDestinationUrl($url) {
    $scheme = destinationUrlScheme($url);
    if ($scheme === 'relink') {
        return false;
    }
    if (convertTelegramWebToApp($url) !== '') {
        return true;
    }
    return $scheme !== '' && $scheme !== 'http' && $scheme !== 'https';
}

function isTelegramWebHost($host) {
    $host = strtolower(preg_replace('/^www\./i', '', (string)$host));
    return $host === 't.me' || $host === 'telegram.me';
}

function isTelegramUsername($name) {
    return (bool)preg_match('/^[A-Za-z][A-Za-z0-9_]{3,31}$/', (string)$name);
}

/**
 * t.me/name и telegram.me/name → tg://resolve?domain=name
 */
function convertTelegramWebToApp($url) {
    $url = trim((string)$url);
    $scheme = destinationUrlScheme($url);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return '';
    }
    $parts = parse_url($url);
    if (!is_array($parts) || !isTelegramWebHost($parts['host'] ?? '')) {
        return '';
    }

    $path = trim((string)($parts['path'] ?? ''), '/');
    $segments = $path === '' ? [] : explode('/', $path);
    $query = [];
    if (!empty($parts['query'])) {
        parse_str((string)$parts['query'], $query);
    }

    $first = $segments[0] ?? '';
    if ($first !== '' && $first[0] === '+') {
        $invite = substr($first, 1);
        return $invite !== '' ? ('tg://join?invite=' . rawurlencode($invite)) : '';
    }
    if ($first === 'joinchat' && !empty($segments[1])) {
        return 'tg://join?invite=' . rawurlencode((string)$segments[1]);
    }

    $reserved = [
        'joinchat', 'addstickers', 'addtheme', 'addemoji', 'share', 'socks', 'proxy',
        'iv', 'login', 'confirmphone', 'setlanguage', 'addlist', 'boost', 'giftcode',
        'invoice', 'c', 'a', 'k', 'bg', 'nft', 'gift', 'stars', 'premium',
    ];
    $user = $first;
    if ($user === 's' && isset($segments[1])) {
        $user = $segments[1];
        $segments = array_slice($segments, 1);
    }
    if ($user === '' || in_array(strtolower($user), $reserved, true) || !isTelegramUsername($user)) {
        return '';
    }

    $app = 'tg://resolve?domain=' . strtolower($user);
    if (isset($segments[1]) && preg_match('/^\d+$/', (string)$segments[1])) {
        $app .= '&post=' . $segments[1];
    }
    foreach (['start', 'startgroup', 'startchannel'] as $key) {
        if (!isset($query[$key]) || !is_string($query[$key]) || $query[$key] === '') {
            continue;
        }
        $app .= '&' . $key . '=' . rawurlencode($query[$key]);
    }
    return $app;
}

function appOpenUrl($url) {
    $converted = convertTelegramWebToApp($url);
    return $converted !== '' ? $converted : (string)$url;
}

/**
 * Запасной https://t.me/name — даже если в базе лежит tg://resolve?domain=name
 */
function telegramHttpsFallbackUrl($url) {
    $url = trim((string)$url);
    $scheme = destinationUrlScheme($url);

    if ($scheme === 'tg' || $scheme === 'telegram') {
        $query = [];
        if (preg_match('#^tg://resolve\?(.*)$#i', $url, $m) || preg_match('#^telegram://resolve\?(.*)$#i', $url, $m)) {
            parse_str($m[1], $query);
            $domain = strtolower(trim((string)($query['domain'] ?? '')));
            if (!isTelegramUsername($domain)) {
                return '';
            }
            $web = 'https://t.me/' . $domain;
            if (!empty($query['post']) && preg_match('/^\d+$/', (string)$query['post'])) {
                $web .= '/' . $query['post'];
            }
            $params = [];
            foreach (['start', 'startgroup', 'startchannel'] as $key) {
                if (!empty($query[$key]) && is_string($query[$key])) {
                    $params[$key] = $query[$key];
                }
            }
            if ($params) {
                $web .= '?' . http_build_query($params);
            }
            return $web;
        }
        if (preg_match('#^tg://join\?(.*)$#i', $url, $m)) {
            parse_str($m[1], $query);
            $invite = (string)($query['invite'] ?? '');
            return $invite !== '' ? ('https://t.me/+' . $invite) : '';
        }
        return '';
    }

    $app = convertTelegramWebToApp($url);
    if ($app !== '') {
        return telegramHttpsFallbackUrl($app);
    }
    return '';
}

function destinationAppLabel($url) {
    if (convertTelegramWebToApp($url) !== '' || telegramHttpsFallbackUrl($url) !== '') {
        return 'Telegram';
    }
    $scheme = destinationUrlScheme($url);
    $labels = [
        'tg' => 'Telegram',
        'telegram' => 'Telegram',
        'ftp' => 'FTP',
        'ftps' => 'FTP',
        'sftp' => 'SFTP',
        'mailto' => 'Почта',
        'tel' => 'Звонок',
        'sms' => 'SMS',
        'smsto' => 'SMS',
        'whatsapp' => 'WhatsApp',
        'viber' => 'Viber',
        'skype' => 'Skype',
        'steam' => 'Steam',
        'discord' => 'Discord',
        'spotify' => 'Spotify',
        'market' => 'Магазин приложений',
        'itms' => 'App Store',
        'itms-apps' => 'App Store',
        'intent' => 'Android',
        'magnet' => 'Торрент',
        'ton' => 'TON',
        'zoommtg' => 'Zoom',
        'slack' => 'Slack',
        'fb-messenger' => 'Messenger',
        'instagram' => 'Instagram',
        'line' => 'LINE',
        'weixin' => 'WeChat',
        'ssh' => 'SSH',
    ];
    return $labels[$scheme] ?? ($scheme !== '' ? strtoupper($scheme) : 'приложение');
}

/**
 * apple.com → https://apple.com; tg:// и ftp:// оставляем как есть.
 * javascript:/data:/file: отклоняем.
 *
 * @return array{ok:bool,url?:string,error?:string,kind?:string}
 */
function normalizeDestinationUrl($raw) {
    $url = trim((string)$raw);
    if ($url === '') {
        return ['ok' => false, 'error' => 'Пожалуйста, введите ссылку'];
    }
    if (mb_strlen($url) > 2048) {
        return ['ok' => false, 'error' => 'Ссылка слишком длинная'];
    }

    $blocked = ['javascript', 'data', 'vbscript', 'file', 'about', 'blob', 'view-source', 'jar', 'relink'];
    $scheme = destinationUrlScheme($url);
    if ($scheme !== '' && in_array($scheme, $blocked, true)) {
        return ['ok' => false, 'error' => 'Такой тип ссылки нельзя сократить'];
    }

    if ($scheme === '') {
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        } else {
            $url = 'https://' . ltrim($url, '/');
        }
        $scheme = 'https';
    }

    if ($scheme === 'http' || $scheme === 'https') {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'Похоже, это не ссылка. Пример: apple.com'];
        }
        $host = parse_url($url, PHP_URL_HOST);
        if ($host === false || $host === null || $host === '') {
            return ['ok' => false, 'error' => 'В ссылке нет домена'];
        }
        $telegramApp = convertTelegramWebToApp($url);
        if ($telegramApp !== '') {
            return ['ok' => true, 'url' => $telegramApp, 'kind' => 'app'];
        }
        return ['ok' => true, 'url' => $url, 'kind' => 'http'];
    }

    if (!preg_match('/^[a-z][a-z0-9+.-]{0,24}:.+/i', $url)) {
        return ['ok' => false, 'error' => 'Некорректная ссылка на приложение'];
    }

    return ['ok' => true, 'url' => $url, 'kind' => 'app'];
}

function renderAppHandoffPage($short_code, $originalUrl, array $linkInfo = []) {
    $brand = htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $domain = htmlspecialchars(defined('PUBLIC_DOMAIN') ? PUBLIC_DOMAIN : 'go-re.ru', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $openUrl = appOpenUrl($originalUrl);
    $appName = htmlspecialchars(destinationAppLabel($openUrl), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $target = htmlspecialchars($openUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $targetJs = json_encode($openUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    $publicUrl = htmlspecialchars(getPublicShortUrl($short_code), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $scheme = htmlspecialchars(destinationUrlScheme($openUrl), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $fallbackUrl = telegramHttpsFallbackUrl($originalUrl);
    if ($fallbackUrl === '') {
        $fallbackUrl = telegramHttpsFallbackUrl($openUrl);
    }
    $fallbackHtml = '';
    if ($fallbackUrl !== '') {
        $fallbackEsc = htmlspecialchars($fallbackUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $fallbackHtml = <<<HTML
            <a href="{$fallbackEsc}" class="mt-4 inline-flex w-full flex-col items-center justify-center border border-gray-600 hover:border-gray-400 text-gray-300 hover:text-white px-6 py-3 rounded-xl transition text-sm leading-snug">
                <span>Не получилось открыть приложение?</span>
                <span class="text-blue-400 font-medium mt-0.5">Перейди по оригинальной ссылке</span>
            </a>
HTML;
    } else {
        $fallbackHtml = '<p class="text-xs text-gray-500 mt-4">Если ничего не произошло, нажмите кнопку ещё раз</p>';
    }

    $meta = resolveShortLinkMeta($short_code, $originalUrl, $linkInfo, false, false);
    $metaTags = renderMetaTagsHtml($meta);

    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');

    echo <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {$metaTags}
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 text-white min-h-screen flex items-center justify-center antialiased">
    <div class="text-center max-w-md mx-auto px-4 py-10">
        <h1 class="text-3xl font-semibold mb-2">{$brand}</h1>
        <p class="text-sm text-gray-500 mb-8">{$domain}</p>
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-8">
            <div class="w-16 h-16 mx-auto mb-5 rounded-2xl bg-blue-500/15 text-blue-300 flex items-center justify-center">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
            </div>
            <h2 class="text-xl font-semibold mb-2">Переходим в другое приложение</h2>
            <p class="text-gray-400 text-sm mb-6">Откроется {$appName}<span class="text-gray-600"> · {$scheme}://</span></p>
            <a href="{$target}" id="appOpenBtn" class="inline-flex w-full items-center justify-center bg-blue-600 hover:bg-blue-500 text-white font-medium px-6 py-3 rounded-xl transition">
                Открыть приложение
            </a>
            {$fallbackHtml}
        </div>
        <p class="text-xs text-gray-600 mt-5 break-all">{$publicUrl}</p>
    </div>
    <script>
        (function () {
            var url = {$targetJs};
            function go() { window.location.href = url; }
            setTimeout(go, 650);
            var btn = document.getElementById('appOpenBtn');
            if (btn) btn.addEventListener('click', function (e) { e.preventDefault(); go(); });
        })();
    </script>
</body>
</html>
HTML;
    exit;
}

function createShortLink($original_url, $custom_alias = '', $expiry_days = 30, $alias_length = null, $delay_seconds = 0) {
    $db = null;
    try {
        $normalized = normalizeDestinationUrl($original_url);
        if (empty($normalized['ok'])) {
            return ['success' => false, 'error' => $normalized['error'] ?? 'Некорректная ссылка'];
        }
        $original_url = $normalized['url'];

        $db = getDbConnection();
    
        // Проверка пользовательского алиаса
        if (!empty($custom_alias)) {
            $custom_alias = normalizeAlias($custom_alias);
            $aliasCheck = isValidAlias($custom_alias);
            if ($aliasCheck !== true) {
                return ['success' => false, 'error' => $aliasCheck];
            }
            
            // Проверка уникальности алиаса
            if ($db instanceof PDO) {
                $stmt = $db->prepare("SELECT COUNT(*) as count FROM links WHERE short_code = ?");
                $stmt->execute([$custom_alias]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $stmt = $db->prepare("SELECT COUNT(*) as count FROM links WHERE short_code = ?");
                $stmt->bindValue(1, $custom_alias, SQLITE3_TEXT);
                $result = $stmt->execute();
                $row = $result->fetchArray();
            }
            
            if ($row && ($row['count'] ?? 0) > 0) {
                return ['success' => false, 'error' => 'Такой алиас уже используется'];
            }
            
            $short_code = $custom_alias;
        } else {
            // Генерация случайного кода
            $code_length = $alias_length ?: (defined('SHORT_URL_LENGTH') ? SHORT_URL_LENGTH : 6);
            $attempts = 0;
            do {
                if ($attempts++ > 100) {
                    throw new Exception('Не удалось сгенерировать уникальный код');
                }
                $short_code = generateRandomCode($code_length);
                
                if ($db instanceof PDO) {
                    $stmt = $db->prepare("SELECT COUNT(*) as count FROM links WHERE short_code = ?");
                    $stmt->execute([$short_code]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                } else {
                    $stmt = $db->prepare("SELECT COUNT(*) as count FROM links WHERE short_code = ?");
                    $stmt->bindValue(1, $short_code, SQLITE3_TEXT);
                    $result = $stmt->execute();
                    $row = $result->fetchArray();
                }
            } while ($row && ($row['count'] ?? 0) > 0);
        }
        
        // Установка срока действия
        $expires_at = null;
        if ($expiry_days > 0) {
            $expires_at = date('Y-m-d H:i:s', strtotime("+{$expiry_days} days"));
        }
        
        // Вставка ссылки
        if ($db instanceof PDO) {
            $stmt = $db->prepare("
                INSERT INTO links (short_code, original_url, custom_alias, expires_at, delay_seconds) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$short_code, $original_url, $custom_alias ?: null, $expires_at, $delay_seconds]);
        } else {
            $stmt = $db->prepare("
                INSERT INTO links (short_code, original_url, custom_alias, expires_at, delay_seconds) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bindValue(1, $short_code, SQLITE3_TEXT);
            $stmt->bindValue(2, $original_url, SQLITE3_TEXT);
            $stmt->bindValue(3, $custom_alias ?: null, SQLITE3_TEXT);
            $stmt->bindValue(4, $expires_at, SQLITE3_TEXT);
            $stmt->bindValue(5, $delay_seconds, SQLITE3_INTEGER);
            $stmt->execute();
        }
        
        rememberOwnedShortCode($short_code);
        if (isHttpDestinationUrl($original_url)) {
            scheduleLinkMetaFetch($short_code, $original_url);
        }
        return ['success' => true, 'short_code' => $short_code];
        
    } catch (Exception $e) {
        $error_message = $e->getMessage();
        error_log("RELink createShortLink error: " . $error_message . " in " . $e->getFile() . ":" . $e->getLine());
        
        // Проверяем, связана ли ошибка с правами доступа
        if (strpos($error_message, 'readonly') !== false || 
            strpos($error_message, 'permission') !== false ||
            strpos($error_message, 'Нет прав') !== false) {
            return [
                'success' => false, 
                'error' => 'Ошибка прав доступа к базе данных. Проверьте права на файл: ' . DB_FILE . '. Установите права 644 или 666 на файл и 755 на директорию.'
            ];
        }
        
        // Общая ошибка
        return ['success' => false, 'error' => 'Ошибка при создании ссылки: ' . $error_message];
    } catch (Error $e) {
        error_log("RELink createShortLink fatal error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
        return ['success' => false, 'error' => 'Критическая ошибка при создании ссылки: ' . $e->getMessage()];
    } finally {
        // Закрываем соединение, если оно было открыто
        if (isset($db)) {
            closeDbConnection($db);
        }
    }
}

/**
 * Генерация случайного кода
 */
function generateRandomCode($length = SHORT_URL_LENGTH) {
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $code = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= $characters[rand(0, strlen($characters) - 1)];
    }
    return $code;
}

/**
 * Получение оригинальной ссылки по короткому коду
 */
function getOriginalUrl($short_code, $countClick = true) {
    try {
        $db = getDbConnection();
    
        if ($db instanceof PDO) {
            $stmt = $db->prepare("
                SELECT id, original_url, expires_at, is_active, delay_seconds,
                       meta_title, meta_description, meta_image, meta_logo, meta_site_name, meta_fetched_at,
                       meta_og_style, meta_og_layout, meta_og_locked, meta_og_use_photo,
                       kind, page_title, page_author, page_content
                FROM links 
                WHERE short_code = ?
            ");
            $stmt->execute([$short_code]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $stmt = $db->prepare("
                SELECT id, original_url, expires_at, is_active, delay_seconds,
                       meta_title, meta_description, meta_image, meta_logo, meta_site_name, meta_fetched_at,
                       meta_og_style, meta_og_layout, meta_og_locked, meta_og_use_photo,
                       kind, page_title, page_author, page_content
                FROM links 
                WHERE short_code = ?
            ");
            $stmt->bindValue(1, $short_code, SQLITE3_TEXT);
            $result = $stmt->execute();
            $row = $result->fetchArray(SQLITE3_ASSOC);
        }
        
        if (!$row) {
            return null;
        }
        
        // Проверка активности
        if (!($row['is_active'] ?? false)) {
            return null;
        }
        
        // Проверка срока действия
        if (!empty($row['expires_at']) && strtotime($row['expires_at']) < time()) {
            return null;
        }
        
        // Увеличение счетчика кликов + детальная аналитика
        if ($countClick) {
            if ($db instanceof PDO) {
                $stmt = $db->prepare("UPDATE links SET clicks = clicks + 1 WHERE short_code = ?");
                $stmt->execute([$short_code]);
            } else {
                $stmt = $db->prepare("UPDATE links SET clicks = clicks + 1 WHERE short_code = ?");
                $stmt->bindValue(1, $short_code, SQLITE3_TEXT);
                $stmt->execute();
            }
            recordLinkClick((int)($row['id'] ?? 0), $short_code);
        }
        
        return [
            'url' => $row['original_url'],
            'delay' => $row['delay_seconds'] ?? 0,
            'meta_title' => $row['meta_title'] ?? null,
            'meta_description' => $row['meta_description'] ?? null,
            'meta_image' => $row['meta_image'] ?? null,
            'meta_logo' => $row['meta_logo'] ?? null,
            'meta_site_name' => $row['meta_site_name'] ?? null,
            'meta_fetched_at' => $row['meta_fetched_at'] ?? null,
            'meta_og_style' => $row['meta_og_style'] ?? null,
            'meta_og_layout' => $row['meta_og_layout'] ?? null,
            'meta_og_locked' => $row['meta_og_locked'] ?? 0,
            'meta_og_use_photo' => $row['meta_og_use_photo'] ?? 1,
            'kind' => $row['kind'] ?? 'url',
            'page_title' => $row['page_title'] ?? '',
            'page_author' => $row['page_author'] ?? '',
            'page_content' => $row['page_content'] ?? '',
        ];
    } catch (Exception $e) {
        error_log("RELink getOriginalUrl error: " . $e->getMessage());
        return null;
    }
}

/**
 * Получение статистики
 */
function getStats() {
    try {
        $db = getDbConnection();
    
        if ($db instanceof PDO) {
            // Общее количество ссылок
            $stmt = $db->query("SELECT COUNT(*) as count FROM links");
            $total_links = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
            
            // Общее количество кликов
            $stmt = $db->query("SELECT SUM(clicks) as total FROM links");
            $total_clicks = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?: 0;
            
            // Активные ссылки
            $stmt = $db->query("
                SELECT COUNT(*) as count 
                FROM links 
                WHERE is_active = 1 
                AND (expires_at IS NULL OR expires_at > datetime('now'))
            ");
            $active_links = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        } else {
            // Общее количество ссылок
            $result = $db->query("SELECT COUNT(*) as count FROM links");
            $total_links = $result->fetchArray()['count'];
            
            // Общее количество кликов
            $result = $db->query("SELECT SUM(clicks) as total FROM links");
            $total_clicks = $result->fetchArray()['total'] ?: 0;
            
            // Активные ссылки
            $result = $db->query("
                SELECT COUNT(*) as count 
                FROM links 
                WHERE is_active = 1 
                AND (expires_at IS NULL OR expires_at > datetime('now'))
            ");
            $active_links = $result->fetchArray()['count'];
        }
        
        $uniqueVisitors = 0;
        $clicksToday = 0;
        $clicksWeek = 0;
        try {
            if ($db instanceof PDO) {
                $stmt = $db->query("SELECT COUNT(DISTINCT ip) as cnt FROM clicks WHERE ip IS NOT NULL AND ip != ''");
                $uniqueVisitors = (int)($stmt->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0);
                $stmt = $db->query("SELECT COUNT(*) as cnt FROM clicks WHERE date(created_at) = date('now')");
                $clicksToday = (int)($stmt->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0);
                $stmt = $db->query("SELECT COUNT(*) as cnt FROM clicks WHERE created_at >= datetime('now', '-7 days')");
                $clicksWeek = (int)($stmt->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0);
            } else {
                $result = $db->query("SELECT COUNT(DISTINCT ip) as cnt FROM clicks WHERE ip IS NOT NULL AND ip != ''");
                $uniqueVisitors = (int)($result->fetchArray()['cnt'] ?? 0);
                $result = $db->query("SELECT COUNT(*) as cnt FROM clicks WHERE date(created_at) = date('now')");
                $clicksToday = (int)($result->fetchArray()['cnt'] ?? 0);
                $result = $db->query("SELECT COUNT(*) as cnt FROM clicks WHERE created_at >= datetime('now', '-7 days')");
                $clicksWeek = (int)($result->fetchArray()['cnt'] ?? 0);
            }
        } catch (Exception $e) {
            // таблица clicks ещё не создана
        }

        return [
            'total_links' => $total_links,
            'total_clicks' => $total_clicks,
            'active_links' => $active_links,
            'unique_visitors' => $uniqueVisitors,
            'clicks_today' => $clicksToday,
            'clicks_week' => $clicksWeek,
        ];
    } catch (Exception $e) {
        error_log("RELink getStats error: " . $e->getMessage());
        return [
            'total_links' => 0,
            'total_clicks' => 0,
            'active_links' => 0,
            'unique_visitors' => 0,
            'clicks_today' => 0,
            'clicks_week' => 0,
        ];
    }
}

/**
 * Получение всех ссылок для админки
 */
function getAllLinks() {
    try {
        $db = getDbConnection();
        
        if ($db instanceof PDO) {
            $stmt = $db->query("
                SELECT id, short_code, original_url, custom_alias, clicks, created_at, expires_at, is_active, delay_seconds, kind, page_title
                FROM links 
                ORDER BY created_at DESC
            ");
            $links = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $result = $db->query("
                SELECT id, short_code, original_url, custom_alias, clicks, created_at, expires_at, is_active, delay_seconds, kind, page_title
                FROM links 
                ORDER BY created_at DESC
            ");
            $links = [];
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $links[] = $row;
            }
        }
        
        return $links;
    } catch (Exception $e) {
        error_log("RELink getAllLinks error: " . $e->getMessage());
        return [];
    }
}

/**
 * Удаление ссылки
 */
function deleteLink($id) {
    try {
        if (function_exists('deleteHostedMediaByLinkIds')) {
            deleteHostedMediaByLinkIds([(int)$id]);
        }
        $db = getDbConnection();
        
        if ($db instanceof PDO) {
            $stmt = $db->prepare("DELETE FROM clicks WHERE link_id = ?");
            $stmt->execute([$id]);
            $stmt = $db->prepare("DELETE FROM links WHERE id = ?");
            $result = $stmt->execute([$id]);
        } else {
            $stmt = $db->prepare("DELETE FROM clicks WHERE link_id = ?");
            $stmt->bindValue(1, $id, SQLITE3_INTEGER);
            $stmt->execute();
            $stmt = $db->prepare("DELETE FROM links WHERE id = ?");
            $stmt->bindValue(1, $id, SQLITE3_INTEGER);
            $result = $stmt->execute();
        }
        
        return $result !== false;
    } catch (Exception $e) {
        error_log("RELink deleteLink error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Массовое удаление ссылок
 */
function deleteLinks(array $ids) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
        return $id > 0;
    })));
    if (!$ids) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    if (function_exists('deleteHostedMediaByLinkIds')) {
        deleteHostedMediaByLinkIds($ids);
    }
    $db = getDbConnection();

    if ($db instanceof PDO) {
        $stmt = $db->prepare("DELETE FROM clicks WHERE link_id IN ({$placeholders})");
        $stmt->execute($ids);
        $stmt = $db->prepare("DELETE FROM links WHERE id IN ({$placeholders})");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    $stmt = $db->prepare("DELETE FROM clicks WHERE link_id IN ({$placeholders})");
    foreach ($ids as $i => $id) {
        $stmt->bindValue($i + 1, $id, SQLITE3_INTEGER);
    }
    $stmt->execute();

    $stmt = $db->prepare("DELETE FROM links WHERE id IN ({$placeholders})");
    foreach ($ids as $i => $id) {
        $stmt->bindValue($i + 1, $id, SQLITE3_INTEGER);
    }
    $stmt->execute();
    return $db->changes();
}

/**
 * Изменение статуса ссылки
 */
function toggleLinkStatus($id) {
    try {
        $db = getDbConnection();
        
        if ($db instanceof PDO) {
            // PDO не поддерживает NOT напрямую, используем CASE
            $stmt = $db->prepare("UPDATE links SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?");
            $result = $stmt->execute([$id]);
        } else {
            $stmt = $db->prepare("UPDATE links SET is_active = NOT is_active WHERE id = ?");
            $stmt->bindValue(1, $id, SQLITE3_INTEGER);
            $result = $stmt->execute();
        }
        
        return $result !== false;
    } catch (Exception $e) {
        error_log("RELink toggleLinkStatus error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Сборка URL локального QR API
 *
 * @param string $data     Данные для QR
 * @param array  $options  format, size, margin, ecc, color, bgcolor
 */
function buildQrApiUrl($data, array $options = []) {
    $size = $options['size'] ?? '280x280';
    if (is_int($size) || (is_string($size) && ctype_digit($size))) {
        $size = $size . 'x' . $size;
    }

    $query = [
        'mode' => 'qr',
        'format' => $options['format'] ?? 'svg',
        'size' => $size,
        'margin' => $options['margin'] ?? 8,
        'ecc' => $options['ecc'] ?? 'M',
        'color' => $options['color'] ?? '17-17-17',
        'bgcolor' => $options['bgcolor'] ?? '255-255-255',
        'charset_source' => $options['charset_source'] ?? ($options['charset-source'] ?? 'UTF-8'),
        'charset_target' => $options['charset_target'] ?? ($options['charset-target'] ?? 'UTF-8'),
        'data' => $data,
    ];

    return rtrim(SITE_URL, '/') . '/api.php?' . http_build_query($query);
}

/**
 * Генерация QR-кода через локальный API
 */
function generateQRCode($url, $size = 280, $downloadMode = false, array $options = []) {
    $actualSize = $downloadMode ? 1000 : $size;
    $margin = $downloadMode ? 4 : ($options['margin'] ?? 8);

    return buildQrApiUrl($url, array_merge([
        'format' => $options['format'] ?? ($downloadMode ? 'png' : 'svg'),
        'size' => $actualSize . 'x' . $actualSize,
        'margin' => $margin,
        'ecc' => $options['ecc'] ?? 'M',
        'color' => $options['color'] ?? '17-17-17',
        'bgcolor' => $options['bgcolor'] ?? '255-255-255',
    ], $options));
}

/**
 * Безопасный запуск сессии
 */
function safeSessionStart() {
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
}

/**
 * Проверка авторизации администратора
 */
function checkAdminAuth() {
    safeSessionStart();
    return isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
}

/**
 * Авторизация администратора
 */
function loginAdmin($username, $password) {
    try {
        $db = getDbConnection();
        
        if ($db instanceof PDO) {
            $stmt = $db->prepare("SELECT password_hash FROM admins WHERE username = ?");
            $stmt->execute([$username]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $stmt = $db->prepare("SELECT password_hash FROM admins WHERE username = ?");
            $stmt->bindValue(1, $username, SQLITE3_TEXT);
            $result = $stmt->execute();
            $row = $result->fetchArray();
        }
        
        if ($row && isset($row['password_hash']) && password_verify($password, $row['password_hash'])) {
            safeSessionStart();
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_username'] = $username;
            return true;
        }
        
        return false;
    } catch (Exception $e) {
        error_log("RELink login error: " . $e->getMessage());
        return false;
    }
}

/**
 * Выход администратора
 */
function logoutAdmin() {
    safeSessionStart();
    $_SESSION = array();
    
    // Удаляем cookie сессии
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 3600, '/');
    }
    
    @session_destroy();
}

/**
 * Получение полного URL короткой ссылки в разных форматах
 */
function getShortUrl($short_code, $format = 'direct') {
    $base_url = rtrim(SITE_URL, '/');
    
    switch ($format) {
        case 'public':
            return rtrim(PUBLIC_BASE_URL, '/') . '/' . $short_code;
        case 'direct':
            return $base_url . '/' . $short_code;
        case 's':
            return $base_url . '/s/' . $short_code;
        case 'go':
            return $base_url . '/go.php?go=' . $short_code;
        default:
            return $base_url . '/' . $short_code;
    }
}

/**
 * Определение социальных/превью-ботов (Telegram, VK, Facebook и т.д.)
 */
function isSocialCrawler() {
    $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '') {
        return false;
    }

    // Только превью-краулеры. In-app браузеры Telegram/WhatsApp/VK — это живые переходы.
    $bots = [
        'telegrambot',
        'facebookexternalhit',
        'facebot',
        'twitterbot',
        'linkedinbot',
        'slackbot-linkexpanding',
        'discordbot',
        'vkshare',
        'vkbot',
        'skypeuripreview',
        'embedly',
        'quora link preview',
        'showyoubot',
        'outbrain',
        'applebot',
        'googlebot',
        'bingbot',
        'yandexbot',
        'duckduckbot',
        'baiduspider',
        'ia_archiver',
    ];

    foreach ($bots as $bot) {
        if (strpos($ua, $bot) !== false) {
            return true;
        }
    }

    // Короткий UA превью WhatsApp без нормального браузера
    if (strpos($ua, 'whatsapp') !== false && strpos($ua, 'mozilla') === false) {
        return true;
    }

    if (preg_match('/(?:^|[^\w])(?:crawler|spider|preview)(?:$|[^\w])/i', $ua)
        && strpos($ua, 'mozilla') === false) {
        return true;
    }

    // Open Graph fetcher заголовки
    if (!empty($_SERVER['HTTP_X_PURPOSE']) && stripos($_SERVER['HTTP_X_PURPOSE'], 'preview') !== false) {
        return true;
    }

    return false;
}

/**
 * Публичный URL короткой ссылки для мета-тегов (всегда go-re.ru)
 */
function getPublicShortUrl($short_code) {
    return rtrim(PUBLIC_BASE_URL, '/') . '/' . ltrim($short_code, '/');
}

/**
 * Публичный URL OG-картинки (всегда HTTPS go-re.ru — так Telegram её точно скачает)
 */
function getPublicOgImageUrl($short_code = '', $revision = '') {
    $base = rtrim(PUBLIC_BASE_URL, '/');
    $code = trim((string)$short_code, '/');
    if ($code === '') {
        return $base . '/og-image.jpg';
    }
    $url = $base . '/og.php?c=' . rawurlencode($code);
    $revision = trim((string)$revision);
    if ($revision !== '') {
        $url .= '&v=' . rawurlencode($revision);
    }
    return $url;
}

function ogImageRevision(array $link = []) {
    return substr(sha1(implode('|', [
        $link['meta_title'] ?? '',
        $link['meta_description'] ?? '',
        $link['meta_image'] ?? '',
        $link['meta_logo'] ?? '',
        $link['meta_og_style'] ?? '',
        $link['meta_og_layout'] ?? '',
        $link['meta_og_use_photo'] ?? '',
        $link['meta_fetched_at'] ?? '',
        'og-render-4',
    ])), 0, 12);
}

/**
 * Текст для meta: без переносов, нормальная длина
 */
function sanitizeMetaText($text, $maxLen = 200) {
    $text = trim(html_entity_decode((string)$text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $text = preg_replace('/\s+/u', ' ', $text);
    $text = trim((string)$text);
    if ($text === '') {
        return '';
    }
    if (mb_strlen($text) > $maxLen) {
        return rtrim(mb_substr($text, 0, $maxLen - 1), " \t.,;:-") . '…';
    }
    return $text;
}

/**
 * Фоновая подгрузка мета сразу после создания ссылки
 */
function rememberOwnedShortCode($short_code) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $code = (string)$short_code;
    if ($code === '') {
        return;
    }
    if (!isset($_SESSION['relink_owned']) || !is_array($_SESSION['relink_owned'])) {
        $_SESSION['relink_owned'] = [];
    }
    $_SESSION['relink_owned'][] = $code;
    $_SESSION['relink_owned'] = array_values(array_unique($_SESSION['relink_owned']));
}

function canEditLinkMeta($short_code) {
    if (checkAdminAuth()) {
        return true;
    }
    $owned = $_SESSION['relink_owned'] ?? [];
    if (in_array((string)$short_code, array_map('strval', $owned), true)) {
        return true;
    }
    return function_exists('canEditHostedByCookie') && canEditHostedByCookie($short_code);
}

function scheduleLinkMetaFetch($short_code, $originalUrl) {
    $code = (string)$short_code;
    $url = (string)$originalUrl;
    if ($code === '' || $url === '' || !isHttpDestinationUrl($url)) {
        return;
    }
    register_shutdown_function(function () use ($code, $url) {
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        @ignore_user_abort(true);
        @set_time_limit(15);
        try {
            $fetched = fetchOriginalPageMeta($url);
            saveLinkMeta($code, $fetched);
        } catch (Exception $e) {
            error_log('RELink scheduleLinkMetaFetch error: ' . $e->getMessage());
        }
    });
}

/**
 * Нормализация описания: суффикс go-re.ru
 */
function finalizeMetaDescription($description, $title = '') {
    $suffix = META_DESCRIPTION_SUFFIX;
    $description = sanitizeMetaText($description, 240);

    if ($description === '') {
        $title = trim(html_entity_decode((string)$title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $description = $title !== '' ? $title : 'Сокращённая ссылка';
    }

    // Убираем старый суффикс, если уже был
    $description = preg_replace('/\s*[-–—]?\s*сокращенная ссылка go-re\.ru\s*$/iu', '', $description);
    $description = rtrim($description, " \t\n\r\0\x0B.-");

    if ($description === '') {
        return $suffix;
    }

    return $description . ' ' . $suffix;
}

/**
 * Абсолютный URL относительно страницы
 */
function absolutizeUrl($url, $baseUrl) {
    $url = trim((string)$url);
    if ($url === '' || $url === '#' || stripos($url, 'data:') === 0) {
        return '';
    }
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }
    if (strpos($url, '//') === 0) {
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';
        return $scheme . ':' . $url;
    }

    $parts = parse_url($baseUrl);
    if (!$parts || empty($parts['host'])) {
        return $url;
    }

    $scheme = $parts['scheme'] ?? 'https';
    $host = $parts['host'];
    $port = isset($parts['port']) ? ':' . $parts['port'] : '';
    $origin = $scheme . '://' . $host . $port;

    if (strpos($url, '/') === 0) {
        return $origin . $url;
    }

    $path = $parts['path'] ?? '/';
    $dir = preg_replace('#/[^/]*$#', '/', $path);
    return $origin . $dir . $url;
}

/**
 * Извлечение meta/OG из HTML
 */
function parseHtmlMeta($html, $pageUrl) {
    $meta = [
        'title' => '',
        'description' => '',
        'image' => '',
        'logo' => '',
        'site_name' => '',
    ];

    if ($html === '' || $html === false) {
        return $meta;
    }

    // Урезаем огромные страницы — meta почти всегда в head
    $chunk = substr($html, 0, 300000);

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = @$dom->loadHTML('<?xml encoding="UTF-8">' . $chunk, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();

    if ($loaded) {
        $xpath = new DOMXPath($dom);

        $og = [];
        foreach ($xpath->query('//meta[@property or @name or @itemprop]') as $node) {
            $key = strtolower(trim(
                $node->getAttribute('property')
                ?: $node->getAttribute('name')
                ?: $node->getAttribute('itemprop')
            ));
            $content = trim($node->getAttribute('content'));
            if ($key !== '' && $content !== '' && !isset($og[$key])) {
                $og[$key] = $content;
            }
        }

        $meta['title'] = $og['og:title']
            ?? $og['twitter:title']
            ?? '';
        if ($meta['title'] === '') {
            $titleNodes = $dom->getElementsByTagName('title');
            if ($titleNodes->length > 0) {
                $meta['title'] = trim($titleNodes->item(0)->textContent);
            }
        }

        $meta['description'] = $og['og:description']
            ?? $og['twitter:description']
            ?? $og['description']
            ?? '';

        $meta['image'] = $og['og:image']
            ?? $og['og:image:secure_url']
            ?? $og['og:image:url']
            ?? $og['twitter:image']
            ?? $og['twitter:image:src']
            ?? $og['image']
            ?? '';

        $meta['site_name'] = $og['og:site_name'] ?? '';
        $meta['logo'] = $og['og:logo']
            ?? $og['og:image:logo']
            ?? $og['logo']
            ?? '';

        if ($meta['logo'] === '') {
            $bestIcon = '';
            $bestSize = 0;
            foreach ($xpath->query('//link[@rel and @href]') as $node) {
                $rel = strtolower($node->getAttribute('rel'));
                $href = trim($node->getAttribute('href'));
                if ($href === '') {
                    continue;
                }
                $isLogo = (strpos($rel, 'apple-touch-icon') !== false)
                    || preg_match('/(?:^|\s)icon(?:\s|$)/', $rel)
                    || strpos($rel, 'shortcut icon') !== false
                    || strpos($rel, 'mask-icon') !== false;
                if (!$isLogo) {
                    continue;
                }
                $sizeScore = 0;
                if (preg_match('/(\d+)/', $node->getAttribute('sizes'), $sm)) {
                    $sizeScore = (int)$sm[1];
                } elseif (strpos($rel, 'apple-touch-icon') !== false) {
                    $sizeScore = 180;
                }
                if ($bestIcon === '' || $sizeScore > $bestSize) {
                    $bestIcon = $href;
                    $bestSize = $sizeScore;
                }
            }
            $meta['logo'] = $bestIcon;
        }
    }

    // Fallback regex, если DOM не справился
    if ($meta['title'] === '' && preg_match('/<title[^>]*>(.*?)<\/title>/is', $chunk, $m)) {
        $meta['title'] = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if ($meta['description'] === '' && preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']/i', $chunk, $m)) {
        $meta['description'] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if ($meta['image'] === '' && preg_match('/<meta[^>]+property=["\']og:image(?::secure_url|:url)?["\'][^>]+content=["\']([^"\']+)["\']/i', $chunk, $m)) {
        $meta['image'] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $chunk, $ldBlocks)) {
        foreach ($ldBlocks[1] as $rawJson) {
            $json = json_decode(html_entity_decode(trim($rawJson), ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            if (!is_array($json)) {
                continue;
            }
            $nodes = isset($json[0]) ? $json : [$json];
            foreach ($nodes as $node) {
                if (!is_array($node)) {
                    continue;
                }
                if ($meta['image'] === '') {
                    $ldImage = $node['image'] ?? ($node['thumbnailUrl'] ?? '');
                    if (is_array($ldImage)) {
                        $ldImage = $ldImage['url'] ?? ($ldImage[0]['url'] ?? ($ldImage[0] ?? ''));
                    }
                    if (is_string($ldImage) && $ldImage !== '') {
                        $meta['image'] = trim($ldImage);
                    }
                }
                if ($meta['logo'] === '') {
                    $ldLogo = $node['logo'] ?? null;
                    foreach (['publisher', 'brand', 'organization'] as $orgKey) {
                        if ($ldLogo !== null && $ldLogo !== '') {
                            break;
                        }
                        if (isset($node[$orgKey]) && is_array($node[$orgKey])) {
                            $ldLogo = $node[$orgKey]['logo'] ?? null;
                        }
                    }
                    if (is_array($ldLogo)) {
                        $ldLogo = $ldLogo['url'] ?? ($ldLogo[0]['url'] ?? ($ldLogo[0] ?? ''));
                    }
                    if (is_string($ldLogo) && $ldLogo !== '') {
                        $meta['logo'] = trim($ldLogo);
                    }
                }
            }
            if ($meta['image'] !== '' && $meta['logo'] !== '') {
                break;
            }
        }
    }
    if ($meta['logo'] === '' && preg_match('/<meta[^>]+(?:property|name|itemprop)=["\'](?:og:logo|og:image:logo|logo)["\'][^>]+content=["\']([^"\']+)["\']/i', $chunk, $m)) {
        $meta['logo'] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if (empty($meta['logo']) && preg_match('/<link[^>]+rel=["\'][^"\']*apple-touch-icon[^"\']*["\'][^>]*>/i', $chunk, $m)) {
        if (preg_match('/href=["\']([^"\']+)["\']/i', $m[0], $h)) {
            $meta['logo'] = trim(html_entity_decode($h[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
    }

    $meta['title'] = trim(html_entity_decode($meta['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $meta['description'] = trim(html_entity_decode($meta['description'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $meta['image'] = absolutizeUrl($meta['image'], $pageUrl);
    $meta['logo'] = absolutizeUrl($meta['logo'] ?? '', $pageUrl);
    if ($meta['logo'] !== '' && $meta['logo'] === $meta['image']) {
        // если logo совпал с og:image — всё равно оставляем, в редакторе можно убрать
    }
    $meta['site_name'] = trim(html_entity_decode($meta['site_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    // Ограничения длины
    if (mb_strlen($meta['title']) > 200) {
        $meta['title'] = mb_substr($meta['title'], 0, 197) . '…';
    }
    if (mb_strlen($meta['description']) > 500) {
        $meta['description'] = mb_substr($meta['description'], 0, 497) . '…';
    }

    return $meta;
}

/**
 * Загрузка HTML страницы для мета
 */
function fetchPageHtml($url) {
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    $headers = [
        'Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
        'Accept-Language: ru-RU,ru;q=0.9,en;q=0.8',
    ];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_ENCODING => '',
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 400) {
            return false;
        }
        if ($contentType !== '' && stripos($contentType, 'text/html') === false && stripos($contentType, 'application/xhtml') === false) {
            // всё равно пробуем, если похоже на HTML
            if (stripos($body, '<html') === false && stripos($body, '<head') === false) {
                return false;
            }
        }
        return $body;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'follow_location' => 1,
            'header' => implode("\r\n", array_merge($headers, [
                'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            ])) . "\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    return @file_get_contents($url, false, $context);
}

/**
 * Получение сырой мета с оригинальной страницы
 */
function fetchOriginalPageMeta($url) {
    if (!isHttpDestinationUrl($url)) {
        return [
            'title' => '',
            'description' => '',
            'image' => '',
            'logo' => '',
            'site_name' => '',
        ];
    }
    $html = fetchPageHtml($url);
    if ($html === false) {
        return [
            'title' => '',
            'description' => '',
            'image' => '',
            'logo' => '',
            'site_name' => '',
        ];
    }
    return parseHtmlMeta($html, $url);
}

/**
 * Сохранение мета в БД
 */
function saveLinkMeta($short_code, array $meta) {
    try {
        $existing = dbQueryOne(
            "SELECT meta_og_locked, meta_title, meta_description FROM links WHERE short_code = ?",
            [$short_code]
        );
        $locked = !empty($existing['meta_og_locked']);
        $title = $meta['title'] ?? '';
        $description = $meta['description'] ?? '';
        if ($locked) {
            $title = $existing['meta_title'] ?? $title;
            $description = $existing['meta_description'] ?? $description;
        }

        $db = getDbConnection();
        $now = date('Y-m-d H:i:s');

        if ($db instanceof PDO) {
            $stmt = $db->prepare("
                UPDATE links SET
                    meta_title = ?,
                    meta_description = ?,
                    meta_image = ?,
                    meta_logo = ?,
                    meta_site_name = ?,
                    meta_fetched_at = ?
                WHERE short_code = ?
            ");
            $stmt->execute([
                $title,
                $description,
                $meta['image'] ?? '',
                $meta['logo'] ?? '',
                $meta['site_name'] ?? '',
                $now,
                $short_code,
            ]);
        } else {
            $stmt = $db->prepare("
                UPDATE links SET
                    meta_title = ?,
                    meta_description = ?,
                    meta_image = ?,
                    meta_logo = ?,
                    meta_site_name = ?,
                    meta_fetched_at = ?
                WHERE short_code = ?
            ");
            $stmt->bindValue(1, $title, SQLITE3_TEXT);
            $stmt->bindValue(2, $description, SQLITE3_TEXT);
            $stmt->bindValue(3, $meta['image'] ?? '', SQLITE3_TEXT);
            $stmt->bindValue(4, $meta['logo'] ?? '', SQLITE3_TEXT);
            $stmt->bindValue(5, $meta['site_name'] ?? '', SQLITE3_TEXT);
            $stmt->bindValue(6, $now, SQLITE3_TEXT);
            $stmt->bindValue(7, $short_code, SQLITE3_TEXT);
            $stmt->execute();
        }
        return true;
    } catch (Exception $e) {
        error_log('RELink saveLinkMeta error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Мета для короткой ссылки: оригинал + go-re.ru
 *
 * @param bool $allowFetch  false — только кэш/фолбэки (быстрый редирект для людей)
 */
function resolveShortLinkMeta($short_code, $originalUrl, array $cached = [], $forceRefresh = false, $allowFetch = true) {
    if (function_exists('isHostedLinkKind') && isHostedLinkKind($cached['kind'] ?? '')) {
        return hostedResolveMeta($short_code, $cached);
    }
    $hasCache = !empty($cached['meta_fetched_at']);
    $raw = [
        'title' => $cached['meta_title'] ?? '',
        'description' => $cached['meta_description'] ?? '',
        'image' => $cached['meta_image'] ?? '',
        'site_name' => $cached['meta_site_name'] ?? '',
    ];

    if ((!$hasCache || $forceRefresh) && $allowFetch && isHttpDestinationUrl($originalUrl)) {
        $fetched = fetchOriginalPageMeta($originalUrl);
        saveLinkMeta($short_code, $fetched);
        $locked = !empty($cached['meta_og_locked']);
        if ($locked) {
            $raw['image'] = $fetched['image'] !== '' ? $fetched['image'] : ($raw['image'] ?? '');
        } else {
            $raw = $fetched;
        }
    }

    $publicUrl = getPublicShortUrl($short_code);
    $title = sanitizeMetaText($raw['title'] ?? '', 110);
    if ($title === '') {
        if (isAppDestinationUrl($originalUrl)) {
            $title = 'Переход в ' . destinationAppLabel($originalUrl);
        } else {
            $host = parse_url($originalUrl, PHP_URL_HOST);
            $title = $host ? $host : ('Ссылка на ' . PUBLIC_DOMAIN);
        }
    }

    $description = finalizeMetaDescription($raw['description'] ?? '', $title);

    return [
        'title' => $title,
        'description' => $description,
        'image' => getPublicOgImageUrl($short_code, ogImageRevision($cached)),
        'image_width' => 1200,
        'image_height' => 630,
        'image_type' => 'image/jpeg',
        'site_name' => PUBLIC_DOMAIN,
        'url' => $publicUrl,
        'original_url' => $originalUrl,
    ];
}

/**
 * HTML head-теги OG/Twitter для короткой ссылки
 */
function renderMetaTagsHtml(array $meta) {
    $title = htmlspecialchars($meta['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $description = htmlspecialchars($meta['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $image = htmlspecialchars($meta['image'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $url = htmlspecialchars($meta['url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $siteName = htmlspecialchars($meta['site_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $domain = htmlspecialchars(PUBLIC_DOMAIN, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $imageType = htmlspecialchars($meta['image_type'] ?? 'image/jpeg', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $imageWidth = (int)($meta['image_width'] ?? 1200);
    $imageHeight = (int)($meta['image_height'] ?? 630);
    $ogType = htmlspecialchars($meta['og_type'] ?? 'website', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return <<<HTML
    <title>{$title}</title>
    <meta name="description" content="{$description}">
    <link rel="canonical" href="{$url}">

    <meta property="og:type" content="{$ogType}">
    <meta property="og:site_name" content="{$siteName}">
    <meta property="og:title" content="{$title}">
    <meta property="og:description" content="{$description}">
    <meta property="og:url" content="{$url}">
    <meta property="og:locale" content="ru_RU">
    <meta property="og:image" content="{$image}">
    <meta property="og:image:secure_url" content="{$image}">
    <meta property="og:image:type" content="{$imageType}">
    <meta property="og:image:width" content="{$imageWidth}">
    <meta property="og:image:height" content="{$imageHeight}">
    <meta property="og:image:alt" content="{$title}">
    <meta property="vk:image" content="{$image}">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{$title}">
    <meta name="twitter:description" content="{$description}">
    <meta name="twitter:image" content="{$image}">
    <meta name="twitter:image:alt" content="{$title}">
    <meta name="twitter:url" content="{$url}">

    <meta name="application-name" content="{$domain}">
HTML;
}

/**
 * Страница превью/редиректа короткой ссылки с мета go-re.ru
 *
 * @param bool $doRedirect  true — мгновенный редирект для людей
 */
function renderShortLinkPreviewPage($short_code, $originalUrl, array $linkInfo = [], $doRedirect = false) {
    $needsBackgroundFetch = false;

    if ($doRedirect) {
        // Людям не блокируем ответ ожиданием сети
        $allowFetch = false;
        $needsBackgroundFetch = empty($linkInfo['meta_fetched_at']);
    } else {
        // Ботам/превью — тянем мету синхронно
        $allowFetch = true;
        $needsBackgroundFetch = false;
    }

    $meta = resolveShortLinkMeta($short_code, $originalUrl, $linkInfo, false, $allowFetch);

    $title = htmlspecialchars($meta['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $description = htmlspecialchars($meta['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $image = htmlspecialchars($meta['image'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $publicUrl = htmlspecialchars($meta['url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $target = htmlspecialchars($originalUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $metaTags = renderMetaTagsHtml($meta);
    $targetJs = json_encode($originalUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $redirectHead = '';
    $redirectBody = '';
    if ($doRedirect) {
        $redirectHead = "    <meta http-equiv=\"refresh\" content=\"0;url={$target}\">\n"
            . "    <script>window.location.replace({$targetJs});</script>\n";
        $redirectBody = "<p><a href=\"{$target}\">Переход…</a></p>\n";
    }

    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: public, max-age=300');

    if ($needsBackgroundFetch && isHttpDestinationUrl($originalUrl)) {
        $codeForMeta = $short_code;
        $urlForMeta = $originalUrl;
        register_shutdown_function(function () use ($codeForMeta, $urlForMeta) {
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            @ignore_user_abort(true);
            @set_time_limit(15);
            try {
                $fetched = fetchOriginalPageMeta($urlForMeta);
                saveLinkMeta($codeForMeta, $fetched);
            } catch (Exception $e) {
                error_log('RELink background meta fetch error: ' . $e->getMessage());
            }
        });
    }

    echo <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
{$metaTags}
{$redirectHead}    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
</head>
<body>
    <article>
        <h1>{$title}</h1>
        <p>{$description}</p>
        <p><a href="{$target}">{$publicUrl}</a></p>
        <img src="{$image}" alt="{$title}" width="1200" height="630">
        {$redirectBody}
    </article>
</body>
</html>
HTML;
    exit;
}

/**
 * Отдача JPEG-превью для Telegram/OG
 */
function serveOgImage($short_code = '') {
    $jpeg = buildOgImageJpeg($short_code);
    if ($jpeg === '') {
        $jpeg = renderBrandedOgJpeg();
    }

    if (!headers_sent()) {
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . strlen($jpeg));
        header('Cache-Control: public, max-age=86400');
        header('X-Robots-Tag: noindex');
    }
    echo $jpeg;
    exit;
}

function getOgCacheDir() {
    $dir = dirname(DB_FILE) . '/og';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function getOgCachePath($short_code, $revision = '') {
    $key = $short_code === '' ? 'default' : sha1((string)$short_code);
    $rev = $revision !== '' ? $revision : 'base';
    return getOgCacheDir() . '/og-v2-' . $key . '-' . $rev . '.jpg';
}

function ogCardStyleCatalog() {
    return [
        'midnight' => [
            'id' => 'midnight', 'name' => 'Midnight', 'tag' => 'Классика',
            'bg1' => '#0b1220', 'bg2' => '#1e293b', 'accent' => '#60a5fa',
            'title' => '#f8fafc', 'muted' => '#94a3b8', 'brand' => '#ffffff', 'domain' => '#93c5fd',
            'glass' => false, 'frame' => false, 'vignette' => 0.18, 'layout' => 'left',
        ],
        'aurora' => [
            'id' => 'aurora', 'name' => 'Aurora', 'tag' => 'Неон',
            'bg1' => '#0f172a', 'bg2' => '#4c1d95', 'accent' => '#22d3ee',
            'title' => '#f5f3ff', 'muted' => '#c4b5fd', 'brand' => '#a5f3fc', 'domain' => '#67e8f9',
            'glass' => true, 'frame' => false, 'vignette' => 0.2, 'layout' => 'spotlight',
        ],
        'cinema' => [
            'id' => 'cinema', 'name' => 'Cinema', 'tag' => 'Постер',
            'bg1' => '#020617', 'bg2' => '#111827', 'accent' => '#f43f5e',
            'title' => '#fff7ed', 'muted' => '#e2e8f0', 'brand' => '#fda4af', 'domain' => '#fecdd3',
            'glass' => false, 'frame' => false, 'vignette' => 0.55, 'layout' => 'banner',
        ],
        'glass' => [
            'id' => 'glass', 'name' => 'Glass', 'tag' => 'Стекло',
            'bg1' => '#082f49', 'bg2' => '#0ea5e9', 'accent' => '#e0f2fe',
            'title' => '#ffffff', 'muted' => '#e0f2fe', 'brand' => '#ffffff', 'domain' => '#bae6fd',
            'glass' => true, 'frame' => false, 'vignette' => 0.3, 'layout' => 'left',
        ],
        'noir' => [
            'id' => 'noir', 'name' => 'Noir', 'tag' => 'Редакционный',
            'bg1' => '#050505', 'bg2' => '#171717', 'accent' => '#fafafa',
            'title' => '#fafafa', 'muted' => '#a3a3a3', 'brand' => '#ffffff', 'domain' => '#d4d4d4',
            'glass' => false, 'frame' => true, 'vignette' => 0.15, 'layout' => 'magazine',
        ],
        'sunset' => [
            'id' => 'sunset', 'name' => 'Sunset', 'tag' => 'Тепло',
            'bg1' => '#7c2d12', 'bg2' => '#fb7185', 'accent' => '#fdba74',
            'title' => '#fff7ed', 'muted' => '#fed7aa', 'brand' => '#ffedd5', 'domain' => '#fed7aa',
            'glass' => true, 'frame' => false, 'vignette' => 0.2, 'layout' => 'center',
        ],
        'paper' => [
            'id' => 'paper', 'name' => 'Paper', 'tag' => 'Светлый',
            'bg1' => '#fffbeb', 'bg2' => '#f5e6c8', 'accent' => '#b45309',
            'title' => '#1c1917', 'muted' => '#57534e', 'brand' => '#9a3412', 'domain' => '#b45309',
            'glass' => false, 'frame' => false, 'vignette' => 0, 'layout' => 'hero',
        ],
        'neon' => [
            'id' => 'neon', 'name' => 'Neon', 'tag' => 'Кибер',
            'bg1' => '#020617', 'bg2' => '#831843', 'accent' => '#22d3ee',
            'title' => '#ecfeff', 'muted' => '#f9a8d4', 'brand' => '#22d3ee', 'domain' => '#f472b6',
            'glass' => false, 'frame' => false, 'vignette' => 0.3, 'layout' => 'hero',
        ],
        'ember' => [
            'id' => 'ember', 'name' => 'Ember', 'tag' => 'Жар',
            'bg1' => '#1c0a0a', 'bg2' => '#9a3412', 'accent' => '#fb923c',
            'title' => '#fff7ed', 'muted' => '#fed7aa', 'brand' => '#fdba74', 'domain' => '#fb923c',
            'glass' => false, 'frame' => false, 'vignette' => 0.28, 'layout' => 'bottom',
        ],
        'frost' => [
            'id' => 'frost', 'name' => 'Frost', 'tag' => 'Лёд',
            'bg1' => '#082f49', 'bg2' => '#0e7490', 'accent' => '#67e8f9',
            'title' => '#ecfeff', 'muted' => '#bae6fd', 'brand' => '#a5f3fc', 'domain' => '#7dd3fc',
            'glass' => true, 'frame' => false, 'vignette' => 0.22, 'layout' => 'right',
        ],
    ];
}

function ogLayoutPresets() {
    return [
        'left' => [
            'v' => 3,
            'brand' => ['x' => 15.5, 'y' => 13, 'w' => 34, 'fs' => 20],
            'title' => ['x' => 6.5, 'y' => 30, 'w' => 42, 'fs' => 44],
            'desc' => ['x' => 6.5, 'y' => 56, 'w' => 42, 'fs' => 19],
            'domain' => ['x' => 6.5, 'y' => 86, 'w' => 42, 'fs' => 18],
            'photo' => ['x' => 52, 'y' => 9, 'w' => 42, 'h' => 82, 'on' => 1, 'fit' => 'contain'],
            'logo' => ['x' => 6.5, 'y' => 11, 'w' => 7, 'h' => 13.3, 'on' => 1],
        ],
        'right' => [
            'v' => 3,
            'brand' => ['x' => 54.5, 'y' => 13, 'w' => 38, 'fs' => 20],
            'title' => ['x' => 45.5, 'y' => 30, 'w' => 48, 'fs' => 44],
            'desc' => ['x' => 45.5, 'y' => 56, 'w' => 48, 'fs' => 19],
            'domain' => ['x' => 45.5, 'y' => 86, 'w' => 48, 'fs' => 18],
            'photo' => ['x' => 5.5, 'y' => 9, 'w' => 36, 'h' => 82, 'on' => 1, 'fit' => 'contain'],
            'logo' => ['x' => 45.5, 'y' => 11, 'w' => 7, 'h' => 13.3, 'on' => 1],
        ],
        'center' => [
            'v' => 3,
            'brand' => ['x' => 15, 'y' => 62, 'w' => 50, 'fs' => 18],
            'title' => ['x' => 6.5, 'y' => 73, 'w' => 86, 'fs' => 36],
            'desc' => ['x' => 6.5, 'y' => 88, 'w' => 56, 'fs' => 16],
            'domain' => ['x' => 68, 'y' => 88, 'w' => 26, 'fs' => 16],
            'photo' => ['x' => 6, 'y' => 6, 'w' => 88, 'h' => 52, 'on' => 1, 'fit' => 'cover'],
            'logo' => ['x' => 6.5, 'y' => 60.5, 'w' => 6.5, 'h' => 12.4, 'on' => 1],
        ],
        'bottom' => [
            'v' => 3,
            'brand' => ['x' => 15.5, 'y' => 48, 'w' => 34, 'fs' => 18],
            'title' => ['x' => 6.5, 'y' => 62, 'w' => 42, 'fs' => 38],
            'desc' => ['x' => 6.5, 'y' => 78, 'w' => 42, 'fs' => 17],
            'domain' => ['x' => 6.5, 'y' => 90, 'w' => 42, 'fs' => 16],
            'photo' => ['x' => 52, 'y' => 7, 'w' => 42, 'h' => 86, 'on' => 1, 'fit' => 'contain'],
            'logo' => ['x' => 6.5, 'y' => 46, 'w' => 7, 'h' => 13.3, 'on' => 1],
        ],
        'hero' => [
            'v' => 3,
            'brand' => ['x' => 15.5, 'y' => 11, 'w' => 40, 'fs' => 18],
            'title' => ['x' => 6.5, 'y' => 26, 'w' => 56, 'fs' => 52],
            'desc' => ['x' => 6.5, 'y' => 66, 'w' => 50, 'fs' => 18],
            'domain' => ['x' => 6.5, 'y' => 88, 'w' => 40, 'fs' => 16],
            'photo' => ['x' => 66, 'y' => 16, 'w' => 28, 'h' => 68, 'on' => 1, 'fit' => 'contain'],
            'logo' => ['x' => 6.5, 'y' => 9, 'w' => 7, 'h' => 13.3, 'on' => 1],
        ],
        'magazine' => [
            'v' => 3,
            'brand' => ['x' => 14.5, 'y' => 8, 'w' => 36, 'fs' => 16],
            'title' => ['x' => 6, 'y' => 20, 'w' => 88, 'fs' => 46],
            'desc' => ['x' => 6, 'y' => 52, 'w' => 36, 'fs' => 18],
            'domain' => ['x' => 6, 'y' => 88, 'w' => 36, 'fs' => 16],
            'photo' => ['x' => 46, 'y' => 48, 'w' => 48, 'h' => 44, 'on' => 1, 'fit' => 'contain'],
            'logo' => ['x' => 6, 'y' => 6.5, 'w' => 6.5, 'h' => 12.4, 'on' => 1],
        ],
        'spotlight' => [
            'v' => 3,
            'brand' => ['x' => 14.5, 'y' => 12, 'w' => 24, 'fs' => 16],
            'title' => ['x' => 6, 'y' => 28, 'w' => 32, 'fs' => 38],
            'desc' => ['x' => 6, 'y' => 58, 'w' => 30, 'fs' => 16],
            'domain' => ['x' => 6, 'y' => 86, 'w' => 28, 'fs' => 16],
            'photo' => ['x' => 40, 'y' => 6, 'w' => 54, 'h' => 88, 'on' => 1, 'fit' => 'cover'],
            'logo' => ['x' => 6, 'y' => 10, 'w' => 6.5, 'h' => 12.4, 'on' => 1],
        ],
        'banner' => [
            'v' => 3,
            'brand' => ['x' => 15, 'y' => 68, 'w' => 50, 'fs' => 16],
            'title' => ['x' => 6.5, 'y' => 76, 'w' => 70, 'fs' => 34],
            'desc' => ['x' => 6.5, 'y' => 90, 'w' => 50, 'fs' => 15],
            'domain' => ['x' => 70, 'y' => 90, 'w' => 24, 'fs' => 15],
            'photo' => ['x' => 4, 'y' => 4, 'w' => 92, 'h' => 60, 'on' => 1, 'fit' => 'cover'],
            'logo' => ['x' => 6.5, 'y' => 66.5, 'w' => 6.5, 'h' => 12.4, 'on' => 1],
        ],
    ];
}

function ogLayoutPresetMeta() {
    return [
        'left' => ['name' => 'Сплит', 'hint' => 'Текст слева, кадр справа'],
        'right' => ['name' => 'Зеркало', 'hint' => 'Фото слева, текст справа'],
        'center' => ['name' => 'Обложка', 'hint' => 'Широкий кадр сверху'],
        'bottom' => ['name' => 'Постер', 'hint' => 'Киношный кадр и титры'],
        'hero' => ['name' => 'Герой', 'hint' => 'Крупный заголовок'],
        'magazine' => ['name' => 'Журнал', 'hint' => 'Заголовок на всю ширину'],
        'spotlight' => ['name' => 'Кадр', 'hint' => 'Фото во весь рост'],
        'banner' => ['name' => 'Плакат', 'hint' => 'Картинка и подпись снизу'],
    ];
}

function ogPresetThumbHtml(array $layout) {
    $bits = '';
    $photo = $layout['photo'] ?? null;
    if (is_array($photo)) {
        $bits .= sprintf(
            '<i class="og-mini-photo" style="left:%.1f%%;top:%.1f%%;width:%.1f%%;height:%.1f%%"></i>',
            (float)($photo['x'] ?? 50),
            (float)($photo['y'] ?? 10),
            (float)($photo['w'] ?? 40),
            (float)($photo['h'] ?? 70)
        );
    }
    $logo = $layout['logo'] ?? null;
    if (is_array($logo)) {
        $bits .= sprintf(
            '<i class="og-mini-logo" style="left:%.1f%%;top:%.1f%%;width:%.1f%%;height:%.1f%%"></i>',
            (float)($logo['x'] ?? 6),
            (float)($logo['y'] ?? 10),
            max(5, (float)($logo['w'] ?? 7)),
            max(8, (float)($logo['h'] ?? 12))
        );
    }
    $bars = ['brand' => 6, 'title' => 13, 'desc' => 7, 'domain' => 5];
    foreach ($bars as $key => $h) {
        $p = $layout[$key] ?? null;
        if (!is_array($p)) {
            continue;
        }
        $bits .= sprintf(
            '<i class="og-mini-%s" style="left:%.1f%%;top:%.1f%%;width:%.1f%%;height:%.1f%%"></i>',
            $key,
            (float)($p['x'] ?? 6),
            (float)($p['y'] ?? 20),
            max(10, (float)($p['w'] ?? 40)),
            $h
        );
    }
    return '<div class="og-preset-mini">' . $bits . '</div>';
}

function ensureOgUserPresetsTable() {
    static $ready = false;
    if ($ready) {
        return;
    }
    $db = getDbConnection();
    if (function_exists('initOgUserPresetsTable')) {
        initOgUserPresetsTable($db);
    } else {
        $db->exec("CREATE TABLE IF NOT EXISTS og_user_presets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            owner_key TEXT NOT NULL,
            name TEXT NOT NULL,
            style TEXT NOT NULL,
            layout TEXT NOT NULL,
            use_photo INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");
    }
    $ready = true;
}

function ogPresetOwnerKey() {
    if (function_exists('checkAdminAuth') && checkAdminAuth()) {
        return 'admin';
    }
    $cookie = (string)($_COOKIE['relink_og_uid'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9]{16,48}$/', $cookie)) {
        $cookie = bin2hex(random_bytes(12));
        if (!headers_sent()) {
            setcookie('relink_og_uid', $cookie, [
                'expires' => time() + 86400 * 400,
                'path' => '/',
                'samesite' => 'Lax',
                'httponly' => true,
                'secure' => (
                    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
                ),
            ]);
        }
        $_COOKIE['relink_og_uid'] = $cookie;
    }
    return $cookie;
}

function listOgUserPresets() {
    ensureOgUserPresetsTable();
    $key = ogPresetOwnerKey();
    $rows = dbQueryAll(
        "SELECT id, name, style, layout, use_photo FROM og_user_presets WHERE owner_key = ? ORDER BY id DESC LIMIT 24",
        [$key]
    );
    $out = [];
    $catalog = ogCardStyleCatalog();
    foreach ($rows as $row) {
        $style = (string)($row['style'] ?? 'midnight');
        if (!isset($catalog[$style])) {
            $style = 'midnight';
        }
        $layout = json_decode((string)$row['layout'], true);
        $out[] = [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'style' => $style,
            'layout' => normalizeOgLayout(is_array($layout) ? $layout : null, $style),
            'use_photo' => ((int)($row['use_photo'] ?? 0)) === 1,
        ];
    }
    return $out;
}

function saveOgUserPreset($name, $style, $layout, $usePhoto) {
    ensureOgUserPresetsTable();
    $key = ogPresetOwnerKey();
    $name = trim(preg_replace('/\s+/u', ' ', (string)$name));
    $name = sanitizeMetaText($name, 40);
    if ($name === '') {
        $name = 'Мой пресет';
    }
    $catalog = ogCardStyleCatalog();
    if (!isset($catalog[$style])) {
        $style = 'midnight';
    }
    $layout = normalizeOgLayout($layout, $style);
    $payload = json_encode($layout, JSON_UNESCAPED_UNICODE);
    $use = $usePhoto ? 1 : 0;
    $existing = dbQueryOne(
        "SELECT id FROM og_user_presets WHERE owner_key = ? AND name = ?",
        [$key, $name]
    );
    if ($existing) {
        dbExecute(
            "UPDATE og_user_presets SET style = ?, layout = ?, use_photo = ? WHERE id = ? AND owner_key = ?",
            [$style, $payload, $use, (int)$existing['id'], $key]
        );
        return (int)$existing['id'];
    }
    $countRow = dbQueryOne("SELECT COUNT(*) AS c FROM og_user_presets WHERE owner_key = ?", [$key]);
    if ((int)($countRow['c'] ?? 0) >= 24) {
        throw new Exception('Можно сохранить не больше 24 пресетов');
    }
    return (int)dbExecute(
        "INSERT INTO og_user_presets (owner_key, name, style, layout, use_photo) VALUES (?, ?, ?, ?, ?)",
        [$key, $name, $style, $payload, $use]
    );
}

function deleteOgUserPreset($id) {
    ensureOgUserPresetsTable();
    $id = (int)$id;
    if ($id < 1) {
        return false;
    }
    dbExecute("DELETE FROM og_user_presets WHERE id = ? AND owner_key = ?", [$id, ogPresetOwnerKey()]);
    return true;
}

function normalizeOgLayout($layout, $styleId = 'midnight') {
    $styles = ogCardStyleCatalog();
    $presetKey = $styles[$styleId]['layout'] ?? 'left';
    $presets = ogLayoutPresets();
    $base = $presets[$presetKey] ?? $presets['left'];
    if (!is_array($layout)) {
        return $base;
    }
    $out = $base;
    $savedOn = [];
    foreach (['photo', 'logo'] as $key) {
        if (isset($layout[$key]) && is_array($layout[$key]) && array_key_exists('on', $layout[$key])) {
            $savedOn[$key] = (int)!empty($layout[$key]['on']);
        }
    }
    $version = (int)($layout['v'] ?? 0);
    if ($version < 2) {
        foreach ($savedOn as $key => $on) {
            $out[$key]['on'] = $on;
        }
        $out['v'] = 3;
        return $out;
    }
    foreach (['brand', 'title', 'desc', 'domain'] as $key) {
        $src = (isset($layout[$key]) && is_array($layout[$key])) ? $layout[$key] : [];
        $def = $base[$key];
        $out[$key] = [
            'x' => max(0, min(90, (float)($src['x'] ?? $def['x']))),
            'y' => max(0, min(90, (float)($src['y'] ?? $def['y']))),
            'w' => max(10, min(92, (float)($src['w'] ?? $def['w']))),
            'fs' => max(11, min(72, (float)($src['fs'] ?? $def['fs']))),
        ];
    }
    foreach (['photo', 'logo'] as $key) {
        $src = (isset($layout[$key]) && is_array($layout[$key])) ? $layout[$key] : [];
        $def = $base[$key];
        $fit = strtolower((string)($src['fit'] ?? $def['fit'] ?? 'contain'));
        if ($fit !== 'cover') {
            $fit = 'contain';
        }
        $out[$key] = [
            'x' => max(0, min(92, (float)($src['x'] ?? $def['x']))),
            'y' => max(0, min(92, (float)($src['y'] ?? $def['y']))),
            'w' => max(4, min(92, (float)($src['w'] ?? $def['w']))),
            'h' => max(4, min(92, (float)($src['h'] ?? $def['h']))),
            'on' => isset($src['on']) ? (int)!empty($src['on']) : (int)$def['on'],
        ];
        if ($key === 'photo') {
            $out[$key]['fit'] = $fit;
        }
    }
    $out['v'] = 3;
    return $out;
}

function buildOgImageJpeg($short_code = '') {
    $code = trim((string)$short_code, '/');
    $link = null;

    if ($code !== '') {
        try {
            $link = getOriginalUrl($code, false);
        } catch (Exception $e) {
            $link = null;
        }
    }

    $title = '';
    $description = '';
    $sourceImage = '';
    $styleId = 'midnight';
    $layout = null;
    $usePhoto = true;
    $hasCustomStyle = false;

    if ($link) {
        $title = sanitizeMetaText($link['meta_title'] ?? '', 90);
        if ($title === '') {
            $host = parse_url($link['url'] ?? '', PHP_URL_HOST);
            $title = $host ? (string)$host : '';
        }
        $description = sanitizeMetaText($link['meta_description'] ?? '', 180);
        $sourceImage = trim((string)($link['meta_image'] ?? ''));
        $styleId = trim((string)($link['meta_og_style'] ?? ''));
        $hasCustomStyle = $styleId !== '';
        if ($styleId === '') {
            $styleId = 'midnight';
        }
        $layout = json_decode((string)($link['meta_og_layout'] ?? ''), true);
        $usePhoto = ((int)($link['meta_og_use_photo'] ?? 1)) === 1;
        $sourceLogo = trim((string)($link['meta_logo'] ?? ''));
    } else {
        $sourceLogo = '';
    }

    $revision = $link ? ogImageRevision($link) : 'default';
    $cachePath = getOgCachePath($code, $revision);
    if (is_file($cachePath)) {
        $cached = @file_get_contents($cachePath);
        if ($cached !== false && $cached !== '') {
            return $cached;
        }
    }

    $jpeg = '';
    if (!$hasCustomStyle && $usePhoto && $sourceImage !== '' && empty($link['meta_og_locked'])) {
        $jpeg = downloadAndNormalizeOgImage($sourceImage);
    }
    if ($jpeg === '') {
        $jpeg = renderStyledOgJpeg([
            'title' => $title,
            'description' => $description,
            'style' => $styleId,
            'layout' => $layout,
            'photo' => $sourceImage,
            'logo' => $sourceLogo,
            'use_photo' => $usePhoto,
        ]);
    }
    if ($jpeg !== '' && is_dir(getOgCacheDir()) && is_writable(getOgCacheDir())) {
        @file_put_contents($cachePath, $jpeg, LOCK_EX);
    }
    return $jpeg;
}

function isSafeRemoteImageUrl($url) {
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) {
        return false;
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if ($scheme !== 'http' && $scheme !== 'https') {
        return false;
    }
    $host = strtolower((string)$parts['host']);
    if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1') {
        return false;
    }
    $ip = gethostbyname($host);
    if ($ip === $host) {
        return filter_var($host, FILTER_VALIDATE_IP)
            ? (bool)filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            : true;
    }
    return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

function downloadAndNormalizeOgImage($url) {
    if (!isSafeRemoteImageUrl($url) || !function_exists('imagecreatefromstring')) {
        return '';
    }

    $bin = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER => [
                'Accept: image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_ENCODING => '',
        ]);
        $bin = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($bin === false || $code < 200 || $code >= 400) {
            return '';
        }
        if ($ctype !== '' && stripos($ctype, 'image/') === false && stripos($ctype, 'octet-stream') === false) {
            return '';
        }
    } else {
        $bin = @file_get_contents($url);
        if ($bin === false) {
            return '';
        }
    }

    if (strlen($bin) < 32 || strlen($bin) > 5 * 1024 * 1024) {
        return '';
    }

    $src = @imagecreatefromstring($bin);
    if (!$src) {
        return '';
    }

    $sw = imagesx($src);
    $sh = imagesy($src);
    if ($sw < 200 || $sh < 200) {
        imagedestroy($src);
        return '';
    }

    $tw = 1200;
    $th = 630;
    $dst = imagecreatetruecolor($tw, $th);
    $bg = imagecolorallocate($dst, 17, 24, 39);
    imagefilledrectangle($dst, 0, 0, $tw, $th, $bg);

    $scale = max($tw / $sw, $th / $sh);
    $nw = (int)round($sw * $scale);
    $nh = (int)round($sh * $scale);
    $x = (int)(($tw - $nw) / 2);
    $y = (int)(($th - $nh) / 2);
    imagecopyresampled($dst, $src, $x, $y, 0, 0, $nw, $nh, $sw, $sh);
    imagedestroy($src);

    $bar = imagecolorallocate($dst, 17, 24, 39);
    $blue = imagecolorallocate($dst, 59, 130, 246);
    $white = imagecolorallocate($dst, 229, 231, 235);
    imagefilledrectangle($dst, 0, $th - 46, $tw, $th, $bar);
    imagefilledrectangle($dst, 0, $th - 50, $tw, $th - 46, $blue);
    $font = findOgFont();
    $label = defined('PUBLIC_DOMAIN') ? PUBLIC_DOMAIN : 'go-re.ru';
    if ($font) {
        imagettftext($dst, 16, 0, 28, $th - 18, $white, $font, $label);
    } else {
        imagestring($dst, 3, 28, $th - 32, $label, $white);
    }

    ob_start();
    imagejpeg($dst, null, 86);
    $jpeg = ob_get_clean();
    imagedestroy($dst);
    return is_string($jpeg) ? $jpeg : '';
}

function findOgFont($bold = false) {
    $regular = [
        __DIR__ . '/assets/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        '/usr/share/fonts/truetype/freefont/FreeSans.ttf',
        '/usr/share/fonts/TTF/DejaVuSans.ttf',
        '/System/Library/Fonts/Supplemental/Arial Unicode.ttf',
        '/System/Library/Fonts/Supplemental/Arial.ttf',
    ];
    $bolds = [
        __DIR__ . '/assets/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
        '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
        '/System/Library/Fonts/Supplemental/Arial Unicode.ttf',
    ];
    foreach (($bold ? $bolds : $regular) as $font) {
        if (is_readable($font)) {
            return $font;
        }
    }
    if ($bold) {
        return findOgFont(false);
    }
    return '';
}

function ogHexRgb($hex) {
    $hex = ltrim((string)$hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (strlen($hex) < 6) {
        return [17, 24, 39];
    }
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}

function ogFillGradient($im, $hex1, $hex2) {
    $h = imagesy($im);
    $w = imagesx($im);
    $c1 = ogHexRgb($hex1);
    $c2 = ogHexRgb($hex2);
    for ($y = 0; $y < $h; $y++) {
        $t = $h > 1 ? $y / ($h - 1) : 0;
        $col = imagecolorallocate(
            $im,
            (int)round($c1[0] + ($c2[0] - $c1[0]) * $t),
            (int)round($c1[1] + ($c2[1] - $c1[1]) * $t),
            (int)round($c1[2] + ($c2[2] - $c1[2]) * $t)
        );
        imageline($im, 0, $y, $w, $y, $col);
    }
}

function ogRoundedRect($im, $x1, $y1, $x2, $y2, $r, $color) {
    $r = max(0, min($r, (int)(($x2 - $x1) / 2), (int)(($y2 - $y1) / 2)));
    imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
    imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
    imagefilledellipse($im, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
    imagefilledellipse($im, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
    imagefilledellipse($im, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
    imagefilledellipse($im, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color);
}

function ogWrapText($text, $font, $size, $maxWidth, $maxLines = 3) {
    $text = trim((string)$text);
    if ($text === '' || $font === '') {
        return $text === '' ? [] : [$text];
    }
    $words = preg_split('/\s+/u', $text) ?: [];
    $lines = [];
    $line = '';
    foreach ($words as $word) {
        $try = $line === '' ? $word : ($line . ' ' . $word);
        $box = @imagettfbbox($size, 0, $font, $try);
        $width = $box ? abs($box[2] - $box[0]) : (strlen($try) * $size * 0.6);
        if ($width > $maxWidth && $line !== '') {
            $lines[] = $line;
            $line = $word;
        } else {
            $line = $try;
        }
    }
    if ($line !== '') {
        $lines[] = $line;
    }
    return array_slice($lines, 0, max(1, (int)$maxLines));
}

function ogFetchGdImage($url) {
    $url = trim((string)$url);
    if ($url === '' || !isSafeRemoteImageUrl($url) || !function_exists('imagecreatefromstring')) {
        return null;
    }
    if (preg_match('/\.(svg)(?:$|\?)/i', $url)) {
        return null;
    }
    $bin = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER => ['Accept: image/avif,image/webp,image/apng,image/*,*/*;q=0.8'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_ENCODING => '',
        ]);
        $bin = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($bin === false || $code < 200 || $code >= 400) {
            return null;
        }
    } else {
        $bin = @file_get_contents($url);
        if ($bin === false) {
            return null;
        }
    }
    if (strlen($bin) < 24 || strlen($bin) > 5 * 1024 * 1024) {
        return null;
    }
    $src = @imagecreatefromstring($bin);
    return $src ?: null;
}

function ogPunchRoundCorners($im, $r) {
    $w = imagesx($im);
    $h = imagesy($im);
    $r = max(1, min((int)$r, intdiv($w, 2) - 1, intdiv($h, 2) - 1));
    imagealphablending($im, false);
    imagesavealpha($im, true);
    $clear = imagecolorallocatealpha($im, 0, 0, 0, 127);
    $rr = $r * $r;
    $corners = [
        [0, 0, $r, $r],
        [$w - $r, 0, $w - 1 - $r, $r],
        [0, $h - $r, $r, $h - 1 - $r],
        [$w - $r, $h - $r, $w - 1 - $r, $h - 1 - $r],
    ];
    foreach ($corners as $c) {
        [$x0, $y0, $cx, $cy] = $c;
        for ($x = $x0; $x < $x0 + $r; $x++) {
            for ($y = $y0; $y < $y0 + $r; $y++) {
                $dx = $x - $cx;
                $dy = $y - $cy;
                if ($dx * $dx + $dy * $dy > $rr) {
                    imagesetpixel($im, $x, $y, $clear);
                }
            }
        }
    }
    imagealphablending($im, true);
}

function ogNewLayer($w, $h) {
    $layer = imagecreatetruecolor($w, $h);
    imagealphablending($layer, false);
    imagesavealpha($layer, true);
    $clear = imagecolorallocatealpha($layer, 0, 0, 0, 127);
    imagefilledrectangle($layer, 0, 0, $w, $h, $clear);
    imagealphablending($layer, true);
    return $layer;
}

function ogBlitRounded($dst, $src, $x, $y, $dw, $dh, $radius, $mode = 'cover') {
    $dw = max(8, (int)$dw);
    $dh = max(8, (int)$dh);
    $layer = ogNewLayer($dw, $dh);
    ogBlitImage($layer, $src, 0, 0, $dw, $dh, $mode);
    ogPunchRoundCorners($layer, $radius);
    imagecopy($dst, $layer, (int)$x, (int)$y, 0, 0, $dw, $dh);
    imagedestroy($layer);
}

function ogBlitFitRounded($dst, $src, $x, $y, $dw, $dh, $radius, $mode = 'contain') {
    $dw = max(8, (int)$dw);
    $dh = max(8, (int)$dh);
    $sw = imagesx($src);
    $sh = imagesy($src);
    if ($sw < 8 || $sh < 8) {
        return;
    }
    if ($mode === 'cover') {
        ogBlitRounded($dst, $src, $x, $y, $dw, $dh, $radius, 'cover');
        return;
    }
    $scale = min($dw / $sw, $dh / $sh);
    $nw = max(8, (int)round($sw * $scale));
    $nh = max(8, (int)round($sh * $scale));
    $r = max(10, min((int)$radius, (int)($nw / 5), (int)($nh / 5)));
    ogBlitRounded($dst, $src, (int)$x, (int)$y, $nw, $nh, $r, 'cover');
}

function ogBlitLogoBadge($dst, $src, $x, $y, $dw, $dh) {
    $size = max(36, min((int)$dw, (int)$dh));
    $layer = ogNewLayer($size, $size);
    $white = imagecolorallocate($layer, 255, 255, 255);
    $radius = max(10, (int)round($size * 0.22));
    ogRoundedRect($layer, 0, 0, $size - 1, $size - 1, $radius, $white);
    $pad = max(6, (int)round($size * 0.12));
    ogBlitImage($layer, $src, $pad, $pad, $size - $pad * 2, $size - $pad * 2, 'contain');
    imagecopy($dst, $layer, (int)$x, (int)$y, 0, 0, $size, $size);
    imagedestroy($layer);
}

function ogTextColumnWidth($canvasW, $textX, array $layout, $photoUrl) {
    $right = $canvasW - 56;
    $photo = $layout['photo'] ?? null;
    if ($photoUrl !== '' && is_array($photo) && !empty($photo['on'])) {
        $photoLeft = $canvasW * ((float)$photo['x']) / 100;
        $right = min($right, $photoLeft - 40);
    }
    return max(220, $right - $textX);
}

function ogBlitImage($dst, $src, $x, $y, $dw, $dh, $mode = 'cover') {
    $dw = max(8, (int)$dw);
    $dh = max(8, (int)$dh);
    $sw = imagesx($src);
    $sh = imagesy($src);
    if ($sw < 8 || $sh < 8) {
        return;
    }
    if ($mode === 'contain') {
        $scale = min($dw / $sw, $dh / $sh);
        $nw = max(1, (int)round($sw * $scale));
        $nh = max(1, (int)round($sh * $scale));
        $dx = (int)$x + (int)(($dw - $nw) / 2);
        $dy = (int)$y + (int)(($dh - $nh) / 2);
        imagecopyresampled($dst, $src, $dx, $dy, 0, 0, $nw, $nh, $sw, $sh);
        return;
    }
    $scale = max($dw / $sw, $dh / $sh);
    $nw = (int)round($sw * $scale);
    $nh = (int)round($sh * $scale);
    $tmp = imagecreatetruecolor($dw, $dh);
    $bg = imagecolorallocate($tmp, 15, 23, 42);
    imagefilledrectangle($tmp, 0, 0, $dw, $dh, $bg);
    $ox = (int)(($dw - $nw) / 2);
    $oy = (int)(($dh - $nh) / 2);
    imagecopyresampled($tmp, $src, $ox, $oy, 0, 0, $nw, $nh, $sw, $sh);
    imagecopy($dst, $tmp, (int)$x, (int)$y, 0, 0, $dw, $dh);
    imagedestroy($tmp);
}

function serveOgAsset($short_code, $kind = 'image') {
    $kind = $kind === 'logo' ? 'logo' : 'image';
    try {
        $link = getOriginalUrl($short_code, false);
    } catch (Exception $e) {
        $link = null;
    }
    $url = $kind === 'logo'
        ? trim((string)($link['meta_logo'] ?? ''))
        : trim((string)($link['meta_image'] ?? ''));
    if ($url === '' || !isSafeRemoteImageUrl($url)) {
        http_response_code(404);
        exit;
    }
    $src = ogFetchGdImage($url);
    if (!$src) {
        header('Location: ' . $url);
        exit;
    }
    if (!headers_sent()) {
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=86400');
        header('X-Robots-Tag: noindex');
    }
    imagejpeg($src, null, 86);
    imagedestroy($src);
    exit;
}

function ogDrawTextBlock($im, $lines, $x, $y, $size, $color, $font, $lineHeight) {
    if ($font === '') {
        foreach ($lines as $i => $line) {
            imagestring($im, 5, (int)$x, (int)($y + $i * 18), substr($line, 0, 80), $color);
        }
        return;
    }
    foreach ($lines as $i => $line) {
        imagettftext($im, $size, 0, (int)$x, (int)($y + ($i * $lineHeight) + $size), $color, $font, $line);
    }
}

function renderStyledOgJpeg(array $opts) {
    if (!function_exists('imagecreatetruecolor')) {
        return '';
    }

    $styles = ogCardStyleCatalog();
    $styleId = (string)($opts['style'] ?? 'midnight');
    if (!isset($styles[$styleId])) {
        $styleId = 'midnight';
    }
    $style = $styles[$styleId];
    $layout = normalizeOgLayout($opts['layout'] ?? null, $styleId);
    $title = sanitizeMetaText($opts['title'] ?? '', 90);
    $description = sanitizeMetaText($opts['description'] ?? '', 180);
    $photoUrl = trim((string)($opts['photo'] ?? ''));
    $logoUrl = trim((string)($opts['logo'] ?? ''));
    $usePhotoBg = !empty($opts['use_photo']);
    $brand = defined('SITE_BRAND') ? SITE_BRAND : 'RELink';
    $domain = defined('PUBLIC_DOMAIN') ? PUBLIC_DOMAIN : 'go-re.ru';

    $w = 1200;
    $h = 630;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    ogFillGradient($im, $style['bg1'], $style['bg2']);

    if ($usePhotoBg && $photoUrl !== '') {
        $bgSrc = ogFetchGdImage($photoUrl);
        if ($bgSrc) {
            ogBlitImage($im, $bgSrc, 0, 0, $w, $h, 'cover');
            imagedestroy($bgSrc);
        }
    }

    $vignette = (float)($style['vignette'] ?? 0);
    if ($vignette > 0) {
        $alpha = (int)max(20, min(110, 30 + $vignette * 80));
        $shade = imagecolorallocatealpha($im, 2, 6, 23, $alpha);
        imagefilledrectangle($im, 0, 0, $w, $h, $shade);
        if ($styleId === 'cinema' || $styleId === 'neon') {
            $bottom = imagecolorallocatealpha($im, 0, 0, 0, 40);
            imagefilledrectangle($im, 0, (int)($h * 0.48), $w, $h, $bottom);
        }
    }

    if (!empty($style['frame'])) {
        $frame = imagecolorallocate($im, 250, 250, 250);
        imagerectangle($im, 28, 28, $w - 29, $h - 29, $frame);
        imagerectangle($im, 29, 29, $w - 30, $h - 30, $frame);
    }

    if (!empty($style['glass'])) {
        $panel = imagecolorallocatealpha($im, 15, 23, 42, 72);
        ogRoundedRect($im, 36, 36, $w - 36, $h - 36, 28, $panel);
        $accentRgb = ogHexRgb($style['accent']);
        $bar = imagecolorallocate($im, $accentRgb[0], $accentRgb[1], $accentRgb[2]);
        imagefilledrectangle($im, 36, 36, 48, $h - 36, $bar);
    }

    $photoBox = $layout['photo'] ?? null;
    if ($photoUrl !== '' && is_array($photoBox) && !empty($photoBox['on'])) {
        $src = ogFetchGdImage($photoUrl);
        if ($src) {
            $px = (int)round($w * $photoBox['x'] / 100);
            $py = (int)round($h * $photoBox['y'] / 100);
            $pw = (int)round($w * $photoBox['w'] / 100);
            $ph = (int)round($h * $photoBox['h'] / 100);
            ogBlitFitRounded($im, $src, $px, $py, $pw, $ph, 36, $photoBox['fit'] ?? 'contain');
            imagedestroy($src);
        }
    }

    $logoBox = $layout['logo'] ?? null;
    if ($logoUrl !== '' && is_array($logoBox) && !empty($logoBox['on'])) {
        $src = ogFetchGdImage($logoUrl);
        if ($src) {
            $lx = (int)round($w * $logoBox['x'] / 100);
            $ly = (int)round($h * $logoBox['y'] / 100);
            $lw = (int)round($w * $logoBox['w'] / 100);
            $lh = (int)round($h * $logoBox['h'] / 100);
            ogBlitLogoBadge($im, $src, $lx, $ly, $lw, $lh);
            imagedestroy($src);
        }
    }

    $font = findOgFont(false);
    $fontBold = findOgFont(true);
    $titleCol = imagecolorallocate($im, ...ogHexRgb($style['title']));
    $mutedCol = imagecolorallocate($im, ...ogHexRgb($style['muted']));
    $brandCol = imagecolorallocate($im, ...ogHexRgb($style['brand']));
    $domainCol = imagecolorallocate($im, ...ogHexRgb($style['domain']));

    $brandPos = $layout['brand'];
    $titlePos = $layout['title'];
    $descPos = $layout['desc'];
    $domainPos = $layout['domain'];

    $bx = $w * $brandPos['x'] / 100;
    $by = $h * $brandPos['y'] / 100;
    $brandFs = (float)($brandPos['fs'] ?? 22);
    ogDrawTextBlock($im, [$brand], $bx, $by, $brandFs, $brandCol, $fontBold ?: $font, $brandFs + 6);

    $tx = $w * $titlePos['x'] / 100;
    $ty = $h * $titlePos['y'] / 100;
    $titleFs = (float)($titlePos['fs'] ?? 42);
    $maxTitle = max(160, $w * ((float)($titlePos['w'] ?? 42)) / 100);
    $titleLines = ogWrapText($title !== '' ? $title : $brand, $fontBold ?: $font, $titleFs, $maxTitle);
    ogDrawTextBlock($im, $titleLines, $tx, $ty, $titleFs, $titleCol, $fontBold ?: $font, $titleFs + 12);

    if ($description !== '') {
        $dx = $w * $descPos['x'] / 100;
        $dy = $h * $descPos['y'] / 100;
        $descFs = (float)($descPos['fs'] ?? 20);
        $maxDesc = max(160, $w * ((float)($descPos['w'] ?? 42)) / 100);
        $descLines = ogWrapText($description, $font, $descFs, $maxDesc, 5);
        ogDrawTextBlock($im, $descLines, $dx, $dy, $descFs, $mutedCol, $font, $descFs + 10);
    }

    $ox = $w * $domainPos['x'] / 100;
    $oy = $h * $domainPos['y'] / 100;
    $domainFs = (float)($domainPos['fs'] ?? 20);
    ogDrawTextBlock($im, [$domain], $ox, $oy, $domainFs, $domainCol, $fontBold ?: $font, $domainFs + 6);

    ob_start();
    imagejpeg($im, null, 88);
    $jpeg = ob_get_clean();
    imagedestroy($im);
    return is_string($jpeg) ? $jpeg : '';
}

function renderBrandedOgJpeg($title = '') {
    return renderStyledOgJpeg([
        'title' => $title,
        'description' => 'Сервис коротких ссылок',
        'style' => 'midnight',
        'layout' => null,
        'photo' => '',
        'logo' => '',
        'use_photo' => false,
    ]);
}

function writeDefaultOgImage($path) {
    $jpeg = renderBrandedOgJpeg();
    if ($jpeg === '') {
        return false;
    }
    return @file_put_contents($path, $jpeg, LOCK_EX) !== false;
}

function handleOgMetaAjax() {
    $action = (string)($_POST['action'] ?? $_GET['action'] ?? '');
    if (!in_array($action, ['get_og_meta', 'save_og_meta', 'refetch_og_meta', 'save_og_preset', 'delete_og_preset'], true)) {
        return false;
    }

    header('Content-Type: application/json; charset=utf-8');

    $code = trim((string)($_POST['code'] ?? $_GET['code'] ?? ''), '/');
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    if ($code === '' && $id > 0) {
        $row = dbQueryOne("SELECT short_code FROM links WHERE id = ?", [$id]);
        $code = $row['short_code'] ?? '';
    }
    if ($code !== '' && function_exists('normalizeAlias')) {
        $code = normalizeAlias($code);
    }

    if ($code === '' || !canEditLinkMeta($code)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Нет доступа к этой ссылке'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $row = dbQueryOne(
        "SELECT id, short_code, original_url, meta_title, meta_description, meta_image, meta_logo, meta_site_name,
                meta_fetched_at, meta_og_style, meta_og_layout, meta_og_locked, meta_og_use_photo
         FROM links WHERE short_code = ?",
        [$code]
    );
    if (!$row) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Ссылка не найдена'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'refetch_og_meta') {
        $fetched = fetchOriginalPageMeta($row['original_url']);
        $hasMeta = trim((string)($fetched['title'] ?? '')) !== ''
            || trim((string)($fetched['description'] ?? '')) !== ''
            || trim((string)($fetched['image'] ?? '')) !== ''
            || trim((string)($fetched['logo'] ?? '')) !== '';
        if (!$hasMeta) {
            echo json_encode(['success' => false, 'error' => 'Не удалось прочитать мета со страницы'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        dbExecute(
            "UPDATE links SET
                meta_title = ?,
                meta_description = ?,
                meta_image = ?,
                meta_logo = ?,
                meta_site_name = ?,
                meta_fetched_at = ?
             WHERE short_code = ?",
            [
                $fetched['title'] ?? '',
                $fetched['description'] ?? '',
                $fetched['image'] ?? '',
                $fetched['logo'] ?? '',
                $fetched['site_name'] ?? '',
                date('Y-m-d H:i:s'),
                $code,
            ]
        );
        $row = dbQueryOne(
            "SELECT id, short_code, original_url, meta_title, meta_description, meta_image, meta_logo, meta_site_name,
                    meta_fetched_at, meta_og_style, meta_og_layout, meta_og_locked, meta_og_use_photo
             FROM links WHERE short_code = ?",
            [$code]
        );
    }

    if ($action === 'save_og_meta') {
        $title = sanitizeMetaText($_POST['title'] ?? '', 110);
        $description = sanitizeMetaText($_POST['description'] ?? '', 240);
        $style = trim((string)($_POST['style'] ?? 'midnight'));
        $styles = ogCardStyleCatalog();
        if (!isset($styles[$style])) {
            $style = 'midnight';
        }
        $layoutRaw = $_POST['layout'] ?? '';
        if (is_string($layoutRaw)) {
            $layout = json_decode($layoutRaw, true);
        } else {
            $layout = $layoutRaw;
        }
        $layout = normalizeOgLayout($layout, $style);
        $usePhoto = !empty($_POST['use_photo']) && $_POST['use_photo'] !== '0' ? 1 : 0;

        dbExecute(
            "UPDATE links SET
                meta_title = ?,
                meta_description = ?,
                meta_og_style = ?,
                meta_og_layout = ?,
                meta_og_use_photo = ?,
                meta_og_locked = 1
             WHERE short_code = ?",
            [
                $title,
                $description,
                $style,
                json_encode($layout, JSON_UNESCAPED_UNICODE),
                $usePhoto,
                $code,
            ]
        );
        $row['meta_title'] = $title;
        $row['meta_description'] = $description;
        $row['meta_og_style'] = $style;
        $row['meta_og_layout'] = json_encode($layout, JSON_UNESCAPED_UNICODE);
        $row['meta_og_use_photo'] = $usePhoto;
        $row['meta_og_locked'] = 1;
    }

    if ($action === 'save_og_preset') {
        try {
            $style = trim((string)($_POST['style'] ?? 'midnight'));
            $layoutRaw = $_POST['layout'] ?? '';
            $layout = is_string($layoutRaw) ? json_decode($layoutRaw, true) : $layoutRaw;
            saveOgUserPreset(
                (string)($_POST['name'] ?? ''),
                $style,
                $layout,
                !empty($_POST['use_photo']) && $_POST['use_photo'] !== '0'
            );
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    if ($action === 'delete_og_preset') {
        deleteOgUserPreset((int)($_POST['preset_id'] ?? 0));
    }

    $hasCustomStyle = trim((string)($row['meta_og_style'] ?? '')) !== '';
    $styleId = $hasCustomStyle ? trim((string)$row['meta_og_style']) : 'midnight';
    $layout = json_decode((string)($row['meta_og_layout'] ?? ''), true);
    $layout = normalizeOgLayout($layout, $styleId);
    $rev = ogImageRevision($row);
    $usePhoto = $hasCustomStyle
        ? ((int)($row['meta_og_use_photo'] ?? 0)) === 1
        : false;

    echo json_encode([
        'success' => true,
        'link' => [
            'id' => (int)$row['id'],
            'code' => $row['short_code'],
            'url' => getPublicShortUrl($row['short_code']),
            'original_url' => $row['original_url'],
            'title' => (string)($row['meta_title'] ?? ''),
            'description' => (string)($row['meta_description'] ?? ''),
            'image' => (string)($row['meta_image'] ?? ''),
            'logo' => (string)($row['meta_logo'] ?? ''),
            'style' => $styleId,
            'layout' => $layout,
            'use_photo' => $usePhoto,
            'og_image' => getPublicOgImageUrl($row['short_code'], $rev),
        ],
        'styles' => array_values(ogCardStyleCatalog()),
        'presets' => ogLayoutPresets(),
        'user_presets' => listOgUserPresets(),
        'brand' => defined('SITE_BRAND') ? SITE_BRAND : 'RELink',
        'domain' => defined('PUBLIC_DOMAIN') ? PUBLIC_DOMAIN : 'go-re.ru',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Универсальный SELECT (PDO / SQLite3)
 */
function dbQueryAll($sql, array $params = []) {
    $db = getDbConnection();
    if ($db instanceof PDO) {
        $stmt = $db->prepare($sql);
        $stmt->execute(array_values($params));
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $stmt = $db->prepare($sql);
    $i = 1;
    foreach ($params as $val) {
        if (is_int($val)) {
            $type = SQLITE3_INTEGER;
        } elseif (is_float($val)) {
            $type = SQLITE3_FLOAT;
        } elseif ($val === null) {
            $type = SQLITE3_NULL;
        } else {
            $type = SQLITE3_TEXT;
        }
        $stmt->bindValue($i++, $val, $type);
    }
    $result = $stmt->execute();
    $rows = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $rows[] = $row;
    }
    return $rows;
}

function dbQueryOne($sql, array $params = []) {
    $rows = dbQueryAll($sql, $params);
    return $rows[0] ?? null;
}

function dbExecute($sql, array $params = []) {
    $db = getDbConnection();
    if ($db instanceof PDO) {
        $stmt = $db->prepare($sql);
        $stmt->execute(array_values($params));
        return $db->lastInsertId();
    }

    $stmt = $db->prepare($sql);
    $i = 1;
    foreach ($params as $val) {
        if (is_int($val)) {
            $type = SQLITE3_INTEGER;
        } elseif (is_float($val)) {
            $type = SQLITE3_FLOAT;
        } elseif ($val === null) {
            $type = SQLITE3_NULL;
        } else {
            $type = SQLITE3_TEXT;
        }
        $stmt->bindValue($i++, $val, $type);
    }
    $stmt->execute();
    return $db->lastInsertRowID();
}

/**
 * Реальный IP клиента
 */
function getClientIp() {
    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
        'REMOTE_ADDR',
    ];

    foreach ($headers as $header) {
        if (empty($_SERVER[$header])) {
            continue;
        }
        $value = trim(explode(',', $_SERVER[$header])[0]);
        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return $value;
        }
    }

    return $_SERVER['REMOTE_ADDR'] ?? '';
}

function isPrivateIp($ip) {
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return true;
    }
    return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

function maskIp($ip) {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $parts = explode(':', $ip);
        return implode(':', array_slice($parts, 0, 3)) . '::xxxx';
    }
    $parts = explode('.', $ip);
    if (count($parts) === 4) {
        return $parts[0] . '.' . $parts[1] . '.' . $parts[2] . '.*';
    }
    return $ip;
}

/**
 * Разбор User-Agent
 */
function parseUserAgent($ua) {
    $ua = (string)$ua;
    $browser = 'Другой';
    $os = 'Другая';
    $device = 'desktop';

    if (preg_match('/iPad|Tablet|PlayBook/i', $ua)) {
        $device = 'tablet';
    } elseif (preg_match('/Mobile|iPhone|Android.+Mobile|Windows Phone|IEMobile/i', $ua)) {
        $device = 'mobile';
    }

    if (preg_match('/Telegram/i', $ua) && !preg_match('/TelegramBot/i', $ua)) {
        $browser = 'Telegram';
    } elseif (preg_match('/YaBrowser/i', $ua)) {
        $browser = 'Yandex';
    } elseif (preg_match('/Edg\//i', $ua)) {
        $browser = 'Edge';
    } elseif (preg_match('/OPR\/|Opera/i', $ua)) {
        $browser = 'Opera';
    } elseif (preg_match('/SamsungBrowser/i', $ua)) {
        $browser = 'Samsung';
    } elseif (preg_match('/(?:^|[ ;])WhatsApp\//i', $ua)) {
        $browser = 'WhatsApp';
    } elseif (preg_match('/Instagram|IGWebView/i', $ua)) {
        $browser = 'Instagram';
    } elseif (preg_match('/FBAN|FBAV|FB_IAB/i', $ua)) {
        $browser = 'Facebook';
    } elseif (preg_match('/VKAndroidApp|vk_app|VKClient/i', $ua)) {
        $browser = 'VK';
    } elseif (preg_match('/Firefox|FxiOS/i', $ua)) {
        $browser = 'Firefox';
    } elseif (preg_match('/Chrome|CriOS/i', $ua)) {
        $browser = 'Chrome';
    } elseif (preg_match('/Safari/i', $ua)) {
        $browser = 'Safari';
    }

    if (preg_match('/Windows/i', $ua)) {
        $os = 'Windows';
    } elseif (preg_match('/Android/i', $ua)) {
        $os = 'Android';
    } elseif (preg_match('/iPhone|iPad|iPod|iOS/i', $ua)) {
        $os = 'iOS';
    } elseif (preg_match('/Mac OS X|Macintosh/i', $ua)) {
        $os = 'macOS';
    } elseif (preg_match('/Linux/i', $ua)) {
        $os = 'Linux';
    }

    return [
        'browser' => $browser,
        'os' => $os,
        'device' => $device,
    ];
}

/**
 * Источник перехода
 */
function classifyReferer($referer) {
    $referer = trim((string)$referer);
    if ($referer === '') {
        return ['url' => '', 'host' => '', 'source' => 'Прямой переход'];
    }

    $host = strtolower((string)parse_url($referer, PHP_URL_HOST));
    $host = preg_replace('/^www\./', '', $host);

    $ownHosts = [];
    if (defined('PUBLIC_DOMAIN')) {
        $ownHosts[] = strtolower(PUBLIC_DOMAIN);
    }
    $siteHost = parse_url(defined('SITE_URL') ? SITE_URL : '', PHP_URL_HOST);
    if ($siteHost) {
        $ownHosts[] = strtolower($siteHost);
    }
    $requestHost = strtolower($_SERVER['HTTP_HOST'] ?? '');
    if ($requestHost !== '') {
        $ownHosts[] = $requestHost;
    }

    if ($host !== '' && in_array($host, $ownHosts, true)) {
        return ['url' => $referer, 'host' => $host, 'source' => 'Внутренний'];
    }

    $named = sourceFromHost($host);
    if ($named) {
        return ['url' => $referer, 'host' => $host, 'source' => $named];
    }

    return ['url' => $referer, 'host' => $host, 'source' => $host !== '' ? $host : 'Другой'];
}

function sourceFromHost($host) {
    $host = strtolower(preg_replace('/^www\./', '', (string)$host));
    if ($host === '') {
        return '';
    }

    $suffixes = [
        't.me' => 'Telegram',
        'telegram.me' => 'Telegram',
        'telegram.org' => 'Telegram',
        'telegram.dog' => 'Telegram',
        'tg.dev' => 'Telegram',
        'vk.com' => 'VK',
        'vk.ru' => 'VK',
        'vk.me' => 'VK',
        'ok.ru' => 'Одноклассники',
        'facebook.com' => 'Facebook',
        'fb.com' => 'Facebook',
        'fb.me' => 'Facebook',
        'instagram.com' => 'Instagram',
        'whatsapp.com' => 'WhatsApp',
        'wa.me' => 'WhatsApp',
        'twitter.com' => 'Twitter / X',
        'x.com' => 'Twitter / X',
        't.co' => 'Twitter / X',
        'linkedin.com' => 'LinkedIn',
        'lnkd.in' => 'LinkedIn',
        'youtube.com' => 'YouTube',
        'youtu.be' => 'YouTube',
        'reddit.com' => 'Reddit',
        'discord.com' => 'Discord',
        'discord.gg' => 'Discord',
        'tiktok.com' => 'TikTok',
        'pinterest.com' => 'Pinterest',
        'bing.com' => 'Bing',
        'duckduckgo.com' => 'DuckDuckGo',
    ];

    if (isset($suffixes[$host])) {
        return $suffixes[$host];
    }
    foreach ($suffixes as $suffix => $name) {
        if (substr($host, -strlen('.' . $suffix)) === '.' . $suffix) {
            return $name;
        }
    }

    if (preg_match('/(^|\.)google\./', $host)) {
        return 'Google';
    }
    if (preg_match('/(^|\.)yandex\./', $host)) {
        return 'Yandex';
    }

    return '';
}

function detectClientSource($ua = '', $requestedWith = '') {
    $ua = (string)$ua;
    $requestedWith = strtolower((string)$requestedWith);

    $appMap = [
        'org.telegram.messenger' => 'Telegram',
        'org.telegram.messenger.web' => 'Telegram',
        'org.thunderdog.challegram' => 'Telegram',
        'tw.nekomimi.nekogram' => 'Telegram',
        'org.telegram.plus' => 'Telegram',
        'com.vkontakte.android' => 'VK',
        'com.vk.vkclient' => 'VK',
        'com.instagram.android' => 'Instagram',
        'com.facebook.katana' => 'Facebook',
        'com.facebook.orca' => 'Facebook',
        'com.whatsapp' => 'WhatsApp',
        'com.twitter.android' => 'Twitter / X',
        'com.zhiliaoapp.musically' => 'TikTok',
        'com.ss.android.ugc.aweme' => 'TikTok',
        'com.discord' => 'Discord',
    ];
    foreach ($appMap as $pkg => $name) {
        if ($requestedWith === $pkg || strpos($requestedWith, $pkg) === 0) {
            return $name;
        }
    }

    if ($ua !== '' && !preg_match('/TelegramBot/i', $ua) && preg_match('/Telegram/i', $ua)) {
        return 'Telegram';
    }
    if (preg_match('/VKAndroidApp|VKClient|com\.vkontakte/i', $ua)) {
        return 'VK';
    }
    if (preg_match('/Instagram|IGWebView/i', $ua)) {
        return 'Instagram';
    }
    if (preg_match('/FBAN|FBAV|FB_IAB|FBAN\//i', $ua)) {
        return 'Facebook';
    }
    if (preg_match('/WhatsApp/i', $ua) && preg_match('/Mozilla/i', $ua)) {
        return 'WhatsApp';
    }
    if (preg_match('/TikTok|musical_ly/i', $ua)) {
        return 'TikTok';
    }

    return '';
}

function detectUtmSource() {
    $raw = strtolower(trim((string)($_GET['utm_source'] ?? $_GET['from'] ?? $_GET['ref'] ?? '')));
    if ($raw === '') {
        return '';
    }
    $map = [
        'tg' => 'Telegram',
        'telegram' => 'Telegram',
        't.me' => 'Telegram',
        'vk' => 'VK',
        'vkontakte' => 'VK',
        'instagram' => 'Instagram',
        'ig' => 'Instagram',
        'facebook' => 'Facebook',
        'fb' => 'Facebook',
        'whatsapp' => 'WhatsApp',
        'wa' => 'WhatsApp',
        'youtube' => 'YouTube',
        'google' => 'Google',
        'yandex' => 'Yandex',
    ];
    return $map[$raw] ?? '';
}

function detectTrafficSource($referer = null, $ua = null) {
    $referer = $referer === null ? ($_SERVER['HTTP_REFERER'] ?? '') : $referer;
    $ua = $ua === null ? ($_SERVER['HTTP_USER_AGENT'] ?? '') : $ua;
    $requestedWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';

    $ref = classifyReferer($referer);
    $known = ['Прямой переход', 'Другой', 'Внутренний', ''];
    if (!in_array($ref['source'], $known, true)) {
        return $ref;
    }

    $fromClient = detectClientSource($ua, $requestedWith);
    if ($fromClient) {
        if ($ref['url'] === '') {
            $ref['url'] = 'in-app://' . strtolower(preg_replace('/[^a-z0-9]+/i', '', $fromClient));
            $ref['host'] = strtolower($fromClient);
        }
        $ref['source'] = $fromClient;
        return $ref;
    }

    $fromUtm = detectUtmSource();
    if ($fromUtm) {
        if ($ref['url'] === '') {
            $ref['url'] = 'utm://' . strtolower($fromUtm);
            $ref['host'] = strtolower($fromUtm);
        }
        $ref['source'] = $fromUtm;
    }

    return $ref;
}

function countryNameRu($code, $fallback = '') {
    $map = [
        'RU' => 'Россия', 'UA' => 'Украина', 'BY' => 'Беларусь', 'KZ' => 'Казахстан',
        'UZ' => 'Узбекистан', 'AM' => 'Армения', 'GE' => 'Грузия', 'AZ' => 'Азербайджан',
        'KG' => 'Киргизия', 'TJ' => 'Таджикистан', 'TM' => 'Туркменистан', 'MD' => 'Молдова',
        'US' => 'США', 'GB' => 'Великобритания', 'DE' => 'Германия', 'FR' => 'Франция',
        'IT' => 'Италия', 'ES' => 'Испания', 'PL' => 'Польша', 'NL' => 'Нидерланды',
        'TR' => 'Турция', 'CN' => 'Китай', 'JP' => 'Япония', 'KR' => 'Южная Корея',
        'IN' => 'Индия', 'BR' => 'Бразилия', 'CA' => 'Канада', 'AU' => 'Австралия',
        'FI' => 'Финляндия', 'SE' => 'Швеция', 'NO' => 'Норвегия', 'DK' => 'Дания',
        'IL' => 'Израиль', 'AE' => 'ОАЭ', 'SA' => 'Саудовская Аравия', 'EG' => 'Египет',
        'CZ' => 'Чехия', 'AT' => 'Австрия', 'CH' => 'Швейцария', 'BE' => 'Бельгия',
        'PT' => 'Португалия', 'RO' => 'Румыния', 'HU' => 'Венгрия', 'BG' => 'Болгария',
        'RS' => 'Сербия', 'LT' => 'Литва', 'LV' => 'Латвия', 'EE' => 'Эстония',
        'MX' => 'Мексика', 'AR' => 'Аргентина', 'ID' => 'Индонезия', 'TH' => 'Таиланд',
        'VN' => 'Вьетнам', 'PH' => 'Филиппины', 'SG' => 'Сингапур', 'HK' => 'Гонконг',
        'TW' => 'Тайвань', 'NZ' => 'Новая Зеландия', 'IE' => 'Ирландия', 'GR' => 'Греция',
    ];
    $code = strtoupper((string)$code);
    if (isset($map[$code])) {
        return $map[$code];
    }
    return $fallback !== '' ? $fallback : ($code !== '' ? $code : 'Неизвестно');
}

function countryFlagEmoji($code) {
    $code = strtoupper(preg_replace('/[^A-Z]/', '', (string)$code));
    if (strlen($code) !== 2) {
        return '🌍';
    }
    return mb_convert_encoding(
        '&#' . (127397 + ord($code[0])) . ';&#' . (127397 + ord($code[1])) . ';',
        'UTF-8',
        'HTML-ENTITIES'
    );
}

function deviceLabel($device) {
    $map = ['desktop' => 'Компьютер', 'mobile' => 'Телефон', 'tablet' => 'Планшет'];
    return $map[$device] ?? 'Другое';
}

/**
 * Кэш / запрос GeoIP
 */
function getCachedGeoIp($ip) {
    if ($ip === '' || isPrivateIp($ip)) {
        return [
            'country' => 'Локальная сеть',
            'country_code' => '',
            'region' => '',
            'city' => '',
            'lat' => null,
            'lon' => null,
            'isp' => 'local',
        ];
    }

    try {
        $row = dbQueryOne("SELECT * FROM geoip_cache WHERE ip = ?", [$ip]);
        if ($row && !empty($row['updated_at']) && strtotime($row['updated_at']) > time() - 14 * 86400) {
            return $row;
        }
    } catch (Exception $e) {
        return null;
    }

    return null;
}

function saveGeoIpCache($ip, array $geo) {
    try {
        dbExecute(
            "INSERT OR REPLACE INTO geoip_cache (ip, country, country_code, region, city, lat, lon, isp, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, datetime('now'))",
            [
                $ip,
                $geo['country'] ?? '',
                $geo['country_code'] ?? '',
                $geo['region'] ?? '',
                $geo['city'] ?? '',
                $geo['lat'] ?? null,
                $geo['lon'] ?? null,
                $geo['isp'] ?? '',
            ]
        );
    } catch (Exception $e) {
        error_log('RELink saveGeoIpCache error: ' . $e->getMessage());
    }
}

function fetchJsonUrl($url, $timeout = 2) {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => 'RELink-Geo/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 300) {
            return null;
        }
        $json = json_decode($body, true);
        return is_array($json) ? $json : null;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeout,
            'header' => "User-Agent: RELink-Geo/1.0\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        return null;
    }
    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}

function lookupGeoIp($ip) {
    $cached = getCachedGeoIp($ip);
    if ($cached !== null) {
        return $cached;
    }

    if ($ip === '' || isPrivateIp($ip)) {
        return getCachedGeoIp($ip);
    }

    $geo = null;
    $ipwho = fetchJsonUrl('https://ipwho.is/' . rawurlencode($ip) . '?fields=success,country,country_code,region,city,latitude,longitude,connection', 2);
    if (is_array($ipwho) && !empty($ipwho['success'])) {
        $geo = [
            'country' => $ipwho['country'] ?? '',
            'country_code' => $ipwho['country_code'] ?? '',
            'region' => $ipwho['region'] ?? '',
            'city' => $ipwho['city'] ?? '',
            'lat' => $ipwho['latitude'] ?? null,
            'lon' => $ipwho['longitude'] ?? null,
            'isp' => $ipwho['connection']['isp'] ?? ($ipwho['connection']['org'] ?? ''),
        ];
    }

    if ($geo === null) {
        $ipapi = fetchJsonUrl('http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,country,countryCode,regionName,city,lat,lon,isp', 2);
        if (is_array($ipapi) && ($ipapi['status'] ?? '') === 'success') {
            $geo = [
                'country' => $ipapi['country'] ?? '',
                'country_code' => $ipapi['countryCode'] ?? '',
                'region' => $ipapi['regionName'] ?? '',
                'city' => $ipapi['city'] ?? '',
                'lat' => $ipapi['lat'] ?? null,
                'lon' => $ipapi['lon'] ?? null,
                'isp' => $ipapi['isp'] ?? '',
            ];
        }
    }

    if ($geo === null && !empty($_SERVER['HTTP_CF_IPCOUNTRY']) && $_SERVER['HTTP_CF_IPCOUNTRY'] !== 'XX') {
        $code = strtoupper($_SERVER['HTTP_CF_IPCOUNTRY']);
        $geo = [
            'country' => countryNameRu($code, $code),
            'country_code' => $code,
            'region' => '',
            'city' => '',
            'lat' => null,
            'lon' => null,
            'isp' => '',
        ];
    }

    if ($geo !== null) {
        $geo['country'] = countryNameRu($geo['country_code'] ?? '', $geo['country'] ?? '');
        saveGeoIpCache($ip, $geo);
        return $geo;
    }

    return [
        'country' => '',
        'country_code' => '',
        'region' => '',
        'city' => '',
        'lat' => null,
        'lon' => null,
        'isp' => '',
    ];
}

function enrichClickGeo($clickId, $ip) {
    try {
        $geo = lookupGeoIp($ip);
        dbExecute(
            "UPDATE clicks SET country = ?, country_code = ?, region = ?, city = ?, lat = ?, lon = ?, isp = ? WHERE id = ?",
            [
                $geo['country'] ?? '',
                $geo['country_code'] ?? '',
                $geo['region'] ?? '',
                $geo['city'] ?? '',
                $geo['lat'] ?? null,
                $geo['lon'] ?? null,
                $geo['isp'] ?? '',
                (int)$clickId,
            ]
        );
    } catch (Exception $e) {
        error_log('RELink enrichClickGeo error: ' . $e->getMessage());
    }
}

/**
 * Запись детального перехода
 */
function recordLinkClick($linkId, $shortCode) {
    if ((int)$linkId <= 0 || $shortCode === '') {
        return;
    }

    try {
        $ip = getClientIp();
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $lang = substr((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 32);
        $parsed = parseUserAgent($ua);
        $ref = detectTrafficSource($referer, $ua);
        $geo = getCachedGeoIp($ip);

        if ($geo === null && !empty($_SERVER['HTTP_CF_IPCOUNTRY']) && $_SERVER['HTTP_CF_IPCOUNTRY'] !== 'XX') {
            $code = strtoupper($_SERVER['HTTP_CF_IPCOUNTRY']);
            $geo = [
                'country' => countryNameRu($code, $code),
                'country_code' => $code,
                'region' => '',
                'city' => '',
                'lat' => null,
                'lon' => null,
                'isp' => '',
            ];
        }

        $clickId = dbExecute(
            "INSERT INTO clicks (
                link_id, short_code, ip, country, country_code, region, city, lat, lon, isp,
                referer, referer_host, referer_source, user_agent, browser, os, device, language, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, datetime('now'))",
            [
                (int)$linkId,
                $shortCode,
                $ip,
                $geo['country'] ?? '',
                $geo['country_code'] ?? '',
                $geo['region'] ?? '',
                $geo['city'] ?? '',
                $geo['lat'] ?? null,
                $geo['lon'] ?? null,
                $geo['isp'] ?? '',
                $ref['url'],
                $ref['host'],
                $ref['source'],
                $ua,
                $parsed['browser'],
                $parsed['os'],
                $parsed['device'],
                $lang,
            ]
        );

        $needsLookup = $geo === null || (empty($geo['city']) && !isPrivateIp($ip) && $ip !== '');
        if ($needsLookup && $clickId) {
            register_shutdown_function(function () use ($clickId, $ip) {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                }
                @ignore_user_abort(true);
                @set_time_limit(8);
                enrichClickGeo($clickId, $ip);
            });
        }
    } catch (Exception $e) {
        error_log('RELink recordLinkClick error: ' . $e->getMessage());
    }
}

function backfillClickSources() {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        dbExecute(
            "UPDATE clicks
             SET referer_source = 'Telegram',
                 referer = CASE WHEN referer IS NULL OR referer = '' THEN 'in-app://telegram' ELSE referer END,
                 referer_host = CASE WHEN referer_host IS NULL OR referer_host = '' THEN 'telegram' ELSE referer_host END
             WHERE (referer_source IS NULL OR referer_source = '' OR referer_source = 'Прямой переход')
               AND user_agent LIKE '%Telegram%'
               AND user_agent NOT LIKE '%TelegramBot%'"
        );
        dbExecute(
            "UPDATE clicks
             SET referer_source = 'VK'
             WHERE (referer_source IS NULL OR referer_source = '' OR referer_source = 'Прямой переход')
               AND (user_agent LIKE '%VKAndroidApp%' OR user_agent LIKE '%VKClient%')"
        );
        dbExecute(
            "UPDATE clicks
             SET referer_source = 'WhatsApp'
             WHERE (referer_source IS NULL OR referer_source = '' OR referer_source = 'Прямой переход')
               AND user_agent LIKE '%WhatsApp%'
               AND user_agent LIKE '%Mozilla%'"
        );
        dbExecute(
            "UPDATE clicks
             SET referer_source = 'Instagram'
             WHERE (referer_source IS NULL OR referer_source = '' OR referer_source = 'Прямой переход')
               AND (user_agent LIKE '%Instagram%' OR user_agent LIKE '%IGWebView%')"
        );
    } catch (Exception $e) {
        error_log('RELink backfillClickSources error: ' . $e->getMessage());
    }
}

function analyticsPeriodClause($days, $linkId = null, $alias = '') {
    $prefix = $alias !== '' ? $alias . '.' : '';
    $where = ['1=1'];
    $params = [];
    if ($linkId) {
        $where[] = $prefix . 'link_id = ?';
        $params[] = (int)$linkId;
    }
    if ($days > 0) {
        $where[] = $prefix . "created_at >= datetime('now', ?)";
        $params[] = '-' . (int)$days . ' days';
    }
    return [
        'sql' => implode(' AND ', $where),
        'params' => $params,
    ];
}

function fillTimeBuckets(array $rows, $days) {
    $map = [];
    foreach ($rows as $row) {
        $map[$row['bucket']] = (int)$row['cnt'];
    }

    $labels = [];
    $values = [];
    if ($days === 1) {
        for ($i = 23; $i >= 0; $i--) {
            $key = date('Y-m-d H:00', strtotime("-{$i} hours"));
            $labels[] = date('H:00', strtotime($key));
            $values[] = $map[$key] ?? 0;
        }
        return [$labels, $values];
    }

    $span = $days > 0 ? $days : 30;
    for ($i = $span - 1; $i >= 0; $i--) {
        $key = date('Y-m-d', strtotime("-{$i} days"));
        $labels[] = date('d.m', strtotime($key));
        $values[] = $map[$key] ?? 0;
    }
    return [$labels, $values];
}

/**
 * Сводка аналитики переходов
 */
function getClickAnalytics($linkId = null, $days = 30) {
    $empty = [
        'total' => 0,
        'unique' => 0,
        'today' => 0,
        'week' => 0,
        'countries' => [],
        'cities' => [],
        'referrers' => [],
        'referer_urls' => [],
        'browsers' => [],
        'os' => [],
        'devices' => [],
        'recent' => [],
        'timeseries' => ['labels' => [], 'values' => []],
        'top_links' => [],
        'geo_points' => [],
        'regions' => [],
    ];

    try {
        backfillClickSources();

        $filter = analyticsPeriodClause($days, $linkId);
        $where = $filter['sql'];
        $params = $filter['params'];

        $totalRow = dbQueryOne("SELECT COUNT(*) as cnt FROM clicks WHERE {$where}", $params);
        $uniqueRow = dbQueryOne("SELECT COUNT(DISTINCT ip) as cnt FROM clicks WHERE {$where} AND ip IS NOT NULL AND ip != ''", $params);

        $todayWhere = $linkId ? 'link_id = ? AND date(created_at) = date(\'now\')' : "date(created_at) = date('now')";
        $todayParams = $linkId ? [(int)$linkId] : [];
        $todayRow = dbQueryOne("SELECT COUNT(*) as cnt FROM clicks WHERE {$todayWhere}", $todayParams);

        $weekWhere = $linkId ? "link_id = ? AND created_at >= datetime('now', '-7 days')" : "created_at >= datetime('now', '-7 days')";
        $weekParams = $linkId ? [(int)$linkId] : [];
        $weekRow = dbQueryOne("SELECT COUNT(*) as cnt FROM clicks WHERE {$weekWhere}", $weekParams);

        $countries = dbQueryAll(
            "SELECT COALESCE(NULLIF(country_code, ''), '??') as country_code,
                    COALESCE(NULLIF(country, ''), 'Неизвестно') as country,
                    COUNT(*) as cnt
             FROM clicks WHERE {$where}
             GROUP BY country_code, country
             ORDER BY cnt DESC LIMIT 20",
            $params
        );
        foreach ($countries as &$c) {
            $c['flag'] = countryFlagEmoji($c['country_code']);
            $c['country'] = countryNameRu($c['country_code'], $c['country']);
        }
        unset($c);

        $cities = dbQueryAll(
            "SELECT city,
                    COALESCE(NULLIF(country, ''), '') as country,
                    COALESCE(country_code, '') as country_code,
                    COUNT(*) as cnt
             FROM clicks
             WHERE {$where} AND city IS NOT NULL AND TRIM(city) != ''
             GROUP BY city, country, country_code
             ORDER BY cnt DESC LIMIT 15",
            $params
        );

        $referrers = dbQueryAll(
            "SELECT COALESCE(NULLIF(referer_source, ''), 'Прямой переход') as referer_source,
                    COUNT(*) as cnt
             FROM clicks WHERE {$where}
             GROUP BY referer_source
             ORDER BY cnt DESC LIMIT 15",
            $params
        );

        $refererUrls = dbQueryAll(
            "SELECT referer, referer_host, referer_source, COUNT(*) as cnt
             FROM clicks
             WHERE {$where} AND referer IS NOT NULL AND referer != '' AND referer_source != 'Внутренний'
             GROUP BY referer
             ORDER BY cnt DESC LIMIT 20",
            $params
        );

        $browsers = dbQueryAll(
            "SELECT COALESCE(NULLIF(browser, ''), 'Другой') as browser, COUNT(*) as cnt
             FROM clicks WHERE {$where}
             GROUP BY browser ORDER BY cnt DESC LIMIT 10",
            $params
        );
        $os = dbQueryAll(
            "SELECT COALESCE(NULLIF(os, ''), 'Другая') as os, COUNT(*) as cnt
             FROM clicks WHERE {$where}
             GROUP BY os ORDER BY cnt DESC LIMIT 10",
            $params
        );
        $devices = dbQueryAll(
            "SELECT COALESCE(NULLIF(device, ''), 'desktop') as device, COUNT(*) as cnt
             FROM clicks WHERE {$where}
             GROUP BY device ORDER BY cnt DESC",
            $params
        );

        $bucketExpr = $days === 1
            ? "strftime('%Y-%m-%d %H:00', created_at)"
            : "strftime('%Y-%m-%d', created_at)";
        $seriesRows = dbQueryAll(
            "SELECT {$bucketExpr} as bucket, COUNT(*) as cnt
             FROM clicks WHERE {$where}
             GROUP BY bucket ORDER BY bucket",
            $params
        );
        [$labels, $values] = fillTimeBuckets($seriesRows, $days > 0 ? $days : 30);

        $recent = dbQueryAll(
            "SELECT id, link_id, short_code, ip, country, country_code, region, city, isp,
                    referer, referer_host, referer_source, browser, os, device, language, created_at
             FROM clicks WHERE {$where}
             ORDER BY created_at DESC LIMIT 80",
            $params
        );
        foreach ($recent as &$r) {
            $r['ip_masked'] = maskIp($r['ip'] ?? '');
            $r['flag'] = countryFlagEmoji($r['country_code'] ?? '');
            $r['country'] = countryNameRu($r['country_code'] ?? '', $r['country'] ?? '');
            $r['device_label'] = deviceLabel($r['device'] ?? 'desktop');
        }
        unset($r);

        $topLinks = [];
        if (!$linkId) {
            $joinFilter = analyticsPeriodClause($days, $linkId, 'c');
            $topLinks = dbQueryAll(
                "SELECT c.short_code, l.original_url, COUNT(*) as cnt
                 FROM clicks c
                 LEFT JOIN links l ON l.id = c.link_id
                 WHERE {$joinFilter['sql']}
                 GROUP BY c.short_code
                 ORDER BY cnt DESC LIMIT 8",
                $joinFilter['params']
            );
        }

        $geoPoints = dbQueryAll(
            "SELECT country, country_code, region, city, lat, lon, COUNT(*) as cnt
             FROM clicks
             WHERE {$where} AND lat IS NOT NULL AND lon IS NOT NULL AND lat != '' AND lon != ''
             GROUP BY country_code, region, city, lat, lon
             ORDER BY cnt DESC LIMIT 80",
            $params
        );

        $regions = dbQueryAll(
            "SELECT COALESCE(NULLIF(country, ''), '') as country,
                    COALESCE(country_code, '') as country_code,
                    region,
                    COUNT(*) as cnt,
                    AVG(CASE WHEN lat IS NOT NULL AND lat != '' THEN lat END) as lat,
                    AVG(CASE WHEN lon IS NOT NULL AND lon != '' THEN lon END) as lon
             FROM clicks
             WHERE {$where} AND region IS NOT NULL AND TRIM(region) != ''
             GROUP BY country_code, country, region
             ORDER BY cnt DESC LIMIT 40",
            $params
        );
        foreach ($regions as &$region) {
            $region['flag'] = countryFlagEmoji($region['country_code'] ?? '');
            $region['country'] = countryNameRu($region['country_code'] ?? '', $region['country'] ?? '');
        }
        unset($region);

        return [
            'total' => (int)($totalRow['cnt'] ?? 0),
            'unique' => (int)($uniqueRow['cnt'] ?? 0),
            'today' => (int)($todayRow['cnt'] ?? 0),
            'week' => (int)($weekRow['cnt'] ?? 0),
            'countries' => $countries,
            'cities' => $cities,
            'regions' => $regions,
            'referrers' => $referrers,
            'referer_urls' => $refererUrls,
            'browsers' => $browsers,
            'os' => $os,
            'devices' => $devices,
            'recent' => $recent,
            'timeseries' => ['labels' => $labels, 'values' => $values],
            'top_links' => $topLinks,
            'geo_points' => $geoPoints,
        ];
    } catch (Exception $e) {
        error_log('RELink getClickAnalytics error: ' . $e->getMessage());
        return $empty;
    }
}

function getLinkById($id) {
    try {
        return dbQueryOne(
            "SELECT id, short_code, original_url, custom_alias, clicks, created_at, expires_at, is_active, delay_seconds
             FROM links WHERE id = ?",
            [(int)$id]
        );
    } catch (Exception $e) {
        return null;
    }
}

require_once __DIR__ . '/includes/publish.php';
 
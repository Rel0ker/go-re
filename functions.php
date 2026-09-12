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
function createShortLink($original_url, $custom_alias = '', $expiry_days = 30, $alias_length = null, $delay_seconds = 0) {
    $db = null;
    try {
        $db = getDbConnection();
    
        // Проверка пользовательского алиаса
        if (!empty($custom_alias)) {
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $custom_alias)) {
                return ['success' => false, 'error' => 'Алиас может содержать только буквы, цифры, дефис и подчеркивание'];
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
                SELECT original_url, expires_at, is_active, delay_seconds,
                       meta_title, meta_description, meta_image, meta_site_name, meta_fetched_at
                FROM links 
                WHERE short_code = ?
            ");
            $stmt->execute([$short_code]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $stmt = $db->prepare("
                SELECT original_url, expires_at, is_active, delay_seconds,
                       meta_title, meta_description, meta_image, meta_site_name, meta_fetched_at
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
        
        // Увеличение счетчика кликов
        if ($countClick) {
            if ($db instanceof PDO) {
                $stmt = $db->prepare("UPDATE links SET clicks = clicks + 1 WHERE short_code = ?");
                $stmt->execute([$short_code]);
            } else {
                $stmt = $db->prepare("UPDATE links SET clicks = clicks + 1 WHERE short_code = ?");
                $stmt->bindValue(1, $short_code, SQLITE3_TEXT);
                $stmt->execute();
            }
        }
        
        return [
            'url' => $row['original_url'],
            'delay' => $row['delay_seconds'] ?? 0,
            'meta_title' => $row['meta_title'] ?? null,
            'meta_description' => $row['meta_description'] ?? null,
            'meta_image' => $row['meta_image'] ?? null,
            'meta_site_name' => $row['meta_site_name'] ?? null,
            'meta_fetched_at' => $row['meta_fetched_at'] ?? null,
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
        
        return [
            'total_links' => $total_links,
            'total_clicks' => $total_clicks,
            'active_links' => $active_links
        ];
    } catch (Exception $e) {
        error_log("RELink getStats error: " . $e->getMessage());
        return [
            'total_links' => 0,
            'total_clicks' => 0,
            'active_links' => 0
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
                SELECT id, short_code, original_url, custom_alias, clicks, created_at, expires_at, is_active, delay_seconds
                FROM links 
                ORDER BY created_at DESC
            ");
            $links = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $result = $db->query("
                SELECT id, short_code, original_url, custom_alias, clicks, created_at, expires_at, is_active, delay_seconds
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
        $db = getDbConnection();
        
        if ($db instanceof PDO) {
            $stmt = $db->prepare("DELETE FROM links WHERE id = ?");
            $result = $stmt->execute([$id]);
        } else {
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

    $bots = [
        'telegrambot',
        'facebookexternalhit',
        'facebot',
        'twitterbot',
        'linkedinbot',
        'slackbot',
        'discordbot',
        'whatsapp',
        'vkshare',
        'vkbot',
        'skypeuripreview',
        'pinterest',
        'embedly',
        'quora link preview',
        'showyoubot',
        'outbrain',
        'vk.com',
        'applebot',
        'googlebot',
        'bingbot',
        'yandexbot',
        'duckduckbot',
        'baiduspider',
        'ia_archiver',
        'preview',
        'crawler',
        'spider',
        'bot/',
        'bot;',
    ];

    foreach ($bots as $bot) {
        if (strpos($ua, $bot) !== false) {
            return true;
        }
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
 * Нормализация описания: суффикс go-re.ru
 */
function finalizeMetaDescription($description, $title = '') {
    $suffix = META_DESCRIPTION_SUFFIX;
    $description = trim(html_entity_decode((string)$description, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $description = preg_replace('/\s+/u', ' ', $description);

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
            if ($key !== '' && $content !== '') {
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
            ?? $og['twitter:image']
            ?? $og['twitter:image:src']
            ?? $og['image']
            ?? '';

        $meta['site_name'] = $og['og:site_name'] ?? '';
    }

    // Fallback regex, если DOM не справился
    if ($meta['title'] === '' && preg_match('/<title[^>]*>(.*?)<\/title>/is', $chunk, $m)) {
        $meta['title'] = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if ($meta['description'] === '' && preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']/i', $chunk, $m)) {
        $meta['description'] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if ($meta['image'] === '' && preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $chunk, $m)) {
        $meta['image'] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    $meta['title'] = trim(html_entity_decode($meta['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $meta['description'] = trim(html_entity_decode($meta['description'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $meta['image'] = absolutizeUrl($meta['image'], $pageUrl);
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
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; go-re-meta/1.0; +https://go-re.ru)',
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
                'User-Agent: Mozilla/5.0 (compatible; go-re-meta/1.0; +https://go-re.ru)',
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
    $html = fetchPageHtml($url);
    if ($html === false) {
        return [
            'title' => '',
            'description' => '',
            'image' => '',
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
        $db = getDbConnection();
        $now = date('Y-m-d H:i:s');

        if ($db instanceof PDO) {
            $stmt = $db->prepare("
                UPDATE links SET
                    meta_title = ?,
                    meta_description = ?,
                    meta_image = ?,
                    meta_site_name = ?,
                    meta_fetched_at = ?
                WHERE short_code = ?
            ");
            $stmt->execute([
                $meta['title'] ?? '',
                $meta['description'] ?? '',
                $meta['image'] ?? '',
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
                    meta_site_name = ?,
                    meta_fetched_at = ?
                WHERE short_code = ?
            ");
            $stmt->bindValue(1, $meta['title'] ?? '', SQLITE3_TEXT);
            $stmt->bindValue(2, $meta['description'] ?? '', SQLITE3_TEXT);
            $stmt->bindValue(3, $meta['image'] ?? '', SQLITE3_TEXT);
            $stmt->bindValue(4, $meta['site_name'] ?? '', SQLITE3_TEXT);
            $stmt->bindValue(5, $now, SQLITE3_TEXT);
            $stmt->bindValue(6, $short_code, SQLITE3_TEXT);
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
    $hasCache = !empty($cached['meta_fetched_at']);
    $raw = [
        'title' => $cached['meta_title'] ?? '',
        'description' => $cached['meta_description'] ?? '',
        'image' => $cached['meta_image'] ?? '',
        'site_name' => $cached['meta_site_name'] ?? '',
    ];

    if ((!$hasCache || $forceRefresh) && $allowFetch) {
        $fetched = fetchOriginalPageMeta($originalUrl);
        // Сохраняем даже пустой результат, чтобы не долбить источник
        saveLinkMeta($short_code, $fetched);
        $raw = $fetched;
    }

    $publicUrl = getPublicShortUrl($short_code);
    $title = trim((string)($raw['title'] ?? ''));
    if ($title === '') {
        $host = parse_url($originalUrl, PHP_URL_HOST);
        $title = $host ? ('Ссылка: ' . $host) : ('Ссылка на ' . PUBLIC_DOMAIN);
    }

    $description = finalizeMetaDescription($raw['description'] ?? '', $title);
    $image = trim((string)($raw['image'] ?? ''));
    if ($image === '') {
        $image = rtrim(SITE_URL, '/') . '/og-image.jpg';
    }

    return [
        'title' => $title,
        'description' => $description,
        'image' => $image,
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

    return <<<HTML
    <title>{$title}</title>
    <meta name="description" content="{$description}">
    <link rel="canonical" href="{$url}">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{$siteName}">
    <meta property="og:title" content="{$title}">
    <meta property="og:description" content="{$description}">
    <meta property="og:url" content="{$url}">
    <meta property="og:image" content="{$image}">
    <meta property="og:locale" content="ru_RU">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{$title}">
    <meta name="twitter:description" content="{$description}">
    <meta name="twitter:image" content="{$image}">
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

    if ($needsBackgroundFetch) {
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
 
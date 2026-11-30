<?php
// Подключение обработчика ошибок (самое первое!)
require_once 'error_handler.php';

$earlyPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($earlyPath === '/og.php') {
    require_once __DIR__ . '/og.php';
    exit;
}

$earlyExt = strtolower(pathinfo($earlyPath, PATHINFO_EXTENSION));
$skipSessionExt = ['svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'css', 'js', 'woff', 'woff2', 'ttf', 'eot', 'txt'];
$isCdnFetch = ($_SERVER['HTTP_USER_AGENT'] ?? '') === 'RelinkCdn/1.0';
$needsSession = !$isCdnFetch && !in_array($earlyExt, $skipSessionExt, true);

// Запуск сессии ДО любого вывода (если нужна). Статику и оригиналы фото без cookie, чтобы CDN мог кэшировать.
if ($needsSession && session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once 'config.php';
require_once 'functions.php';
require_once __DIR__ . '/includes/publish-pages.php';

// Чистый URL API (api.php?mode=… остаётся основным и обратно совместимым).
if (strpos((string)$earlyPath, '/api/') === 0) {
    require __DIR__ . '/api.php';
    exit;
}

handleOgMetaAjax();
handlePublishAjax();

// ============================================
// ОБРАБОТКА СТАТИЧЕСКИХ ФАЙЛОВ (как в YOURLS)
// ============================================

// Обработка favicon.ico запросов
if ('/favicon.ico' == $_SERVER['REQUEST_URI'] || '/favicon.ico' == parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
    // Пробуем отдать реальный файл, если есть
    $favicon_path = __DIR__ . '/favicon.svg';
    if (file_exists($favicon_path)) {
        header('Content-Type: image/svg+xml');
        header('Cache-Control: public, max-age=604800');
        readfile($favicon_path);
        exit;
    }
    // Иначе отдаем пустой GIF (как в YOURLS)
    header('Content-Type: image/gif');
    header('Cache-Control: public, max-age=86400');
    echo base64_decode("R0lGODlhEAAQAJECAAAAzFZWzP///wAAACH5BAEAAAIALAAAAAAQABAAAAIplI+py+0PUQAgSGoNQFt0LWTVOE6GuX1H6onTVHaW2tEHnJ1YxPc+UwAAOw==");
    exit;
}

// Обработка robots.txt запросов
if ('/robots.txt' == $_SERVER['REQUEST_URI'] || '/robots.txt' == parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\n";
    echo "Disallow:\n";
    exit;
}

// ============================================
// ПАРСИНГ ЗАПРОСА (улучшенная версия по образцу YOURLS)
// ============================================

/**
 * Получение запроса из URI (упрощенная версия yourls_get_request)
 */
function getRequest($site_url = '', $uri = '') {
    if ('' === $site_url) {
        $site_url = defined('SITE_URL') ? SITE_URL : '';
    }
    if ('' === $uri) {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
    }
    
    // Убираем trailing slash из SITE_URL
    $site_url = rtrim($site_url, '/');
    
    // Получаем только path часть из SITE_URL
    $site_path = parse_url($site_url, PHP_URL_PATH);
    if ($site_path) {
        $site_path = rtrim($site_path, '/') . '/';
    } else {
        $site_path = '/';
    }
    
    // Получаем path из запроса
    $request_path = parse_url($uri, PHP_URL_PATH);
    
    // Убираем path часть SITE_URL из запроса, если есть
    $request = $request_path;
    if ($site_path !== '/' && substr($request_path, 0, strlen($site_path)) == $site_path) {
        $request = ltrim(substr($request_path, strlen($site_path)), '/');
    } else {
        $request = ltrim($request_path, '/');
    }
    
    // Убираем query string, если запрос не похож на полный URL
    if (!preg_match('@^[a-zA-Z]+://.+@', $request)) {
        $request = current(explode('?', $request));
    }
    
    return $request;
}

// Получаем запрос
$request = getRequest();
$request_path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// ============================================
// ПРОВЕРКА СУЩЕСТВУЮЩИХ ФАЙЛОВ
// ============================================

// Список PHP файлов, которые должны обрабатываться напрямую
$php_files = ['admin.php', 'api.php', 'qr.php', 'delay.php', 'stats.php', 'og.php'];
$requested_file = ltrim($request_path, '/');

if (in_array($requested_file, $php_files, true) && is_file(__DIR__ . '/' . $requested_file)) {
    require __DIR__ . '/' . $requested_file;
    exit;
}

// Примечание: для встроенного PHP сервера существующие файлы обрабатываются автоматически
// Если запрашивается существующий PHP файл, сервер обработает его напрямую
// и index.php не будет вызван. Эта проверка нужна только для других серверов.

// Проверка существующих статических файлов (изображения, CSS, JS и т.д.)
if (!empty($request) && $request !== 'index.php' && !in_array($request, $php_files)) {
    $file_path = __DIR__ . '/' . $request;
    // Если файл существует и это не PHP файл, отдаем его
    if (file_exists($file_path) && is_file($file_path) && !preg_match('/\.php$/i', $request)) {
        // Определяем MIME тип
        $mime_types = [
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'ico' => 'image/x-icon',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'json' => 'application/json',
            'txt' => 'text/plain',
        ];
        $ext = strtolower(pathinfo($request, PATHINFO_EXTENSION));
        if (isset($mime_types[$ext])) {
            header('Content-Type: ' . $mime_types[$ext]);
        }
        header('Cache-Control: public, max-age=604800');
        readfile($file_path);
        exit;
    }
}

// Прямые оригиналы: /{code}/photo_XXXXXX.png
$mediaReq = function_exists('parseMediaPhotoRequest') ? parseMediaPhotoRequest($request) : null;
if ($mediaReq) {
    serveMediaPhoto($mediaReq['code'], $mediaReq['photo'], $mediaReq['ext']);
}

$mediaFileReq = function_exists('parseMediaFileRequest') ? parseMediaFileRequest($request) : null;
if ($mediaFileReq) {
    serveMediaPhoto($mediaFileReq['code'], $mediaFileReq['file'], $mediaFileReq['ext'], 'file');
}

// Секретная ссылка правок: /{code}/edit_{token}
$editReq = function_exists('parseHostedEditRequest') ? parseHostedEditRequest($request) : null;
if ($editReq) {
    $editLink = getOriginalUrl($editReq['code'], false);
    if (
        !$editLink
        || ($editLink['kind'] ?? '') !== 'article'
        || !verifyHostedEditToken($editReq['code'], $editReq['token'])
    ) {
        http_response_code(404);
        echo 'Not found';
        exit;
    }
    grantHostedEditAccess($editReq['code'], $editReq['token']);
    renderHostedPage($editReq['code'], $editLink, isSocialCrawler(), ['edit' => true, 'secret' => true]);
}

// ============================================
// ОБРАБОТКА КОРОТКИХ ССЫЛОК
// ============================================

// Если запрос не пустой и не является известным файлом, обрабатываем как короткую ссылку
if (!empty($request) && 
    $request !== 'index.php' &&
    !in_array($request, $php_files) &&
    !preg_match('/\.(php|html|css|js|png|jpg|jpeg|gif|ico|svg|db|log|txt)$/i', $request)) {
    
    // Обработка короткой ссылки
    try {
        $isBot = isSocialCrawler();
        $link_info = getOriginalUrl($request, !$isBot);
    } catch (Exception $e) {
        $link_info = null;
        error_log("RELink redirect error: " . $e->getMessage());
    }

    if ($link_info) {
        $original_url = $link_info['url'];
        $delay_seconds = $link_info['delay'];

        // Мета-превью: ботам без редиректа, людям — HTML с мгновенным переходом
        // (так OG/Telegram/VK всегда видят мета go-re.ru, а не 301 без тегов)
        if (function_exists('isHostedLinkKind') && isHostedLinkKind($link_info['kind'] ?? '')) {
            renderHostedPage($request, $link_info, $isBot);
        }

        if ($isBot) {
            renderShortLinkPreviewPage($request, $original_url, $link_info, false);
        }

        if (isAppDestinationUrl($original_url)) {
            if ($delay_seconds > 0) {
                header('Location: delay.php?code=' . urlencode($request));
                exit;
            }
            renderAppHandoffPage($request, $original_url, $link_info);
        }

        if ($delay_seconds > 0) {
            if (!headers_sent()) {
                header('Location: delay.php?code=' . urlencode($request));
                exit;
            }
        } else {
            renderShortLinkPreviewPage($request, $original_url, $link_info, true);
        }
    } else {
        // Ссылка не найдена или истекла
        http_response_code(404);
            ?>
            <!DOCTYPE html>
            <html lang="ru">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Ссылка не найдена - <?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?></title>
                
                <!-- Favicon -->
                <link rel="icon" type="image/svg+xml" href="favicon.svg">
                <link rel="icon" type="image/png" href="favicon.png">
                
                <script src="https://cdn.tailwindcss.com"></script>
            </head>
            <body class="bg-gray-900 text-white min-h-screen flex items-center justify-center antialiased">
                <div class="text-center max-w-md mx-auto px-4">
                    <div class="mb-8">
                        <!-- Логотип RELink -->
                        <div class="mb-8">
                            <h1 class="text-3xl font-semibold text-white"><?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?></h1>
                        </div>
                        
                        <!-- Иконка ошибки -->
                        <div class="w-20 h-20 bg-red-500/20 rounded-full flex items-center justify-center mx-auto mb-6">
                            <svg class="w-10 h-10 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
                        </svg>
                        </div>
                        
                        <h2 class="text-2xl font-semibold text-white mb-3">Ссылка не найдена</h2>
                        <p class="text-gray-400 mb-8">
                            Запрашиваемая ссылка не существует или срок её действия истёк
                        </p>
                        
                        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-8 text-left">
                            <p class="text-sm font-medium text-gray-300 mb-3">
                                Возможные причины:
                            </p>
                            <ul class="text-sm text-gray-400 space-y-2">
                                <li class="flex items-start">
                                    <span class="mr-2">•</span>
                                    Неправильно введена ссылка
                                </li>
                                <li class="flex items-start">
                                    <span class="mr-2">•</span>
                                    Срок действия ссылки истёк
                                </li>
                                <li class="flex items-start">
                                    <span class="mr-2">•</span>
                                    Ссылка была удалена
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div>
                        <a href="index.php" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 px-6 rounded-xl transition">
                            Вернуться на главную
                        </a>
                        
                        <p class="text-sm text-gray-500 mt-6">
                            Сервис создал <span class="text-white font-medium">Rel0ker</span>
                        </p>
                    </div>
                </div>
            </body>
            </html>
            <?php
                    exit;
                }
}

// Обработка создания ссылки на главной странице
$created_link = null;
$create_error = null;

if (
    defined('ALLOW_PUBLIC_CREATE') && ALLOW_PUBLIC_CREATE
    && $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['create_public_link'])
) {
    $original_url = trim($_POST['original_url'] ?? '');
    $custom_alias = trim($_POST['custom_alias'] ?? '');
    $expiry_days = (int)($_POST['expiry_days'] ?? 30);
    
    if ($original_url === '') {
        $create_error = 'Пожалуйста, введите ссылку';
    } else {
        $result = createShortLink($original_url, $custom_alias, $expiry_days, SHORT_URL_LENGTH, 0);
        if ($result['success']) {
            $created_link = $result;
        } else {
            $create_error = $result['error'];
        }
    }
}

$siteBrand = defined('SITE_BRAND') ? SITE_BRAND : 'RELink';
$allowPublicCreate = defined('ALLOW_PUBLIC_CREATE') ? ALLOW_PUBLIC_CREATE : true;

// Главная страница
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($siteBrand); ?> — сервис коротких ссылок</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <link rel="icon" type="image/png" href="favicon.png">
    
    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="<?php echo htmlspecialchars($siteBrand); ?> — сервис коротких ссылок">
    <meta property="og:description" content="Сервис коротких ссылок <?php echo htmlspecialchars($siteBrand); ?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo htmlspecialchars(PUBLIC_BASE_URL); ?>">
    <meta property="og:site_name" content="<?php echo htmlspecialchars(PUBLIC_DOMAIN); ?>">
    <meta property="og:locale" content="ru_RU">
    <meta property="og:image" content="<?php echo htmlspecialchars(PUBLIC_BASE_URL); ?>/og-image.jpg">
    <meta property="og:image:secure_url" content="<?php echo htmlspecialchars(PUBLIC_BASE_URL); ?>/og-image.jpg">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    
    <!-- Twitter Card Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($siteBrand); ?> — сервис коротких ссылок">
    <meta name="twitter:description" content="Сервис коротких ссылок <?php echo htmlspecialchars($siteBrand); ?>">
    <meta name="twitter:image" content="<?php echo htmlspecialchars(PUBLIC_BASE_URL); ?>/og-image.jpg">
    
    <!-- Additional Meta Tags -->
    <meta name="description" content="Сервис коротких ссылок <?php echo htmlspecialchars($siteBrand); ?>">
    <meta name="keywords" content="короткие ссылки, сокращение URL, QR-коды, <?php echo htmlspecialchars($siteBrand); ?>">
    <meta name="author" content="Rel0ker">
    
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 text-white min-h-screen antialiased">
    
    <div class="container mx-auto px-4 py-12 max-w-5xl">
                <!-- Header -->
        <header class="text-center mb-16" id="rlHomeHeader">
            <h1 class="text-5xl font-semibold mb-3 text-white"><?php echo htmlspecialchars($siteBrand); ?></h1>
            <p class="text-gray-400 text-lg rl-home-tagline">Сервис коротких ссылок</p>
            <div class="mt-6 rl-home-admin">
                <a href="admin.php" class="text-blue-400 hover:text-blue-300 text-sm font-medium transition">
                    Войти в админ-панель
                </a>
            </div>
        </header>

        <!-- Main Content -->
        <div class="max-w-2xl mx-auto" id="rlHomeMain">
            <?php if ($allowPublicCreate): ?>
            <!-- Create Link Form -->
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-8 mb-8" id="rlCreateCard">
                <div class="text-center mb-8" id="rlHomeHeading">
                    <h2 class="text-2xl font-semibold text-white mb-2">
                        Создайте короткую ссылку
                    </h2>
                </div>
                <?php require_once __DIR__ . '/includes/publish-ui.php'; relink_publish_home_tabs(); ?>
                
                <?php if ($create_error): ?>
                    <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-xl mb-6">
                        <div class="flex items-center text-sm">
                            <svg class="w-5 h-5 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <?php echo htmlspecialchars($create_error); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($created_link): ?>
                    <div class="bg-green-500/10 border border-green-500/30 p-6 rounded-xl mb-6">
                        <div class="flex items-center mb-4 text-green-400">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <span class="font-medium text-sm">Ссылка успешно создана</span>
                        </div>
                        <div class="bg-gray-900 border border-gray-700 rounded-xl p-4 mb-4">
                            <div class="flex items-center justify-between gap-4">
                                <div class="flex-1 min-w-0">
                                    <p class="text-xs text-gray-400 mb-1">Ваша короткая ссылка:</p>
                                    <p class="text-base font-mono text-blue-400 break-all" id="createdLink">
                                        <?php echo htmlspecialchars(SITE_URL . '/' . $created_link['short_code']); ?>
                                    </p>
                                </div>
                                <button onclick="copyCreatedLink()" class="flex-shrink-0 bg-blue-600 hover:bg-blue-700 p-2.5 rounded-lg transition" title="Копировать">
                                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <button onclick="showQRCode('<?php echo htmlspecialchars($created_link['short_code']); ?>', '<?php echo htmlspecialchars(SITE_URL . '/' . $created_link['short_code']); ?>')" 
                                    class="flex-1 bg-gray-700 hover:bg-gray-600 border border-gray-600 text-white py-2.5 px-4 rounded-lg transition text-sm font-medium">
                                QR-код
                            </button>
                            <button type="button" onclick="showOgEditor('<?php echo htmlspecialchars($created_link['short_code'], ENT_QUOTES); ?>')"
                                    class="flex-1 bg-gray-700 hover:bg-gray-600 border border-gray-600 text-white py-2.5 px-4 rounded-lg transition text-sm font-medium">
                                Превью
                            </button>
                            <a href="index.php" class="flex-1 bg-gray-700 hover:bg-gray-600 border border-gray-600 text-white py-2.5 px-4 rounded-lg transition text-center text-sm font-medium">
                                Ещё
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
                
                <form method="POST" class="space-y-5" id="rlUrlForm">
                    <input type="hidden" name="create_public_link" value="1">
                    <div>
                        <label for="original_url" class="block text-sm font-medium text-gray-300 mb-2">
                            Длинная ссылка
                        </label>
                        <input 
                            type="text"
                            inputmode="url"
                            autocomplete="url"
                            id="original_url" 
                            name="original_url" 
                            required
                            placeholder="t.me/durov, apple.com или tg://"
                            class="w-full px-4 py-3 bg-gray-700 border border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-white placeholder-gray-400 transition outline-none"
                        >
                        <p class="text-xs text-gray-500 mt-1.5">t.me/name откроет Telegram · домен дополнится https:// · tg:// и ftp:// — заглушка приложения</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="custom_alias" class="block text-sm font-medium text-gray-300 mb-2">
                                Пользовательский алиас
                            </label>
                            <input 
                                type="text" 
                                id="custom_alias" 
                                name="custom_alias" 
                                placeholder="tg/me"
                                pattern="[a-zA-Z0-9][a-zA-Z0-9_./-]*"
                                minlength="<?php echo MIN_ALIAS_LENGTH; ?>"
                                maxlength="<?php echo MAX_ALIAS_LENGTH; ?>"
                                class="w-full px-4 py-3 bg-gray-700 border border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-white placeholder-gray-400 transition outline-none"
                            >
                            <p class="text-xs text-gray-500 mt-1.5">Можно tg/me, tg-me, tg_me · <?php echo MIN_ALIAS_LENGTH; ?>–<?php echo MAX_ALIAS_LENGTH; ?> символов</p>
                        </div>

                        <div>
                            <label for="expiry_days" class="block text-sm font-medium text-gray-300 mb-2">
                                Срок действия
                            </label>
                            <select 
                                id="expiry_days" 
                                name="expiry_days"
                                class="w-full px-4 py-3 bg-gray-700 border border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-white transition outline-none"
                            >
                                <option value="1">1 день</option>
                                <option value="7">7 дней</option>
                                <option value="30" selected>30 дней</option>
                                <option value="90">90 дней</option>
                                <option value="365">1 год</option>
                                <option value="0">Без срока</option>
                            </select>
                        </div>
                    </div>

                    <button 
                        type="submit"
                        name="create_public_link"
                        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-3.5 px-6 rounded-xl transition"
                    >
                        Создать ссылку
                    </button>
                </form>
            </div>
            <?php else: ?>
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-8 mb-8 text-center">
                <h2 class="text-2xl font-semibold text-white mb-3">Создание ссылок только для авторизованных</h2>
                <p class="text-gray-400 mb-8">Публичное сокращение ссылок отключено. Войдите в админ-панель, чтобы создавать короткие ссылки.</p>
                <a href="admin.php" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-medium py-3.5 px-8 rounded-xl transition">
                    Войти в админ-панель
                </a>
            </div>
            <?php endif; ?>
        </div>

        <!-- Footer -->
        <footer class="text-center mt-16 pt-8 pb-4 border-t border-gray-800" id="rlHomeFooter">
            <p class="text-gray-400 text-sm mb-3">
                Сервис создал <span class="text-white font-medium">Rel0ker</span>
            </p>
                <a 
                    href="https://github.com/rel0ker/RELink" 
                    target="_blank" 
                    rel="noopener noreferrer"
                class="inline-flex items-center text-gray-400 hover:text-white text-sm transition"
                >
                <svg class="w-4 h-4 mr-1.5" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M12 0c-6.626 0-12 5.373-12 12 0 5.302 3.438 9.8 8.207 11.387.599.111.793-.261.793-.577v-2.234c-3.338.726-4.033-1.416-4.033-1.416-.546-1.387-1.333-1.756-1.333-1.756-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222v3.293c0 .319.192.694.801.576 4.765-1.589 8.199-6.086 8.199-11.386 0-6.627-5.373-12-12-12z"/>
                    </svg>
                    GitHub
                </a>
            <div class="mt-4">
                <a
                    href="<?php echo htmlspecialchars(rtrim(PUBLIC_BASE_URL, '/') . '/aeza'); ?>"
                    class="rl-aeza"
                >
                    <img src="aeza.svg" alt="" width="14" height="14">
                    работает на серверах aeza
                </a>
            </div>
            <p class="text-gray-600 text-xs mt-4">&copy; 2026 <?php echo htmlspecialchars($siteBrand); ?></p>
        </footer>
        <style>
            .rl-aeza {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 3px 8px 3px 3px;
                border-radius: 999px;
                border: 1px solid rgba(255,255,255,.08);
                background: rgba(255,255,255,.04);
                color: #6b7280;
                font-size: 10px;
                line-height: 1;
                text-decoration: none;
                letter-spacing: .01em;
            }
            .rl-aeza img { width: 14px; height: 14px; border-radius: 3px; display: block; }
            .rl-aeza:hover { color: #d1d5db; border-color: rgba(255,255,255,.16); }
        </style>
    </div>

    <?php if ($allowPublicCreate): ?>
    <?php require_once __DIR__ . '/includes/qr-editor.php'; ?>
    <?php require_once __DIR__ . '/includes/og-editor.php'; ?>
    <?php endif; ?>

    <script>
        function copyCreatedLink() {
            const link = document.getElementById('createdLink').textContent;
            navigator.clipboard.writeText(link).then(() => {
                showNotification('Ссылка скопирована!', 'success');
            }).catch(err => {
                console.error('Ошибка копирования:', err);
            });
        }
        
        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 z-50 px-5 py-3 rounded-xl font-medium transition-all duration-300 shadow-lg ${
                type === 'success' ? 'bg-green-600 text-white' : 'bg-red-600 text-white'
            }`;
            notification.textContent = message;
            notification.style.fontSize = '14px';
            
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.style.opacity = '0';
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 300);
            }, 2500);
        }
        
        // Закрытие модального окна по Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeQR();
            }
        });
    </script>
</body>
</html>
<?php
// Вывод буфера, если он еще активен
if (ob_get_level() > 0) {
    @ob_end_flush();
}
?> 

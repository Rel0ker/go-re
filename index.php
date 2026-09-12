<?php
// Подключение обработчика ошибок (самое первое!)
require_once 'error_handler.php';

// Запуск сессии ДО любого вывода (если нужна)
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once 'config.php';
require_once 'functions.php';

// ============================================
// ОБРАБОТКА СТАТИЧЕСКИХ ФАЙЛОВ (как в YOURLS)
// ============================================

// Обработка favicon.ico запросов
if ('/favicon.ico' == $_SERVER['REQUEST_URI'] || '/favicon.ico' == parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
    // Пробуем отдать реальный файл, если есть
    $favicon_path = __DIR__ . '/favicon.svg';
    if (file_exists($favicon_path)) {
        header('Content-Type: image/svg+xml');
        readfile($favicon_path);
        exit;
    }
    // Иначе отдаем пустой GIF (как в YOURLS)
    header('Content-Type: image/gif');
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
$php_files = ['admin.php', 'api.php', 'qr.php', 'delay.php'];
$requested_file = ltrim($request_path, '/');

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
        readfile($file_path);
        exit;
    }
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
        if ($isBot) {
            renderShortLinkPreviewPage($request, $original_url, $link_info, false);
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
    
    if (!empty($original_url) && filter_var($original_url, FILTER_VALIDATE_URL)) {
        $result = createShortLink($original_url, $custom_alias, $expiry_days, SHORT_URL_LENGTH, 0);
        if ($result['success']) {
            $created_link = $result;
        } else {
            $create_error = $result['error'];
        }
    } else {
        $create_error = 'Пожалуйста, введите корректный URL';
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
    <meta property="og:url" content="<?php echo SITE_URL; ?>">
    <meta property="og:image" content="<?php echo SITE_URL; ?>/og-image.jpg">
    <meta property="og:site_name" content="<?php echo htmlspecialchars($siteBrand); ?>">
    
    <!-- Twitter Card Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($siteBrand); ?> — сервис коротких ссылок">
    <meta name="twitter:description" content="Сервис коротких ссылок <?php echo htmlspecialchars($siteBrand); ?>">
    <meta name="twitter:image" content="<?php echo SITE_URL; ?>/og-image.jpg">
    
    <!-- Additional Meta Tags -->
    <meta name="description" content="Сервис коротких ссылок <?php echo htmlspecialchars($siteBrand); ?>">
    <meta name="keywords" content="короткие ссылки, сокращение URL, QR-коды, <?php echo htmlspecialchars($siteBrand); ?>">
    <meta name="author" content="Rel0ker">
    
    <script src="https://cdn.tailwindcss.com"></script>
    <?php if ($allowPublicCreate): ?>
    <script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
    <?php endif; ?>
</head>
<body class="bg-gray-900 text-white min-h-screen antialiased">
    
    <div class="container mx-auto px-4 py-12 max-w-5xl">
                <!-- Header -->
        <header class="text-center mb-16">
            <h1 class="text-5xl font-semibold mb-3 text-white"><?php echo htmlspecialchars($siteBrand); ?></h1>
            <p class="text-gray-400 text-lg">Сервис коротких ссылок</p>
            <div class="mt-6">
                <a href="admin.php" class="text-blue-400 hover:text-blue-300 text-sm font-medium transition">
                    Войти в админ-панель
                </a>
            </div>
        </header>

        <!-- Main Content -->
        <div class="max-w-2xl mx-auto">
            <?php if ($allowPublicCreate): ?>
            <!-- Create Link Form -->
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-8 mb-8">
                <div class="text-center mb-8">
                    <h2 class="text-2xl font-semibold text-white mb-2">
                        Создайте короткую ссылку
                    </h2>
                    <p class="text-gray-400">Быстро, просто и бесплатно</p>
                </div>
                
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
                                Показать QR-код
                            </button>
                            <a href="index.php" class="flex-1 bg-gray-700 hover:bg-gray-600 border border-gray-600 text-white py-2.5 px-4 rounded-lg transition text-center text-sm font-medium">
                                Создать ещё
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
                
                <form method="POST" class="space-y-5">
                    <div>
                        <label for="original_url" class="block text-sm font-medium text-gray-300 mb-2">
                            Длинная ссылка
                        </label>
                        <input 
                            type="url" 
                            id="original_url" 
                            name="original_url" 
                            required
                            placeholder="https://example.com/very-long-url"
                            class="w-full px-4 py-3 bg-gray-700 border border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-white placeholder-gray-400 transition outline-none"
                        >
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
                                placeholder="my-link"
                                pattern="[a-zA-Z0-9_-]+"
                                minlength="<?php echo MIN_ALIAS_LENGTH; ?>"
                                maxlength="<?php echo MAX_ALIAS_LENGTH; ?>"
                                class="w-full px-4 py-3 bg-gray-700 border border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-white placeholder-gray-400 transition outline-none"
                            >
                            <p class="text-xs text-gray-500 mt-1.5">Опционально, от <?php echo MIN_ALIAS_LENGTH; ?> до <?php echo MAX_ALIAS_LENGTH; ?> символов</p>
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
            
            <!-- Features -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-12">
                <div class="text-center p-6">
                    <div class="w-12 h-12 bg-blue-500/20 rounded-full flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                        </svg>
                    </div>
                    <h3 class="text-base font-semibold text-white mb-2">Мгновенно</h3>
                    <p class="text-gray-400 text-sm">Создавайте короткие ссылки за секунды</p>
                </div>

                <div class="text-center p-6">
                    <div class="w-12 h-12 bg-purple-500/20 rounded-full flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
                        </svg>
                    </div>
                    <h3 class="text-base font-semibold text-white mb-2">QR-коды</h3>
                    <p class="text-gray-400 text-sm">Генерация QR-кодов для каждой ссылки</p>
                </div>

                <div class="text-center p-6">
                    <div class="w-12 h-12 bg-green-500/20 rounded-full flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                        </svg>
                    </div>
                    <h3 class="text-base font-semibold text-white mb-2">Безопасно</h3>
                    <p class="text-gray-400 text-sm">Защита от злоупотреблений</p>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <footer class="text-center mt-16 pt-8 border-t border-gray-800">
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
            <p class="text-gray-600 text-xs mt-4">&copy; 2026 <?php echo htmlspecialchars($siteBrand); ?></p>
        </footer>
    </div>

    <!-- QR Modal -->
    <div id="qrModal" class="fixed inset-0 bg-black/70 hidden z-50 flex items-center justify-center p-4" onclick="if(event.target === this) closeQR()">
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-8 max-w-md w-full relative">
            <button onclick="closeQR()" class="absolute top-4 right-4 text-gray-400 hover:text-white transition">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
            
            <div class="text-center">
                <h3 class="text-xl font-semibold text-white mb-4">QR-код</h3>
                <div class="mb-6">
                    <p class="text-xs text-gray-400 mb-2">Короткая ссылка:</p>
                    <div class="flex items-center justify-center gap-2">
                        <p id="qrShortLink" class="text-blue-400 font-mono text-sm break-all"></p>
                        <button onclick="copyQRLink()" class="flex-shrink-0 text-gray-400 hover:text-white transition" title="Копировать">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="mb-6 bg-white p-6 rounded-xl inline-block">
                    <img id="qrImage" src="" alt="QR-код" class="mx-auto">
                </div>
                <div class="flex gap-3">
                    <button onclick="downloadQR()" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2.5 rounded-xl transition font-medium text-sm">
                        Скачать
                    </button>
                    <button onclick="closeQR()" class="flex-1 bg-gray-700 hover:bg-gray-600 text-white px-4 py-2.5 rounded-xl transition font-medium text-sm">
                        Закрыть
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentQRUrl = '';
        
        function copyCreatedLink() {
            const link = document.getElementById('createdLink').textContent;
            navigator.clipboard.writeText(link).then(() => {
                showNotification('Ссылка скопирована!', 'success');
            }).catch(err => {
                console.error('Ошибка копирования:', err);
            });
        }
        
        function generateRoundedQRCode(url, size = 400) {
            return new Promise((resolve, reject) => {
                // Создаем временный canvas для генерации QR-кода
                const tempCanvas = document.createElement('canvas');
                
                // Генерируем QR-код с максимальной коррекцией ошибок
                QRCode.toCanvas(tempCanvas, url, {
                    errorCorrectionLevel: 'H',
                    margin: 2,
                    width: size,
                    color: {
                        dark: '#000000',
                        light: '#FFFFFF'
                    }
                }, (error) => {
                    if (error) {
                        reject(error);
                        return;
                    }
                    
                    // Получаем данные QR-кода
                    const tempCtx = tempCanvas.getContext('2d');
                    const imageData = tempCtx.getImageData(0, 0, tempCanvas.width, tempCanvas.height);
                    const data = imageData.data;
                    const width = tempCanvas.width;
                    const height = tempCanvas.height;
                    
                    // Создаем новый canvas для рендеринга с закругленными углами
                    const roundedCanvas = document.createElement('canvas');
                    roundedCanvas.width = width;
                    roundedCanvas.height = height;
                    const roundedCtx = roundedCanvas.getContext('2d');
                    
                    // Включаем сглаживание для лучшего качества
                    roundedCtx.imageSmoothingEnabled = true;
                    roundedCtx.imageSmoothingQuality = 'high';
                    
                    // Заливаем белым фоном
                    roundedCtx.fillStyle = '#FFFFFF';
                    roundedCtx.fillRect(0, 0, width, height);
                    
                    // Определяем размер модуля (QR-код обычно имеет 25-177 модулей)
                    // Вычисляем размер модуля на основе ширины
                    const qrSize = 25 + (size > 300 ? 10 : 0); // Примерная оценка
                    const moduleSize = Math.floor(width / qrSize);
                    const radius = Math.max(2, moduleSize * 0.35); // Радиус закругления (35% от размера модуля)
                    
                    // Функция для рисования закругленного прямоугольника
                    function drawRoundedRect(x, y, w, h, r) {
                        roundedCtx.beginPath();
                        roundedCtx.moveTo(x + r, y);
                        roundedCtx.lineTo(x + w - r, y);
                        roundedCtx.quadraticCurveTo(x + w, y, x + w, y + r);
                        roundedCtx.lineTo(x + w, y + h - r);
                        roundedCtx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
                        roundedCtx.lineTo(x + r, y + h);
                        roundedCtx.quadraticCurveTo(x, y + h, x, y + h - r);
                        roundedCtx.lineTo(x, y + r);
                        roundedCtx.quadraticCurveTo(x, y, x + r, y);
                        roundedCtx.closePath();
                        roundedCtx.fill();
                    }
                    
                    // Рисуем модули с закругленными углами
                    roundedCtx.fillStyle = '#000000';
                    for (let y = 0; y < height; y += moduleSize) {
                        for (let x = 0; x < width; x += moduleSize) {
                            // Проверяем центральную точку модуля
                            const centerX = Math.min(x + Math.floor(moduleSize / 2), width - 1);
                            const centerY = Math.min(y + Math.floor(moduleSize / 2), height - 1);
                            const pixelIndex = (centerY * width + centerX) * 4;
                            const r = data[pixelIndex];
                            
                            // Если пиксель черный, рисуем закругленный квадрат
                            if (r < 128) {
                                const actualSize = Math.min(moduleSize, width - x, height - y);
                                drawRoundedRect(x, y, actualSize, actualSize, radius);
                            }
                        }
                    }
                    
                    resolve(roundedCanvas.toDataURL('image/png'));
                });
            });
        }
        
        function showQRCode(shortCode, fullUrl) {
            currentQRUrl = fullUrl;
            document.getElementById('qrShortLink').textContent = shortCode;
            
            // Показываем загрузку
            const qrImage = document.getElementById('qrImage');
            qrImage.style.opacity = '0.5';
            
            // Генерируем QR-код с закругленными углами
            generateRoundedQRCode(fullUrl, 400).then(dataUrl => {
                qrImage.src = dataUrl;
                qrImage.style.opacity = '1';
                document.getElementById('qrModal').classList.remove('hidden');
            }).catch(error => {
                console.error('Ошибка генерации QR:', error);
                qrImage.src = buildLocalQrUrl(fullUrl, 280, 'svg', 8);
                qrImage.style.opacity = '1';
                document.getElementById('qrModal').classList.remove('hidden');
            });
        }

        function buildLocalQrUrl(data, size = 280, format = 'svg', margin = 8) {
            const params = new URLSearchParams({
                mode: 'qr',
                format: format,
                size: size + 'x' + size,
                margin: String(margin),
                ecc: 'M',
                color: '17-17-17',
                bgcolor: '255-255-255',
                data: data
            });
            return 'api.php?' + params.toString();
        }
        
        function copyQRLink() {
            if (currentQRUrl) {
                navigator.clipboard.writeText(currentQRUrl).then(() => {
                    showNotification('Ссылка скопирована!', 'success');
                });
            }
        }
        
        function closeQR() {
            document.getElementById('qrModal').classList.add('hidden');
        }
        
        function downloadQR() {
            if (currentQRUrl) {
                // Генерируем QR-код с закругленными углами в высоком разрешении для печати
                generateRoundedQRCode(currentQRUrl, 1000).then(dataUrl => {
                    const link = document.createElement('a');
                    link.href = dataUrl;
                    link.download = 'qr-code.png';
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                }).catch(error => {
                    console.error('Ошибка генерации QR:', error);
                    const qrUrl = buildLocalQrUrl(currentQRUrl, 1000, 'png', 4);
                    const link = document.createElement('a');
                    link.href = qrUrl;
                    link.download = 'qr-code.png';
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                });
            }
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
<?php
/**
 * Обработчик ошибок RELink
 * Централизованная обработка всех ошибок и исключений
 */

// Включение буферизации вывода
if (ob_get_level() == 0) {
    ob_start();
}

// Настройка обработки ошибок
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error.log');

/**
 * Безопасная очистка буфера
 */
function safeCleanBuffer() {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
}

/**
 * Безопасный редирект с очисткой буфера
 * Улучшенная версия для работы без дополнительных настроек сервера
 */
function safeRedirect($url, $code = 301) {
    safeCleanBuffer();
    
    // Если заголовки уже отправлены, используем JavaScript редирект
    if (headers_sent()) {
        if (php_sapi_name() !== 'cli') {
            echo '<script>window.location.href = ' . json_encode($url) . ';</script>';
            echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($url) . '"></noscript>';
        }
        exit;
    }
    
    // Стандартный HTTP редирект
    http_response_code($code);
    header('Location: ' . $url);
    exit;
}

/**
 * Обработчик фатальных ошибок
 */
function handleFatalError() {
    $error = error_get_last();
    if ($error !== NULL && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        safeCleanBuffer();
        
        // Детальное логирование
        $log_message = sprintf(
            "RELink Fatal Error [%d]: %s in %s:%d\nRequest: %s %s\nPOST: %s\nGET: %s",
            $error['type'],
            $error['message'],
            $error['file'],
            $error['line'],
            $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
            $_SERVER['REQUEST_URI'] ?? 'UNKNOWN',
            json_encode($_POST ?? []),
            json_encode($_GET ?? [])
        );
        error_log($log_message);
        
        http_response_code(500);
        showErrorPage('Внутренняя ошибка сервера', 'Произошла критическая ошибка. Пожалуйста, попробуйте позже.');
        exit;
    }
}

/**
 * Обработчик исключений
 */
function handleException($exception) {
    safeCleanBuffer();
    
    // Детальное логирование ошибки
    $log_message = sprintf(
        "RELink Exception: %s in %s:%d\nStack trace:\n%s\nRequest: %s %s\nPOST: %s\nGET: %s",
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine(),
        $exception->getTraceAsString(),
        $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
        $_SERVER['REQUEST_URI'] ?? 'UNKNOWN',
        json_encode($_POST ?? []),
        json_encode($_GET ?? [])
    );
    error_log($log_message);
    
    http_response_code(500);
    showErrorPage('Внутренняя ошибка сервера', 'Произошла ошибка при обработке запроса.');
    exit;
}

/**
 * Обработчик ошибок
 */
function handleError($errno, $errstr, $errfile, $errline) {
    // Игнорируем предупреждения и уведомления
    if (!(error_reporting() & $errno)) {
        return false;
    }
    
    // Логируем ошибку
    error_log("RELink Error [$errno]: $errstr in $errfile:$errline");
    
    // Для критических ошибок показываем страницу ошибки
    if (in_array($errno, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR])) {
        safeCleanBuffer();
        http_response_code(500);
        showErrorPage('Внутренняя ошибка сервера', 'Произошла критическая ошибка.');
        exit;
    }
    
    return true;
}

/**
 * Показать страницу ошибки
 */
function showErrorPage($title, $message) {
    // Проверяем, не отправлены ли уже заголовки
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }
    
    // Определяем SITE_URL безопасно
    if (defined('SITE_URL')) {
        $site_url = SITE_URL;
    } else {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $site_url = $protocol . '://' . $host;
    }
    ?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($title); ?> - RELink</title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 text-white min-h-screen flex items-center justify-center antialiased">
    <div class="text-center max-w-md mx-auto px-4">
        <div class="mb-8">
            <h1 class="text-3xl font-semibold text-white mb-2">RELink</h1>
        </div>
        
        <div class="w-20 h-20 bg-red-500/20 rounded-full flex items-center justify-center mx-auto mb-6">
            <svg class="w-10 h-10 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
            </svg>
        </div>
        
        <h2 class="text-2xl font-semibold text-white mb-3"><?php echo htmlspecialchars($title); ?></h2>
        <p class="text-gray-400 mb-8"><?php echo htmlspecialchars($message); ?></p>
        
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-8">
            <p class="text-sm text-gray-400 mb-3">Что можно сделать:</p>
            <ul class="text-sm text-gray-300 space-y-2 text-left">
                <li class="flex items-start">
                    <span class="mr-2">•</span>
                    Обновите страницу через несколько секунд
                </li>
                <li class="flex items-start">
                    <span class="mr-2">•</span>
                    Очистите cookies и попробуйте снова
                </li>
                <li class="flex items-start">
                    <span class="mr-2">•</span>
                    Обратитесь к администратору, если проблема сохраняется
                </li>
            </ul>
        </div>
        
        <div class="flex gap-3 justify-center">
            <a href="<?php echo htmlspecialchars($site_url); ?>/" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 px-6 rounded-xl transition">
                На главную
            </a>
            <button onclick="location.reload()" class="bg-gray-700 hover:bg-gray-600 text-white font-medium py-3 px-6 rounded-xl transition">
                Обновить
            </button>
        </div>
        
        <p class="text-sm text-gray-600 mt-6">
            Код ошибки: 500
        </p>
    </div>
</body>
</html>
    <?php
}

// Регистрация обработчиков
register_shutdown_function('handleFatalError');
set_exception_handler('handleException');
set_error_handler('handleError');


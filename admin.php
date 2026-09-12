<?php
// Подключение обработчика ошибок (самое первое!)
require_once 'error_handler.php';

// Запуск сессии ДО любого вывода
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once 'config.php';
require_once 'functions.php';

// Функция safeRedirect уже определена в error_handler.php

// Обработка выхода
if (isset($_GET['logout'])) {
    logoutAdmin();
    safeRedirect('admin.php');
}

// Обработка авторизации
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (loginAdmin($username, $password)) {
        safeRedirect('admin.php');
    } else {
        $error = 'Неверные логин или пароль';
    }
}

// Обработка действий с ссылками
if (checkAdminAuth()) {
    if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
        try {
            deleteLink($_GET['delete']);
            safeRedirect('admin.php');
        } catch (Exception $e) {
            error_log("RELink delete error: " . $e->getMessage());
            $error = 'Ошибка при удалении ссылки';
        }
    }
    
    if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
        try {
            toggleLinkStatus($_GET['toggle']);
            safeRedirect('admin.php');
        } catch (Exception $e) {
            error_log("RELink toggle error: " . $e->getMessage());
            $error = 'Ошибка при изменении статуса ссылки';
        }
    }
    
    // Обработка создания ссылки из админки
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_link'])) {
        try {
            $original_url = trim($_POST['original_url'] ?? '');
            $custom_alias = trim($_POST['custom_alias'] ?? '');
            $expiry_days = (int)($_POST['expiry_days'] ?? 30);
            $alias_length = (int)($_POST['alias_length'] ?? 6);
            $delay_seconds = (int)($_POST['delay_seconds'] ?? 0);
            
            // Валидация размера алиаса
            if ($alias_length < 3 || $alias_length > 20) {
                $error = 'Размер алиаса должен быть от 3 до 20 символов';
            } elseif ($delay_seconds < 0 || $delay_seconds > 300) {
                $error = 'Задержка должна быть от 0 до 300 секунд';
            } elseif (empty($original_url)) {
                $error = 'Пожалуйста, введите URL';
            } elseif (!filter_var($original_url, FILTER_VALIDATE_URL)) {
                $error = 'Пожалуйста, введите корректный URL';
            } else {
                $result = createShortLink($original_url, $custom_alias, $expiry_days, $alias_length, $delay_seconds);
                if ($result && isset($result['success']) && $result['success']) {
                    // Редирект после успешного создания ссылки
                    safeRedirect('admin.php?success=1');
                } else {
                    $error = $result['error'] ?? 'Неизвестная ошибка при создании ссылки';
                }
            }
        } catch (Exception $e) {
            error_log("RELink create link exception: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
            error_log("RELink create link stack trace: " . $e->getTraceAsString());
            $error = 'Ошибка при создании ссылки. Попробуйте позже.';
        } catch (Error $e) {
            error_log("RELink create link fatal error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
            $error = 'Критическая ошибка при создании ссылки.';
        }
    }
}

// Получение данных
$links = [];
$stats = [];
$success = null;

// Проверка успешного создания ссылки
if (isset($_GET['success'])) {
    $success = 'Ссылка успешно создана!';
}

if (checkAdminAuth()) {
    $links = getAllLinks();
    $stats = getStats();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель администратора - <?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?></title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <link rel="icon" type="image/png" href="favicon.png">
    
    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="Панель администратора - <?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?>">
    <meta property="og:description" content="Управление короткими ссылками и статистика сервиса <?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?>.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo SITE_URL; ?>/admin.php">
    <meta property="og:image" content="<?php echo SITE_URL; ?>/og-image.jpg">
    <meta property="og:site_name" content="<?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?>">
    
    <!-- Additional Meta Tags -->
    <meta name="description" content="Панель администратора для управления короткими ссылками <?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?>.">
    <meta name="robots" content="noindex, nofollow">
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
</head>
<body class="bg-gray-900 text-white min-h-screen antialiased">
    
    <div class="container mx-auto px-4 py-8 max-w-7xl">
        <!-- Header -->
        <header class="mb-8">
            <h1 class="text-3xl font-semibold text-white"><?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?></h1>
            <p class="text-gray-400 mt-1">Панель администратора</p>
        </header>

        <?php if (!checkAdminAuth()): ?>
            <!-- Форма авторизации -->
            <div class="max-w-md mx-auto bg-gray-800 border border-gray-700 rounded-2xl p-8 mt-16">
                <div class="text-center mb-8">
                    <h2 class="text-2xl font-semibold text-white">Вход</h2>
                    <p class="text-gray-400 text-sm mt-2">Введите данные для доступа</p>
                </div>
                
                <?php if (isset($error)): ?>
                    <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-xl mb-6">
                        <div class="flex items-center text-sm">
                            <svg class="w-5 h-5 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <?php echo htmlspecialchars($error); ?>
                        </div>
                    </div>
                <?php endif; ?>
                
                <form method="POST" class="space-y-5">
                    <div>
                        <label for="username" class="block text-sm font-medium text-gray-300 mb-2">
                            Имя пользователя
                        </label>
                        <input 
                            type="text" 
                            id="username" 
                            name="username" 
                            required
                            class="w-full px-4 py-3 bg-gray-700 border border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-white transition outline-none"
                        >
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-300 mb-2">
                            Пароль
                        </label>
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            required
                            class="w-full px-4 py-3 bg-gray-700 border border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-white transition outline-none"
                        >
                    </div>

                    <button 
                        type="submit"
                        name="login"
                        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-3.5 px-6 rounded-xl transition"
                    >
                        Войти
                    </button>
                </form>
                
                <div class="text-center mt-6">
                    <a href="index.php" class="text-blue-400 hover:text-blue-300 text-sm font-medium transition">
                        Вернуться на главную
                    </a>
                </div>
            </div>
        <?php else: ?>
            <!-- Административная панель -->
            <div class="mb-8 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                <div>
                    <h2 class="text-xl font-semibold text-white">Управление ссылками</h2>
                </div>
                <div class="flex gap-3">
                    <a href="index.php" class="bg-gray-800 hover:bg-gray-700 border border-gray-700 text-white px-4 py-2 rounded-xl transition text-sm font-medium">
                        Главная
                    </a>
                    <a href="admin.php?logout=1" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-xl transition text-sm font-medium">
                        Выйти
                    </a>
                </div>
            </div>

            <!-- Messages -->
            <?php if (isset($error)): ?>
                <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-xl mb-6">
                    <div class="flex items-center text-sm">
                        <svg class="w-5 h-5 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Статистика -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                    <p class="text-sm text-gray-400 mb-1">Всего ссылок</p>
                    <p class="text-3xl font-semibold text-white"><?php echo $stats['total_links']; ?></p>
                </div>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                    <p class="text-sm text-gray-400 mb-1">Всего переходов</p>
                    <p class="text-3xl font-semibold text-white"><?php echo $stats['total_clicks']; ?></p>
                </div>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                    <p class="text-sm text-gray-400 mb-1">Активных ссылок</p>
                    <p class="text-3xl font-semibold text-white"><?php echo $stats['active_links']; ?></p>
                </div>
            </div>

            <!-- Форма создания ссылки -->
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-8">
                <h3 class="text-lg font-semibold text-white mb-4">Создать новую ссылку</h3>
                
                <form method="POST" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div class="md:col-span-2">
                        <label for="original_url" class="block text-sm font-medium text-gray-300 mb-2">
                            Длинная ссылка *
                        </label>
                        <input 
                            type="url" 
                            id="original_url" 
                            name="original_url" 
                            required
                            placeholder="https://example.com/very-long-url"
                            class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent text-white placeholder-gray-400"
                        >
                    </div>

                    <div>
                        <label for="custom_alias" class="block text-sm font-medium text-gray-300 mb-2">
                            Алиас
                        </label>
                        <input 
                            type="text" 
                            id="custom_alias" 
                            name="custom_alias" 
                            placeholder="my-link"
                            pattern="[a-zA-Z0-9_-]+"
                            minlength="<?php echo MIN_ALIAS_LENGTH; ?>"
                            maxlength="<?php echo MAX_ALIAS_LENGTH; ?>"
                            class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent text-white placeholder-gray-400"
                        >
                        <div class="text-xs text-gray-400 mt-1">
                            От <?php echo MIN_ALIAS_LENGTH; ?> до <?php echo MAX_ALIAS_LENGTH; ?> символов
                        </div>
                    </div>

                    <div>
                        <label for="alias_length" class="block text-sm font-medium text-gray-300 mb-2">
                            Размер алиаса
                        </label>
                        <select 
                            id="alias_length" 
                            name="alias_length"
                            class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent text-white"
                        >
                            <option value="3">3 символа</option>
                            <option value="4">4 символа</option>
                            <option value="5">5 символов</option>
                            <option value="6" selected>6 символов</option>
                            <option value="8">8 символов</option>
                            <option value="10">10 символов</option>
                            <option value="12">12 символов</option>
                        </select>
                        <div class="text-xs text-gray-400 mt-1">
                            Для случайных кодов
                        </div>
                    </div>

                    <div>
                        <label for="expiry_days" class="block text-sm font-medium text-gray-300 mb-2">
                            Срок (дней)
                        </label>
                        <select 
                            id="expiry_days" 
                            name="expiry_days"
                            class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent text-white"
                        >
                            <option value="1">1 день</option>
                            <option value="7">7 дней</option>
                            <option value="30" selected>30 дней</option>
                            <option value="90">90 дней</option>
                            <option value="365">1 год</option>
                            <option value="0">Без срока</option>
                        </select>
                    </div>

                    <div>
                        <label for="delay_seconds" class="block text-sm font-medium text-gray-300 mb-2">
                            Задержка (секунд)
                        </label>
                        <select 
                            id="delay_seconds" 
                            name="delay_seconds"
                            class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent text-white"
                        >
                            <option value="0" selected>Без задержки</option>
                            <option value="3">3 секунды</option>
                            <option value="5">5 секунд</option>
                            <option value="10">10 секунд</option>
                            <option value="15">15 секунд</option>
                            <option value="30">30 секунд</option>
                            <option value="60">1 минута</option>
                        </select>
                        <div class="text-xs text-gray-400 mt-1">
                            Красивая страница ожидания
                        </div>
                    </div>

                    <div class="md:col-span-5">
                        <button 
                            type="submit"
                            name="create_link"
                            class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 px-6 rounded-xl transition"
                        >
                            Создать ссылку
                        </button>
                    </div>
                </form>
            </div>

            <!-- Таблица ссылок -->
            <div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-700">
                    <h3 class="text-lg font-semibold text-white">Все ссылки</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-750">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Короткая ссылка</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Оригинальная ссылка</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Переходы</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Истекает</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Задержка</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Статус</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Действия</th>
                            </tr>
                        </thead>
                        <tbody class="bg-gray-800 divide-y divide-gray-700">
                            <?php foreach ($links as $link): ?>
                                <tr class="hover:bg-gray-750 transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <button 
                                            onclick="copyShortLink('<?php echo htmlspecialchars(SITE_URL . '/' . $link['short_code']); ?>', '<?php echo htmlspecialchars($link['short_code']); ?>')"
                                            class="text-blue-400 hover:text-blue-300 font-mono cursor-pointer hover:underline"
                                            title="Кликните, чтобы скопировать ссылку">
                                            <?php echo $link['short_code']; ?>
                                        </button>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php
                                        $original_url = $link['original_url'];
                                        // Убираем https:// или http://
                                        $display_url = preg_replace('/^https?:\/\//', '', $original_url);
                                        // Если больше 25 символов, обрезаем
                                        if (mb_strlen($display_url) > 25) {
                                            $short_url = mb_substr($display_url, 0, 25) . '...';
                                        } else {
                                            $short_url = $display_url;
                                        }
                                        ?>
                                        <button 
                                            onclick="copyOriginalLink('<?php echo htmlspecialchars($original_url); ?>')"
                                            class="text-left w-full max-w-xs truncate text-gray-300 hover:text-blue-300 cursor-pointer"
                                            title="<?php echo htmlspecialchars($original_url); ?>">
                                            <?php echo htmlspecialchars($short_url); ?>
                                        </button>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-center">
                                        <span class="bg-green-500/20 text-green-400 text-xs font-medium px-2.5 py-0.5 rounded border border-green-500/30">
                                            <?php echo $link['clicks']; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-300">
                                        <?php 
                                        if ($link['expires_at']) {
                                            $expires = new DateTime($link['expires_at']);
                                            $now = new DateTime();
                                            $diff = $now->diff($expires);
                                            
                                            if ($diff->invert) {
                                                echo '<span class="text-red-400">Истекла</span>';
                                            } else {
                                                $relative = '';
                                                if ($diff->y > 0) {
                                                    $relative = 'через ' . $diff->y . ' ' . ($diff->y == 1 ? 'год' : ($diff->y < 5 ? 'года' : 'лет'));
                                                } elseif ($diff->m > 0) {
                                                    $relative = 'через ' . $diff->m . ' ' . ($diff->m == 1 ? 'месяц' : ($diff->m < 5 ? 'месяца' : 'месяцев'));
                                                } elseif ($diff->d > 0) {
                                                    $relative = 'через ' . $diff->d . ' ' . ($diff->d == 1 ? 'день' : ($diff->d < 5 ? 'дня' : 'дней'));
                                                } elseif ($diff->h > 0) {
                                                    $relative = 'через ' . $diff->h . ' ' . ($diff->h == 1 ? 'час' : ($diff->h < 5 ? 'часа' : 'часов'));
                                                } else {
                                                    $relative = 'менее часа';
                                                }
                                                echo $relative;
                                            }
                                        } else {
                                            echo '<span class="text-gray-500">Без срока</span>';
                                        }
                                        ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-300">
                                        <?php 
                                        if ($link['delay_seconds'] > 0) {
                                            echo $link['delay_seconds'] . ' сек';
                                        } else {
                                            echo 'Нет';
                                        }
                                        ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php if ($link['is_active']): ?>
                                            <span class="bg-green-500/20 text-green-400 text-xs font-medium px-2.5 py-0.5 rounded border border-green-500/30">Активна</span>
                                        <?php else: ?>
                                            <span class="bg-red-500/20 text-red-400 text-xs font-medium px-2.5 py-0.5 rounded border border-red-500/30">Неактивна</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center space-x-2">
                                            <button 
                                                onclick="showQR('<?php echo htmlspecialchars($link['short_code']); ?>', '<?php echo htmlspecialchars(SITE_URL . '/' . $link['short_code']); ?>')"
                                                class="text-blue-400 hover:text-blue-300 transition p-1.5 rounded hover:bg-blue-500/10"
                                                title="Показать QR-код">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
                                                </svg>
                                            </button>
                                            <a href="admin.php?toggle=<?php echo $link['id']; ?>" 
                                               class="text-yellow-400 hover:text-yellow-300 transition p-1.5 rounded hover:bg-yellow-500/10"
                                               title="<?php echo $link['is_active'] ? 'Отключить' : 'Включить'; ?>">
                                                <?php if ($link['is_active']): ?>
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path>
                                                    </svg>
                                                <?php else: ?>
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                    </svg>
                                                <?php endif; ?>
                                            </a>
                                            <a href="admin.php?delete=<?php echo $link['id']; ?>" 
                                               onclick="return confirm('Вы уверены, что хотите удалить эту ссылку?')"
                                               class="text-red-400 hover:text-red-300 transition p-1.5 rounded hover:bg-red-500/10"
                                               title="Удалить">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                </svg>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- QR Modal -->
    <div id="qrModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden z-50 flex items-center justify-center">
        <div class="bg-gray-800/90 backdrop-blur-xl rounded-2xl p-8 max-w-md mx-4 relative border border-gray-700 shadow-2xl">
            <!-- Close Button -->
            <button onclick="closeQR()" class="absolute top-4 right-4 text-gray-400 hover:text-white transition">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
            
            <!-- QR Content -->
            <div class="text-center">
                <h3 class="text-2xl font-bold text-blue-300 mb-4">QR-код ссылки</h3>
                <div class="mb-4">
                    <div class="text-sm text-gray-400 mb-2">Короткая ссылка:</div>
                    <div class="flex items-center justify-center space-x-2">
                        <div id="qrShortLink" class="text-blue-400 font-mono text-lg break-all"></div>
                        <button onclick="copyQRShortLink()" class="text-blue-400 hover:text-blue-300 ml-2" title="Копировать ссылку">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="mb-6 bg-white p-4 rounded-lg inline-block">
                    <img id="qrImage" src="" alt="QR-код" class="mx-auto">
                </div>
                <div class="flex space-x-4">
                    <button onclick="downloadQR()" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-4 py-3 rounded-lg transition duration-200 font-medium inline-flex items-center justify-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                        </svg>
                        Скачать QR
                    </button>
                    <button onclick="closeQR()" class="flex-1 bg-gray-600 hover:bg-gray-700 text-white px-4 py-3 rounded-lg transition duration-200 font-medium">
                        Закрыть
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentQRUrl = '';
        
        function copyShortLink(fullUrl, shortCode) {
            try {
                // Копируем ссылку в буфер обмена
                navigator.clipboard.writeText(fullUrl).then(function() {
                    // Показываем уведомление об успешном копировании
                    showNotification('Ссылка скопирована: ' + shortCode, 'success');
                }).catch(function(err) {
                    // Fallback для старых браузеров
                    const textArea = document.createElement('textarea');
                    textArea.value = fullUrl;
                    document.body.appendChild(textArea);
                    textArea.select();
                    document.execCommand('copy');
                    document.body.removeChild(textArea);
                    showNotification('Ссылка скопирована: ' + shortCode, 'success');
                });
            } catch (error) {
                console.error('Ошибка при копировании:', error);
                showNotification('Ошибка при копировании ссылки', 'error');
            }
        }
        
        function copyOriginalLink(originalUrl) {
            try {
                // Копируем оригинальную ссылку в буфер обмена
                navigator.clipboard.writeText(originalUrl).then(function() {
                    // Показываем уведомление об успешном копировании
                    showNotification('Оригинальная ссылка скопирована', 'success');
                }).catch(function(err) {
                    // Fallback для старых браузеров
                    const textArea = document.createElement('textarea');
                    textArea.value = originalUrl;
                    document.body.appendChild(textArea);
                    textArea.select();
                    document.execCommand('copy');
                    document.body.removeChild(textArea);
                    showNotification('Оригинальная ссылка скопирована', 'success');
                });
            } catch (error) {
                console.error('Ошибка при копировании:', error);
                showNotification('Ошибка при копировании ссылки', 'error');
            }
        }
        
        function showNotification(message, type) {
            // Создаем уведомление
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 z-50 px-6 py-3 rounded-lg text-white font-medium transition-all duration-300 ${
                type === 'success' ? 'bg-green-600' : 'bg-red-600'
            }`;
            notification.textContent = message;
            
            // Добавляем в DOM
            document.body.appendChild(notification);
            
            // Удаляем через 3 секунды
            setTimeout(() => {
                notification.style.opacity = '0';
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 300);
            }, 3000);
        }
        
        function generateRoundedQRCode(url, size = 400) {
            return new Promise((resolve, reject) => {
                const tempCanvas = document.createElement('canvas');
                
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
                    
                    const tempCtx = tempCanvas.getContext('2d');
                    const imageData = tempCtx.getImageData(0, 0, tempCanvas.width, tempCanvas.height);
                    const data = imageData.data;
                    const width = tempCanvas.width;
                    const height = tempCanvas.height;
                    
                    const roundedCanvas = document.createElement('canvas');
                    roundedCanvas.width = width;
                    roundedCanvas.height = height;
                    const roundedCtx = roundedCanvas.getContext('2d');
                    
                    roundedCtx.imageSmoothingEnabled = true;
                    roundedCtx.imageSmoothingQuality = 'high';
                    
                    roundedCtx.fillStyle = '#FFFFFF';
                    roundedCtx.fillRect(0, 0, width, height);
                    
                    const qrSize = 25 + (size > 300 ? 10 : 0);
                    const moduleSize = Math.floor(width / qrSize);
                    const radius = Math.max(2, moduleSize * 0.35);
                    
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
                    
                    roundedCtx.fillStyle = '#000000';
                    for (let y = 0; y < height; y += moduleSize) {
                        for (let x = 0; x < width; x += moduleSize) {
                            const centerX = Math.min(x + Math.floor(moduleSize / 2), width - 1);
                            const centerY = Math.min(y + Math.floor(moduleSize / 2), height - 1);
                            const pixelIndex = (centerY * width + centerX) * 4;
                            const r = data[pixelIndex];
                            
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
        
        function showQR(shortCode, fullUrl) {
            try {
                currentQRUrl = fullUrl;
                document.getElementById('qrShortLink').textContent = shortCode;
                
                const qrImage = document.getElementById('qrImage');
                qrImage.style.opacity = '0.5';
                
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
            } catch (error) {
                console.error('Ошибка при открытии QR:', error);
                alert('Ошибка при открытии QR-кода');
            }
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
        
        function copyQRShortLink() {
            if (currentQRUrl) {
                copyShortLink(currentQRUrl, document.getElementById('qrShortLink').textContent);
            }
        }
        
        function closeQR() {
            document.getElementById('qrModal').classList.add('hidden');
        }
        
        function downloadQR() {
            try {
                if (currentQRUrl) {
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
            } catch (error) {
                console.error('Ошибка при скачивании QR:', error);
                alert('Ошибка при скачивании QR-кода');
            }
        }
        
        // Закрытие модального окна при клике вне его
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('qrModal');
            if (modal) {
                modal.addEventListener('click', function(e) {
                    if (e.target === this) {
                        closeQR();
                    }
                });
            }
        });
        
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
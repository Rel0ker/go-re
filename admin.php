<?php
// Подключение обработчика ошибок (самое первое!)
require_once 'error_handler.php';

// Запуск сессии ДО любого вывода
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once 'config.php';
require_once 'functions.php';

handleOgMetaAjax();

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
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_links') {
        header('Content-Type: application/json; charset=utf-8');
        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        try {
            $deleted = deleteLinks($ids);
            echo json_encode([
                'success' => true,
                'deleted' => $deleted,
                'stats' => getStats(),
            ], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            error_log("RELink ajax delete error: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Не удалось удалить ссылки'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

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
                $error = 'Пожалуйста, введите ссылку';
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

$analytics = [
    'timeseries' => ['labels' => [], 'values' => []],
    'countries' => [],
    'referrers' => [],
];
if (checkAdminAuth()) {
    $links = getAllLinks();
    $stats = getStats();
    $analytics = getClickAnalytics(null, 14);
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
    <meta property="og:url" content="<?php echo htmlspecialchars(PUBLIC_BASE_URL); ?>/admin.php">
    <meta property="og:image" content="<?php echo htmlspecialchars(PUBLIC_BASE_URL); ?>/og-image.jpg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:site_name" content="<?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?>">
    
    <!-- Additional Meta Tags -->
    <meta name="description" content="Панель администратора для управления короткими ссылками <?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?>.">
    <meta name="robots" content="noindex, nofollow">
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <style>
        .admin-check-wrap {
            position: relative;
            display: inline-flex;
            width: 20px;
            height: 20px;
            cursor: pointer;
            vertical-align: middle;
        }
        .admin-check {
            position: absolute;
            inset: 0;
            opacity: 0;
            margin: 0;
            cursor: pointer;
        }
        .admin-check-ui {
            width: 20px;
            height: 20px;
            border-radius: 6px;
            border: 1.5px solid #6b7280;
            background: #111827;
            box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.35);
            display: grid;
            place-items: center;
            transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
            pointer-events: none;
        }
        .admin-check-wrap:hover .admin-check-ui {
            border-color: #93c5fd;
        }
        .admin-check:focus-visible + .admin-check-ui {
            outline: 2px solid #3b82f6;
            outline-offset: 2px;
        }
        .admin-check:checked + .admin-check-ui {
            background: #2563eb;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.28);
        }
        .admin-check:checked + .admin-check-ui::after {
            content: '';
            width: 10px;
            height: 6px;
            margin-top: -2px;
            border-left: 2px solid #fff;
            border-bottom: 2px solid #fff;
            transform: rotate(-45deg);
        }
        .admin-check:indeterminate + .admin-check-ui {
            background: #2563eb;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.28);
        }
        .admin-check:indeterminate + .admin-check-ui::after {
            content: '';
            width: 8px;
            height: 2px;
            background: #fff;
            border-radius: 1px;
        }
        .link-row {
            cursor: pointer;
        }
        .link-row.is-selected {
            background: rgba(37, 99, 235, 0.16) !important;
        }
        .link-row.is-selected:hover {
            background: rgba(37, 99, 235, 0.22) !important;
        }
        .links-table.is-selecting,
        .links-table.is-selecting * {
            user-select: none !important;
        }
    </style>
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
                    <a href="stats.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-xl transition text-sm font-medium">
                        Аналитика
                    </a>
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
            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4 mb-8">
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                    <p class="text-sm text-gray-400 mb-1">Всего ссылок</p>
                    <p id="statTotalLinks" class="text-3xl font-semibold text-white"><?php echo (int)$stats['total_links']; ?></p>
                </div>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                    <p class="text-sm text-gray-400 mb-1">Всего переходов</p>
                    <p id="statTotalClicks" class="text-3xl font-semibold text-white"><?php echo (int)$stats['total_clicks']; ?></p>
                </div>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                    <p class="text-sm text-gray-400 mb-1">Активных</p>
                    <p id="statActiveLinks" class="text-3xl font-semibold text-white"><?php echo (int)$stats['active_links']; ?></p>
                </div>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                    <p class="text-sm text-gray-400 mb-1">Уникальные IP</p>
                    <p id="statUnique" class="text-3xl font-semibold text-white"><?php echo (int)($stats['unique_visitors'] ?? 0); ?></p>
                </div>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                    <p class="text-sm text-gray-400 mb-1">Сегодня</p>
                    <p id="statToday" class="text-3xl font-semibold text-white"><?php echo (int)($stats['clicks_today'] ?? 0); ?></p>
                </div>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
                    <p class="text-sm text-gray-400 mb-1">За 7 дней</p>
                    <p id="statWeek" class="text-3xl font-semibold text-white"><?php echo (int)($stats['clicks_week'] ?? 0); ?></p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <div class="lg:col-span-2 bg-gray-800 border border-gray-700 rounded-2xl p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-semibold">Переходы за 14 дней</h3>
                        <a href="stats.php" class="text-sm text-blue-400 hover:text-blue-300">Подробнее</a>
                    </div>
                    <div class="h-56">
                        <canvas id="adminClicksChart"></canvas>
                    </div>
                </div>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                    <h3 class="text-lg font-semibold mb-4">Откуда приходят</h3>
                    <div class="space-y-3">
                        <?php if (empty($analytics['referrers'])): ?>
                            <p class="text-gray-500 text-sm">Пока нет источников переходов</p>
                        <?php endif; ?>
                        <?php foreach (array_slice($analytics['referrers'], 0, 6) as $ref): ?>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-300"><?php echo htmlspecialchars($ref['referer_source']); ?></span>
                                <span class="text-gray-400"><?php echo (int)$ref['cnt']; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($analytics['countries'])): ?>
                        <h4 class="text-sm font-semibold mt-6 mb-3 text-gray-300">Страны</h4>
                        <div class="space-y-2">
                            <?php foreach (array_slice(array_values(array_filter($analytics['countries'], function ($c) {
                                return strtoupper((string)($c['country_code'] ?? '')) !== 'UA';
                            })), 0, 5) as $country): ?>
                                <div class="flex justify-between text-sm">
                                    <span><?php echo $country['flag']; ?> <?php echo htmlspecialchars($country['country']); ?></span>
                                    <span class="text-gray-400"><?php echo (int)$country['cnt']; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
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
                            type="text"
                            inputmode="url"
                            autocomplete="url"
                            id="original_url" 
                            name="original_url" 
                            required
                            placeholder="t.me/durov, apple.com или tg://"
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
                            placeholder="tg/me"
                            pattern="[a-zA-Z0-9][a-zA-Z0-9_./-]*"
                            minlength="<?php echo MIN_ALIAS_LENGTH; ?>"
                            maxlength="<?php echo MAX_ALIAS_LENGTH; ?>"
                            class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent text-white placeholder-gray-400"
                        >
                        <div class="text-xs text-gray-400 mt-1">
                            Можно tg/me, tg-me, tg_me · <?php echo MIN_ALIAS_LENGTH; ?>–<?php echo MAX_ALIAS_LENGTH; ?> символов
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
                <div class="px-6 py-4 border-b border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <h3 class="text-lg font-semibold text-white">Все ссылки</h3>
                    <div id="bulkBar" class="hidden items-center gap-3">
                        <span id="bulkCount" class="text-sm text-gray-300">Выбрано: 0</span>
                        <button type="button" id="bulkDeleteBtn" class="bg-red-600 hover:bg-red-700 text-white text-sm font-medium px-4 py-2 rounded-xl transition">
                            Удалить выбранные
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table id="linksTable" class="links-table w-full">
                        <thead class="bg-gray-750">
                            <tr>
                                <th class="px-4 py-3 w-12">
                                    <label class="admin-check-wrap" title="Выбрать все">
                                        <input type="checkbox" id="selectAllLinks" class="admin-check">
                                        <span class="admin-check-ui"></span>
                                    </label>
                                </th>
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
                                <tr class="link-row hover:bg-gray-750 transition-colors" data-link-id="<?php echo (int)$link['id']; ?>">
                                    <td class="px-4 py-4">
                                        <label class="admin-check-wrap">
                                            <input type="checkbox" class="admin-check row-link-check" value="<?php echo (int)$link['id']; ?>">
                                            <span class="admin-check-ui"></span>
                                        </label>
                                    </td>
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
                                        $kindLabel = function_exists('hostedKindLabel') ? hostedKindLabel($link['kind'] ?? 'url') : '';
                                        if (($link['kind'] ?? 'url') !== 'url' && $kindLabel) {
                                            $original_url = $kindLabel . ' · ' . ($link['page_title'] ?? $link['short_code']);
                                        }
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
                                        <a href="stats.php?id=<?php echo (int)$link['id']; ?>" class="bg-green-500/20 text-green-400 text-xs font-medium px-2.5 py-0.5 rounded border border-green-500/30 hover:bg-green-500/30" title="Открыть статистику">
                                            <?php echo (int)$link['clicks']; ?>
                                        </a>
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
                                            <a href="stats.php?id=<?php echo (int)$link['id']; ?>"
                                               class="text-emerald-400 hover:text-emerald-300 transition p-1.5 rounded hover:bg-emerald-500/10"
                                               title="Статистика переходов">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                                                </svg>
                                            </a>
                                            <button 
                                                onclick="showQR('<?php echo htmlspecialchars($link['short_code']); ?>', '<?php echo htmlspecialchars(SITE_URL . '/' . $link['short_code']); ?>')"
                                                class="text-blue-400 hover:text-blue-300 transition p-1.5 rounded hover:bg-blue-500/10"
                                                title="Настроить QR-код">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
                                                </svg>
                                            </button>
                                            <button
                                                type="button"
                                                onclick="showOgEditor('<?php echo htmlspecialchars($link['short_code'], ENT_QUOTES); ?>')"
                                                class="text-fuchsia-400 hover:text-fuchsia-300 transition p-1.5 rounded hover:bg-fuchsia-500/10"
                                                title="Оформить превью в Telegram">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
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
                                            <button
                                                type="button"
                                                data-delete-id="<?php echo (int)$link['id']; ?>"
                                                data-delete-code="<?php echo htmlspecialchars($link['short_code'], ENT_QUOTES); ?>"
                                                onclick="askDelete(this)"
                                                class="delete-trigger text-red-400 hover:text-red-300 transition p-1.5 rounded hover:bg-red-500/10"
                                                title="Удалить">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr id="emptyLinksRow" class="<?php echo empty($links) ? '' : 'hidden'; ?>">
                                <td colspan="8" class="px-6 py-10 text-center text-gray-400">Ссылок пока нет</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if (checkAdminAuth()): ?>
    <?php require_once __DIR__ . '/includes/qr-editor.php'; ?>
    <?php require_once __DIR__ . '/includes/og-editor.php'; ?>
    <div id="deletePopover" class="hidden fixed z-[80] w-72 bg-gray-800 border border-gray-600 rounded-xl shadow-2xl p-4" role="dialog" aria-modal="true">
        <p id="deletePopoverTitle" class="text-sm text-white font-medium mb-1">Удалить ссылку <span id="deletePopoverCode" class="font-mono text-red-300"></span>?</p>
        <p class="text-xs text-gray-400 mb-4">Статистика переходов тоже будет удалена. Enter — подтвердить, Esc — отмена.</p>
        <div class="flex gap-2">
            <button type="button" id="deletePopoverCancel" class="flex-1 bg-gray-700 hover:bg-gray-600 text-white text-sm py-2 rounded-lg transition">Отмена</button>
            <button type="button" id="deletePopoverConfirm" class="flex-1 bg-red-600 hover:bg-red-700 text-white text-sm py-2 rounded-lg transition font-medium">Удалить</button>
        </div>
    </div>
    <?php endif; ?>

    <script>
        let pendingDeleteIds = [];
        let pendingDeleteBtn = null;
        let deleteInFlight = false;

        function getSelectedIds() {
            return Array.from(document.querySelectorAll('.row-link-check:checked')).map(function (el) {
                return el.value;
            });
        }

        function getLinkRows() {
            return Array.from(document.querySelectorAll('.link-row'));
        }

        function setRowChecked(row, checked) {
            const box = row && row.querySelector('.row-link-check');
            if (box) box.checked = !!checked;
        }

        function updateBulkBar() {
            const ids = getSelectedIds();
            const bar = document.getElementById('bulkBar');
            const count = document.getElementById('bulkCount');
            const selectAll = document.getElementById('selectAllLinks');
            const checks = document.querySelectorAll('.row-link-check');
            if (bar) {
                bar.classList.toggle('hidden', ids.length === 0);
                bar.classList.toggle('flex', ids.length > 0);
            }
            if (count) count.textContent = 'Выбрано: ' + ids.length;
            if (selectAll) {
                selectAll.checked = checks.length > 0 && ids.length === checks.length;
                selectAll.indeterminate = ids.length > 0 && ids.length < checks.length;
            }
            getLinkRows().forEach(function (row) {
                const box = row.querySelector('.row-link-check');
                row.classList.toggle('is-selected', !!(box && box.checked));
            });
        }

        function applyRowRange(fromRow, toRow, additive, snapshot) {
            const rows = getLinkRows();
            const a = rows.indexOf(fromRow);
            const b = rows.indexOf(toRow);
            if (a < 0 || b < 0) return;
            const lo = Math.min(a, b);
            const hi = Math.max(a, b);
            rows.forEach(function (row, i) {
                const box = row.querySelector('.row-link-check');
                if (!box) return;
                const inRange = i >= lo && i <= hi;
                box.checked = additive ? (snapshot.has(box.value) || inRange) : inRange;
            });
        }

        function isRowControl(el) {
            return !!(el && el.closest('a, button, input, label, textarea, select, #deletePopover'));
        }

        function isRowAction(el) {
            return !!(el && el.closest('.admin-check-wrap, .delete-trigger, #deletePopover, a[href*="toggle="], a[href*="stats.php"], button[title="Настроить QR-код"]'));
        }

        function closeDeletePopover() {
            if (deleteInFlight) return;
            const pop = document.getElementById('deletePopover');
            if (pop) pop.classList.add('hidden');
            pendingDeleteIds = [];
            pendingDeleteBtn = null;
        }

        function positionDeletePopover(anchor) {
            const pop = document.getElementById('deletePopover');
            if (!pop || !anchor) return;
            pop.classList.remove('hidden');
            const rect = anchor.getBoundingClientRect();
            const width = pop.offsetWidth;
            const height = pop.offsetHeight;
            let left = rect.right - width;
            let top = rect.bottom + 8;
            if (left < 12) left = 12;
            if (left + width > window.innerWidth - 12) left = window.innerWidth - width - 12;
            if (top + height > window.innerHeight - 12) {
                top = rect.top - height - 8;
            }
            pop.style.left = left + 'px';
            pop.style.top = Math.max(12, top) + 'px';
            document.getElementById('deletePopoverConfirm').focus();
        }

        function setDeletePopoverText(ids, code) {
            const title = document.getElementById('deletePopoverTitle');
            if (!title) return;
            title.textContent = '';
            if (ids.length > 1) {
                title.appendChild(document.createTextNode('Удалить выбранные ссылки ('));
                const n = document.createElement('span');
                n.className = 'text-red-300';
                n.textContent = String(ids.length);
                title.appendChild(n);
                title.appendChild(document.createTextNode(')?'));
            } else {
                title.appendChild(document.createTextNode('Удалить ссылку '));
                const c = document.createElement('span');
                c.className = 'font-mono text-red-300';
                c.textContent = code || '';
                title.appendChild(c);
                title.appendChild(document.createTextNode('?'));
            }
        }

        function askDelete(btn) {
            const pop = document.getElementById('deletePopover');
            if (!pop || deleteInFlight) return;
            pendingDeleteIds = [btn.dataset.deleteId];
            pendingDeleteBtn = btn;
            setDeletePopoverText(pendingDeleteIds, btn.dataset.deleteCode || '');
            positionDeletePopover(btn);
        }

        function askBulkDelete() {
            const ids = getSelectedIds();
            if (!ids.length || deleteInFlight) return;
            pendingDeleteIds = ids;
            pendingDeleteBtn = document.getElementById('bulkDeleteBtn');
            setDeletePopoverText(ids, '');
            positionDeletePopover(pendingDeleteBtn);
        }

        function applyStats(stats) {
            if (!stats) return;
            const map = {
                statTotalLinks: stats.total_links,
                statTotalClicks: stats.total_clicks,
                statActiveLinks: stats.active_links,
                statUnique: stats.unique_visitors,
                statToday: stats.clicks_today,
                statWeek: stats.clicks_week
            };
            Object.keys(map).forEach(function (id) {
                const el = document.getElementById(id);
                if (el && map[id] != null) el.textContent = String(map[id]);
            });
        }

        function removeDeletedRows(ids) {
            ids.forEach(function (id) {
                const row = document.querySelector('.link-row[data-link-id="' + id + '"]');
                if (row) row.remove();
            });
            const emptyRow = document.getElementById('emptyLinksRow');
            if (emptyRow && !document.querySelector('.link-row')) {
                emptyRow.classList.remove('hidden');
            }
            const selectAll = document.getElementById('selectAllLinks');
            if (selectAll) {
                selectAll.checked = false;
                selectAll.indeterminate = false;
            }
            updateBulkBar();
        }

        function confirmDelete() {
            if (!pendingDeleteIds.length || deleteInFlight) return;
            const ids = pendingDeleteIds.slice();
            const confirmBtn = document.getElementById('deletePopoverConfirm');
            deleteInFlight = true;
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmBtn.textContent = 'Удаление…';
            }

            const body = new FormData();
            body.append('action', 'delete_links');
            ids.forEach(function (id) {
                body.append('ids[]', id);
            });

            fetch('admin.php', {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (!data || !data.success) {
                        throw new Error((data && data.error) || 'Не удалось удалить');
                    }
                    const pop = document.getElementById('deletePopover');
                    if (pop) pop.classList.add('hidden');
                    pendingDeleteIds = [];
                    pendingDeleteBtn = null;
                    removeDeletedRows(ids);
                    applyStats(data.stats);
                    const n = data.deleted != null ? data.deleted : ids.length;
                    showNotification(n === 1 ? 'Ссылка удалена' : 'Удалено ссылок: ' + n, 'success');
                })
                .catch(function () {
                    showNotification('Ошибка при удалении ссылок', 'error');
                })
                .finally(function () {
                    deleteInFlight = false;
                    if (confirmBtn) {
                        confirmBtn.disabled = false;
                        confirmBtn.textContent = 'Удалить';
                    }
                });
        }

        (function initDeletePopover() {
            const pop = document.getElementById('deletePopover');
            if (!pop) return;
            document.getElementById('deletePopoverConfirm').addEventListener('click', confirmDelete);
            document.getElementById('deletePopoverCancel').addEventListener('click', closeDeletePopover);
            const bulkBtn = document.getElementById('bulkDeleteBtn');
            if (bulkBtn) bulkBtn.addEventListener('click', askBulkDelete);
            const selectAll = document.getElementById('selectAllLinks');
            if (selectAll) {
                selectAll.addEventListener('change', function () {
                    document.querySelectorAll('.row-link-check').forEach(function (el) {
                        el.checked = selectAll.checked;
                    });
                    updateBulkBar();
                });
            }
            document.addEventListener('change', function (e) {
                if (e.target && e.target.classList.contains('row-link-check')) {
                    updateBulkBar();
                }
            });

            const table = document.getElementById('linksTable');
            let dragState = null;
            let lastAnchorRow = null;

            function rowFromEvent(e) {
                const el = (e.target && e.target.closest) ? e.target.closest('.link-row') : null;
                if (el) return el;
                const under = document.elementFromPoint(e.clientX, e.clientY);
                return under ? under.closest('.link-row') : null;
            }

            function finishDragSelect() {
                if (table) table.classList.remove('is-selecting');
                dragState = null;
                updateBulkBar();
            }

            if (table) {
                table.addEventListener('mousedown', function (e) {
                    if (e.button !== 0) return;
                    const row = e.target.closest('.link-row');
                    if (!row) return;
                    if (isRowAction(e.target)) return;

                    const additive = e.metaKey || e.ctrlKey;
                    const snapshot = new Set(getSelectedIds());
                    if (e.shiftKey && lastAnchorRow) {
                        applyRowRange(lastAnchorRow, row, additive, snapshot);
                        updateBulkBar();
                        e.preventDefault();
                        return;
                    }

                    dragState = {
                        startRow: row,
                        additive: additive,
                        snapshot: snapshot,
                        dragged: false,
                        fromControl: isRowControl(e.target)
                    };
                    lastAnchorRow = row;
                });

                document.addEventListener('mousemove', function (e) {
                    if (!dragState) return;
                    const row = rowFromEvent(e);
                    if (!row) return;
                    if (row !== dragState.startRow) dragState.dragged = true;
                    if (!dragState.dragged) return;
                    table.classList.add('is-selecting');
                    applyRowRange(dragState.startRow, row, dragState.additive, dragState.snapshot);
                    updateBulkBar();
                    if (window.getSelection) window.getSelection().removeAllRanges();
                    e.preventDefault();
                });

                document.addEventListener('mouseup', function () {
                    if (dragState) {
                        if (dragState.dragged) {
                            const swallow = function (ev) {
                                ev.preventDefault();
                                ev.stopPropagation();
                                document.removeEventListener('click', swallow, true);
                            };
                            document.addEventListener('click', swallow, true);
                        } else if (!dragState.fromControl) {
                            const box = dragState.startRow.querySelector('.row-link-check');
                            if (box) {
                                if (dragState.additive) {
                                    box.checked = !box.checked;
                                } else {
                                    const wasOnly = getSelectedIds().length === 1 && box.checked;
                                    getLinkRows().forEach(function (r) { setRowChecked(r, false); });
                                    box.checked = !wasOnly;
                                }
                            }
                        }
                        finishDragSelect();
                        return;
                    }

                    const sel = window.getSelection();
                    if (!sel || sel.isCollapsed) return;
                    const hit = getLinkRows().filter(function (row) {
                        return sel.containsNode(row, true);
                    });
                    if (hit.length < 2) return;
                    hit.forEach(function (row) { setRowChecked(row, true); });
                    updateBulkBar();
                });
            }
            document.addEventListener('keydown', function (e) {
                if (pop.classList.contains('hidden')) return;
                if (e.key === 'Enter') {
                    e.preventDefault();
                    confirmDelete();
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    closeDeletePopover();
                }
            });
            document.addEventListener('mousedown', function (e) {
                if (pop.classList.contains('hidden')) return;
                if (pop.contains(e.target) || (pendingDeleteBtn && pendingDeleteBtn.contains(e.target))) return;
                closeDeletePopover();
            });
            window.addEventListener('resize', closeDeletePopover);
            window.addEventListener('scroll', closeDeletePopover, true);
        })();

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
        
        const adminChartEl = document.getElementById('adminClicksChart');
        if (adminChartEl) {
            new Chart(adminChartEl, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode($analytics['timeseries']['labels'], JSON_UNESCAPED_UNICODE); ?>,
                    datasets: [{
                        label: 'Переходы',
                        data: <?php echo json_encode($analytics['timeseries']['values']); ?>,
                        borderColor: '#60a5fa',
                        backgroundColor: 'rgba(96,165,250,0.15)',
                        fill: true,
                        tension: 0.35,
                        pointRadius: 2,
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { grid: { color: 'rgba(255,255,255,0.06)' }, ticks: { color: '#9ca3af' } },
                        y: { beginAtZero: true, ticks: { precision: 0, color: '#9ca3af' }, grid: { color: 'rgba(255,255,255,0.06)' } }
                    }
                }
            });
        }
    </script>
</body>
</html>
<?php
// Вывод буфера, если он еще активен
if (ob_get_level() > 0) {
    @ob_end_flush();
}
?> 
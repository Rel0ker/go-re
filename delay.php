<?php
// Подключение обработчика ошибок (самое первое!)
require_once 'error_handler.php';

require_once 'config.php';
require_once 'functions.php';

// Получение короткого кода из URL
$short_code = $_GET['code'] ?? '';

if (empty($short_code)) {
    header('Location: index.php');
    exit;
}

// Получение информации о ссылке (клик уже учтён на index.php)
$link_info = getOriginalUrl($short_code, false);

if (!$link_info) {
    header('Location: index.php');
    exit;
}

$original_url = $link_info['url'];
$delay_seconds = $link_info['delay'];
$short_public_url = getPublicShortUrl($short_code);
$open_url = appOpenUrl($original_url);
$isAppTarget = isAppDestinationUrl($original_url);
$telegramFallback = telegramHttpsFallbackUrl($original_url);
if ($telegramFallback === '') {
    $telegramFallback = telegramHttpsFallbackUrl($open_url);
}
$meta = resolveShortLinkMeta($short_code, $original_url, $link_info, false, !$isAppTarget);

// Ботам — полноценное превью
if (isSocialCrawler()) {
    renderShortLinkPreviewPage($short_code, $original_url, $link_info);
}

if ($delay_seconds <= 0) {
    if ($isAppTarget) {
        renderAppHandoffPage($short_code, $original_url, $link_info);
    }
    header('Location: ' . $open_url);
    exit;
}

$appLabel = $isAppTarget ? destinationAppLabel($open_url) : '';
$targetJs = json_encode($open_url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php echo renderMetaTagsHtml($meta); ?>
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <link rel="icon" type="image/png" href="favicon.png">
    
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .progress-ring {
            transform: rotate(-90deg);
        }
        .progress-ring-circle {
            transition: stroke-dashoffset 0.35s;
            transform-origin: 50% 50%;
        }
    </style>
</head>
<body class="bg-gray-900 text-white min-h-screen flex items-center justify-center antialiased">
    <div class="text-center max-w-md mx-auto px-4">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-semibold text-white mb-2"><?php echo htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink'); ?></h1>
            <p class="text-sm text-gray-500"><?php echo htmlspecialchars(PUBLIC_DOMAIN); ?></p>
        </div>

        <!-- Main Card -->
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-8 mb-6">
            <!-- Progress Circle -->
            <div class="relative mb-8">
                <svg class="progress-ring w-36 h-36 mx-auto" viewBox="0 0 120 120">
                    <circle
                        class="progress-ring-circle"
                        stroke="currentColor"
                        stroke-width="4"
                        fill="transparent"
                        r="52"
                        cx="60"
                        cy="60"
                        style="stroke: #374151;"
                    />
                    <circle
                        id="progress-circle"
                        class="progress-ring-circle"
                        stroke="currentColor"
                        stroke-width="4"
                        fill="transparent"
                        r="52"
                        cx="60"
                        cy="60"
                        style="stroke: #3b82f6; stroke-dasharray: 326.726; stroke-dashoffset: 326.726;"
                    />
                </svg>
                <div class="absolute inset-0 flex items-center justify-center">
                    <div class="text-center">
                        <div id="countdown" class="text-4xl font-semibold text-white mb-1"><?php echo $delay_seconds; ?></div>
                        <div class="text-sm text-gray-400">секунд</div>
                    </div>
                </div>
            </div>

            <!-- Message -->
            <div class="mb-6">
                <?php if ($isAppTarget): ?>
                    <h2 class="text-xl font-semibold text-white mb-2">Переходим в другое приложение</h2>
                    <p class="text-gray-400 text-sm mb-3">
                        Откроется <?php echo htmlspecialchars($appLabel); ?>
                    </p>
                <?php else: ?>
                    <h2 class="text-xl font-semibold text-white mb-2"><?php echo htmlspecialchars($meta['title']); ?></h2>
                    <p class="text-gray-400 text-sm mb-3">
                        <?php echo htmlspecialchars($meta['description']); ?>
                    </p>
                <?php endif; ?>
                <p class="text-gray-500 text-xs">
                    Перенаправление через <span id="countdown-text" class="font-medium text-white"><?php echo $delay_seconds; ?></span> секунд
                </p>
            </div>

            <div class="mb-6">
                <a 
                    href="<?php echo htmlspecialchars($open_url); ?>" 
                    <?php echo $isAppTarget ? '' : 'target="_blank"'; ?>
                    class="inline-block w-full bg-blue-600 hover:bg-blue-700 text-white font-medium px-6 py-3 rounded-xl transition text-center"
                >
                    <?php echo $isAppTarget ? 'Открыть приложение' : 'Перейти сейчас'; ?>
                </a>
                <?php if ($telegramFallback !== ''): ?>
                    <a href="<?php echo htmlspecialchars($telegramFallback); ?>" class="mt-3 inline-flex w-full flex-col items-center justify-center border border-gray-600 hover:border-gray-400 text-gray-300 hover:text-white px-6 py-3 rounded-xl transition text-sm leading-snug">
                        <span>Не получилось открыть приложение?</span>
                        <span class="text-blue-400 font-medium mt-0.5">Перейди по оригинальной ссылке</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Info Card -->
        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 text-left space-y-3">
            <div>
                <p class="text-xs text-gray-400 mb-1">Короткая ссылка:</p>
                <p class="text-sm text-blue-400 break-all"><?php echo htmlspecialchars($short_public_url); ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-1">Целевая ссылка:</p>
                <p class="text-sm text-gray-300 break-all"><?php echo htmlspecialchars($original_url); ?></p>
            </div>
        </div>
    </div>

    <script>
        // Настройка счетчика
        let timeLeft = <?php echo $delay_seconds; ?>;
        const totalTime = <?php echo $delay_seconds; ?>;
        const progressCircle = document.getElementById('progress-circle');
        const countdown = document.getElementById('countdown');
        const countdownText = document.getElementById('countdown-text');
        
        // Настройка прогресс-круга
        const circumference = 2 * Math.PI * 52;
        progressCircle.style.strokeDasharray = circumference;
        
        function updateProgress() {
            const progress = (totalTime - timeLeft) / totalTime;
            const offset = circumference - (progress * circumference);
            progressCircle.style.strokeDashoffset = offset;
        }
        
        function updateCountdown() {
            countdown.textContent = timeLeft;
            countdownText.textContent = timeLeft;
            
            if (timeLeft <= 0) {
                window.location.href = <?php echo $targetJs; ?>;
                return;
            }
            
            timeLeft--;
            updateProgress();
            setTimeout(updateCountdown, 1000);
        }
        
        // Запуск счетчика
        updateCountdown();
    </script>
</body>
</html>
<?php
// Вывод буфера, если он еще активен
if (ob_get_level() > 0) {
    @ob_end_flush();
}
?> 
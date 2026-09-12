<?php
// Подключение обработчика ошибок (самое первое!)
require_once 'error_handler.php';

require_once 'config.php';
require_once 'functions.php';

// Получение короткого кода из URL
$short_code = $_GET['code'] ?? '';

if (empty($short_code)) {
    safeRedirect('index.php');
}

// Получение информации о ссылке
try {
    $db = getDbConnection();
    
    if ($db instanceof PDO) {
        $stmt = $db->prepare("SELECT * FROM links WHERE short_code = ?");
        $stmt->execute([$short_code]);
        $link = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        $stmt = $db->prepare("SELECT * FROM links WHERE short_code = ?");
        $stmt->bindValue(1, $short_code, SQLITE3_TEXT);
        $result = $stmt->execute();
        $link = $result->fetchArray(SQLITE3_ASSOC);
    }
    
    if (!$link) {
        safeRedirect('index.php');
    }
} catch (Exception $e) {
    error_log("RELink qr.php error: " . $e->getMessage());
    safeRedirect('index.php');
}

$short_url = SITE_URL . '/' . $link['short_code'];
$qr_url = generateQRCode($short_url);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR-код - RELink</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <link rel="icon" type="image/png" href="favicon.png">
    
    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="QR-код - RELink">
    <meta property="og:description" content="QR-код для короткой ссылки RELink">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo SITE_URL; ?>/qr.php?code=<?php echo htmlspecialchars($link['short_code']); ?>">
    <meta property="og:image" content="<?php echo SITE_URL; ?>/og-image.jpg">
    <meta property="og:site_name" content="RELink">
    
    <!-- Additional Meta Tags -->
    <meta name="description" content="QR-код для короткой ссылки RELink">
    <meta name="robots" content="noindex, nofollow">
    
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 text-white min-h-screen">
    <div class="container mx-auto px-4 py-8">
        <div class="max-w-md mx-auto bg-gray-800 rounded-lg p-8 shadow-xl text-center">
            <!-- Header -->
            <div class="flex items-center justify-center mb-6">
                <svg class="w-8 h-8 text-blue-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path>
                </svg>
                <h1 class="text-2xl font-bold text-blue-400">QR-код</h1>
            </div>

            <!-- QR Code -->
            <div class="mb-6">
                <img src="<?php echo $qr_url; ?>" alt="QR-код для <?php echo htmlspecialchars($link['short_code']); ?>" class="mx-auto border-2 border-gray-600 rounded-lg" style="max-width: 300px;">
            </div>

            <!-- Link Info -->
            <div class="mb-6 text-left">
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-300 mb-1">Короткая ссылка:</label>
                    <div class="bg-gray-700 p-3 rounded-lg">
                        <a href="<?php echo $short_url; ?>" target="_blank" class="text-blue-400 hover:text-blue-300 font-mono break-all">
                            <?php echo $short_url; ?>
                        </a>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-300 mb-1">Оригинальная ссылка:</label>
                    <div class="bg-gray-700 p-3 rounded-lg">
                        <a href="<?php echo htmlspecialchars($link['original_url']); ?>" target="_blank" class="text-blue-400 hover:text-blue-300 break-all">
                            <?php echo htmlspecialchars($link['original_url']); ?>
                        </a>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-300 mb-1">Переходы:</label>
                    <div class="bg-gray-700 p-3 rounded-lg">
                        <span class="text-green-400 font-bold"><?php echo $link['clicks']; ?></span>
                    </div>
                </div>

                <?php if ($link['expires_at']): ?>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-300 mb-1">Истекает:</label>
                    <div class="bg-gray-700 p-3 rounded-lg">
                        <span class="text-yellow-400"><?php echo date('d.m.Y H:i', strtotime($link['expires_at'])); ?></span>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Actions -->
            <div class="flex space-x-4">
                <a href="<?php echo $short_url; ?>" target="_blank" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-6 rounded-lg transition duration-200">
                    Перейти по ссылке
                </a>
                <a href="index.php" class="flex-1 bg-gray-600 hover:bg-gray-700 text-white font-bold py-3 px-6 rounded-lg transition duration-200">
                    На главную
                </a>
            </div>

            <!-- Download QR -->
            <div class="mt-6">
                <button onclick="downloadQR()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg transition duration-200">
                    Скачать QR-код
                </button>
            </div>
        </div>
    </div>

    <script>
        function downloadQR() {
            const params = new URLSearchParams({
                mode: 'qr',
                format: 'png',
                size: '1000x1000',
                margin: '4',
                ecc: 'M',
                color: '17-17-17',
                bgcolor: '255-255-255',
                data: '<?php echo htmlspecialchars($short_url, ENT_QUOTES); ?>'
            });
            const link = document.createElement('a');
            link.href = 'api.php?' + params.toString();
            link.download = 'qr-<?php echo htmlspecialchars($link['short_code'], ENT_QUOTES); ?>.png';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script>
        </div>
    </div>
</body>
</html>
<?php
// Вывод буфера, если он еще активен
if (ob_get_level() > 0) {
    @ob_end_flush();
}
?> 
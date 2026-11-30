<?php
require_once 'error_handler.php';
require_once 'config.php';
require_once 'functions.php';

$short_code = $_GET['code'] ?? '';

if (empty($short_code)) {
    safeRedirect('index.php');
}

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
$siteBrand = defined('SITE_BRAND') ? SITE_BRAND : 'RELink';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR-код - <?php echo htmlspecialchars($siteBrand); ?></title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <meta property="og:title" content="QR-код - <?php echo htmlspecialchars($siteBrand); ?>">
    <meta property="og:description" content="Настройка и скачивание QR-кода короткой ссылки">
    <meta property="og:type" content="website">
    <meta name="robots" content="noindex, nofollow">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 text-white min-h-screen antialiased">
    <div class="container mx-auto px-4 py-8 max-w-3xl">
        <div class="mb-6">
            <a href="index.php" class="text-sm text-gray-400 hover:text-white">← На главную</a>
            <h1 class="text-3xl font-semibold mt-3">QR-код ссылки</h1>
            <p class="text-gray-400 mt-1 font-mono break-all"><?php echo htmlspecialchars($short_url); ?></p>
        </div>

        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                <div>
                    <p class="text-gray-400 mb-1">Оригинал</p>
                    <a href="<?php echo htmlspecialchars($link['original_url']); ?>" class="text-blue-400 break-all" target="_blank">
                        <?php echo htmlspecialchars($link['original_url']); ?>
                    </a>
                </div>
                <div>
                    <p class="text-gray-400 mb-1">Переходы</p>
                    <p class="text-green-400 font-semibold"><?php echo (int)$link['clicks']; ?></p>
                </div>
                <div>
                    <p class="text-gray-400 mb-1">Срок</p>
                    <p><?php echo $link['expires_at'] ? htmlspecialchars(date('d.m.Y H:i', strtotime($link['expires_at']))) : 'Без срока'; ?></p>
                </div>
            </div>
        </div>

        <button
            onclick="RELinkQR.open('<?php echo htmlspecialchars($link['short_code'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($short_url, ENT_QUOTES); ?>')"
            class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-3.5 px-6 rounded-xl transition">
            Открыть редактор QR
        </button>
    </div>

    <?php require_once __DIR__ . '/includes/qr-editor.php'; ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            RELinkQR.open(
                <?php echo json_encode($link['short_code'], JSON_UNESCAPED_UNICODE); ?>,
                <?php echo json_encode($short_url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>
            );
        });
    </script>
</body>
</html>
<?php
if (ob_get_level() > 0) {
    @ob_end_flush();
}
?>

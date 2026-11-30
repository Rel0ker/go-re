<?php
/**
 * Запуск из cron раз в день:
 * php /home/rel0ker/go-re/cleanup-expired-media.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/includes/publish.php';

$deleted = cleanupExpiredApiMedia(1000);
echo "Deleted expired API media sets: {$deleted}\n";

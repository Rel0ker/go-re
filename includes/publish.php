<?php
require_once __DIR__ . '/markdown.php';

function isHostedLinkKind($kind) {
    return in_array((string)$kind, ['photo', 'story', 'article'], true);
}

function hostedKindLabel($kind) {
    $map = [
        'photo' => 'Фото',
        'story' => 'История',
        'article' => 'Статья',
        'url' => 'Ссылка',
    ];
    return $map[(string)$kind] ?? 'Ссылка';
}

function mediaStorageRoot() {
    $dir = dirname(DB_FILE) . '/media';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function mediaDirForCode($short_code) {
    $hash = substr(sha1((string)$short_code), 0, 16);
    $dir = mediaStorageRoot() . '/' . $hash;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function mediaAllowedMap() {
    return [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
}

function apiMediaAllowedMap() {
    return [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];
}

function getPublicPhotoPath($short_code, $photo_code, $ext) {
    return '/' . ltrim((string)$short_code, '/')
        . '/photo_' . $photo_code . '.' . strtolower((string)$ext);
}

function getPublicPhotoUrl($short_code, $photo_code, $ext) {
    return rtrim(PUBLIC_BASE_URL, '/') . getPublicPhotoPath($short_code, $photo_code, $ext);
}

function getSitePhotoUrl($short_code, $photo_code, $ext) {
    $base = defined('SITE_URL') ? rtrim(SITE_URL, '/') : rtrim(PUBLIC_BASE_URL, '/');
    return $base . '/' . ltrim((string)$short_code, '/')
        . '/photo_' . $photo_code . '.' . strtolower((string)$ext);
}

function parseMediaPhotoRequest($request) {
    if (!preg_match('#^(.+)/photo_([A-Za-z0-9]{6})\.(png|jpe?g|gif|webp)$#i', (string)$request, $m)) {
        return null;
    }
    return [
        'code' => normalizeAlias($m[1]),
        'photo' => $m[2],
        'ext' => strtolower($m[3]) === 'jpeg' ? 'jpg' : strtolower($m[3]),
    ];
}

/** Прямой файл, созданный открытым API: /{code}/file_XXXXXX.ext */
function parseMediaFileRequest($request) {
    if (!preg_match('#^(.+)/file_([A-Za-z0-9]{6})\.(png|jpe?g|gif|webp|mp4|webm|mov)$#i', (string)$request, $m)) {
        return null;
    }
    return [
        'code' => normalizeAlias($m[1]),
        'file' => $m[2],
        'ext' => strtolower($m[3]) === 'jpeg' ? 'jpg' : strtolower($m[3]),
    ];
}

function listMediaFiles($short_code) {
    return dbQueryAll(
        "SELECT photo_code, ext, mime, original_name, size_bytes, width, height, sort_order
         FROM media_files WHERE short_code = ? ORDER BY sort_order ASC, id ASC",
        [normalizeAlias($short_code)]
    );
}

function allocateUniqueShortCode($custom_alias = '', $length = null) {
    $custom_alias = normalizeAlias($custom_alias);
    if ($custom_alias !== '') {
        $aliasCheck = isValidAlias($custom_alias);
        if ($aliasCheck !== true) {
            throw new Exception($aliasCheck);
        }
        $exists = dbQueryOne("SELECT id FROM links WHERE short_code = ?", [$custom_alias]);
        if ($exists) {
            throw new Exception('Такой алиас уже используется');
        }
        return $custom_alias;
    }
    $length = $length ?: (defined('SHORT_URL_LENGTH') ? SHORT_URL_LENGTH : 6);
    for ($i = 0; $i < 120; $i++) {
        $code = generateRandomCode($length);
        if (!dbQueryOne("SELECT id FROM links WHERE short_code = ?", [$code])) {
            return $code;
        }
    }
    throw new Exception('Не удалось сгенерировать уникальный код');
}

function allocatePhotoCode($short_code) {
    for ($i = 0; $i < 80; $i++) {
        $code = generateRandomCode(6);
        if (!dbQueryOne("SELECT id FROM media_files WHERE short_code = ? AND photo_code = ?", [$short_code, $code])) {
            return $code;
        }
    }
    throw new Exception('Не удалось выдать код фото');
}

function normalizeUploadedFileList($filesField) {
    $out = [];
    if (!is_array($filesField) || !isset($filesField['tmp_name'])) {
        return $out;
    }
    if (!is_array($filesField['tmp_name'])) {
        $out[] = $filesField;
        return $out;
    }
    foreach ($filesField['tmp_name'] as $i => $tmp) {
        $out[] = [
            'name' => $filesField['name'][$i] ?? '',
            'type' => $filesField['type'][$i] ?? '',
            'tmp_name' => $tmp,
            'error' => $filesField['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size' => $filesField['size'][$i] ?? 0,
        ];
    }
    return $out;
}

function storeUploadedImage($short_code, array $file, $sortOrder) {
    $max = defined('MEDIA_MAX_BYTES') ? MEDIA_MAX_BYTES : 18 * 1024 * 1024;
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new Exception('Файл больше лимита сервера. Нужно до 18 МБ');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new Exception('Не удалось загрузить файл');
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new Exception('Файл не получен');
    }
    $size = (int)($file['size'] ?? 0);
    if ($size < 24 || $size > $max) {
        throw new Exception('Каждый файл — от нескольких байт до 18 МБ, оригинал без сжатия');
    }

    $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
    $mime = $finfo ? (string)finfo_file($finfo, $tmp) : (string)($file['type'] ?? '');
    if ($finfo) {
        finfo_close($finfo);
    }
    $map = mediaAllowedMap();
    if (!isset($map[$mime])) {
        throw new Exception('Можно jpeg, png, gif или webp');
    }
    $info = @getimagesize($tmp);
    if (!$info || empty($info['mime']) || !isset($map[$info['mime']])) {
        throw new Exception('Это не картинка');
    }
    $mime = $info['mime'];
    $origName = (string)($file['name'] ?? '');
    $origExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $ext = $map[$mime];
    if ($mime === 'image/jpeg' && $origExt === 'jpeg') {
        $ext = 'jpeg';
    }

    $photoCode = allocatePhotoCode($short_code);
    $dir = mediaDirForCode($short_code);
    $path = $dir . '/photo_' . $photoCode . '.' . $ext;
    if (!@move_uploaded_file($tmp, $path)) {
        $raw = @file_get_contents($tmp);
        if ($raw === false || @file_put_contents($path, $raw, LOCK_EX) === false) {
            throw new Exception('Не удалось сохранить файл на диск');
        }
    }
    @chmod($path, 0644);

    dbExecute(
        "INSERT INTO media_files (short_code, photo_code, ext, mime, original_name, size_bytes, width, height, sort_order)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [
            $short_code,
            $photoCode,
            $ext,
            $mime,
            sanitizeMetaText($origName, 180),
            (int)filesize($path),
            (int)($info[0] ?? 0),
            (int)($info[1] ?? 0),
            (int)$sortOrder,
        ]
    );

    return [
        'photo_code' => $photoCode,
        'ext' => $ext,
        'mime' => $mime,
        'url' => getSitePhotoUrl($short_code, $photoCode, $ext),
        'public_url' => getPublicPhotoUrl($short_code, $photoCode, $ext),
        'width' => (int)($info[0] ?? 0),
        'height' => (int)($info[1] ?? 0),
        'size_bytes' => (int)filesize($path),
    ];
}

function storeApiMediaFile($short_code, array $file, $sortOrder) {
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new Exception('Файл больше лимита сервера');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new Exception('Не удалось загрузить файл');
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new Exception('Файл не получен');
    }
    $size = (int)($file['size'] ?? 0);
    $max = defined('API_MEDIA_MAX_BYTES') ? API_MEDIA_MAX_BYTES : 100 * 1024 * 1024;
    if ($size < 1 || $size > $max) {
        throw new Exception('Размер каждого файла должен быть от 1 байта до 100 МБ');
    }
    $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
    $mime = $finfo ? (string)finfo_file($finfo, $tmp) : (string)($file['type'] ?? '');
    if ($finfo) {
        finfo_close($finfo);
    }
    $map = apiMediaAllowedMap();
    if (!isset($map[$mime])) {
        throw new Exception('Можно загрузить jpeg, png, gif, webp, mp4, webm или mov');
    }
    $dimensions = [0, 0];
    if (strpos($mime, 'image/') === 0) {
        $info = @getimagesize($tmp);
        if (!$info || empty($info['mime']) || !isset($map[$info['mime']])) {
            throw new Exception('Это не картинка');
        }
        $mime = $info['mime'];
        $dimensions = [(int)($info[0] ?? 0), (int)($info[1] ?? 0)];
    }
    $code = allocatePhotoCode($short_code);
    $ext = $map[$mime];
    $path = mediaDirForCode($short_code) . '/file_' . $code . '.' . $ext;
    if (!@move_uploaded_file($tmp, $path)) {
        throw new Exception('Не удалось сохранить файл на диск');
    }
    @chmod($path, 0644);
    $name = sanitizeMetaText((string)($file['name'] ?? ''), 180);
    dbExecute(
        'INSERT INTO media_files (short_code, photo_code, ext, mime, original_name, size_bytes, width, height, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$short_code, $code, $ext, $mime, $name, (int)filesize($path), $dimensions[0], $dimensions[1], (int)$sortOrder]
    );
    return [
        'code' => $code,
        'name' => $name,
        'mime' => $mime,
        'size_bytes' => (int)filesize($path),
        'url' => rtrim(PUBLIC_BASE_URL, '/') . '/' . rawurlencode($short_code) . '/file_' . $code . '.' . $ext,
        'expires_in_days' => defined('API_MEDIA_TTL_DAYS') ? API_MEDIA_TTL_DAYS : 7,
    ];
}

function createApiMediaPublish(array $files, $alias = '') {
    $files = normalizeUploadedFileList($files);
    if (!$files) {
        throw new Exception('Передай хотя бы один файл в поле files[]');
    }
    $maxFiles = defined('MEDIA_MAX_FILES') ? MEDIA_MAX_FILES : 20;
    if (count($files) > $maxFiles) {
        throw new Exception('Слишком много файлов. Максимум ' . $maxFiles);
    }
    $shortCode = allocateUniqueShortCode((string)$alias);
    $ttl = defined('API_MEDIA_TTL_DAYS') ? API_MEDIA_TTL_DAYS : 7;
    $expires = date('Y-m-d H:i:s', strtotime('+' . $ttl . ' days'));
    dbExecute(
        "INSERT INTO links (short_code, original_url, custom_alias, expires_at, delay_seconds, kind, meta_og_locked, meta_og_use_photo) VALUES (?, 'relink://media', ?, ?, 0, 'media', 1, 0)",
        [$shortCode, $alias !== '' ? normalizeAlias($alias) : null, $expires]
    );
    $stored = [];
    try {
        foreach ($files as $i => $file) {
            $stored[] = storeApiMediaFile($shortCode, $file, $i);
        }
    } catch (Exception $e) {
        deleteHostedMediaByShortCode($shortCode);
        dbExecute('DELETE FROM links WHERE short_code = ?', [$shortCode]);
        throw $e;
    }
    return [
        'success' => true,
        'short_code' => $shortCode,
        'expires_at' => date('c', strtotime($expires)),
        'files' => $stored,
    ];
}

/**
 * Удаляет истекшие временные API-загрузки и записи о них.
 * Функцию можно безопасно вызывать на каждом запросе или из cron.
 */
function cleanupExpiredApiMedia($limit = 100) {
    $limit = max(1, min((int)$limit, 1000));
    $rows = dbQueryAll(
        "SELECT short_code FROM links WHERE kind = 'media' AND expires_at IS NOT NULL AND expires_at < ? LIMIT {$limit}",
        [date('Y-m-d H:i:s')]
    );
    foreach ($rows as $row) {
        $code = (string)($row['short_code'] ?? '');
        if ($code === '') {
            continue;
        }
        deleteHostedMediaByShortCode($code);
        dbExecute('DELETE FROM links WHERE short_code = ?', [$code]);
    }
    return count($rows);
}

function rewriteArticleBlobs($short_code, $markdown, array $photos) {
    $text = (string)$markdown;
    foreach ($photos as $i => $photo) {
        $url = getPublicPhotoPath($short_code, $photo['photo_code'], $photo['ext']);
        $text = str_replace(['blob:' . $i, 'photo://' . $i], $url, $text);
    }
    return $text;
}

function excerptFromMarkdown($markdown, $max = 180) {
    $plain = preg_replace('/```[\s\S]*?```/', ' ', (string)$markdown);
    $plain = preg_replace('/!\[[^\]]*\]\([^)]+\)/', ' ', $plain);
    $plain = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $plain);
    $plain = preg_replace('/[#>*`_~]+/', ' ', $plain);
    return sanitizeMetaText($plain, $max);
}

function createHostedPublish(array $opts) {
    $mode = (string)($opts['mode'] ?? 'photo');
    if (!in_array($mode, ['photo', 'article'], true)) {
        $mode = 'photo';
    }
    $files = normalizeUploadedFileList($opts['files'] ?? []);
    $maxFiles = defined('MEDIA_MAX_FILES') ? MEDIA_MAX_FILES : 20;
    if (count($files) > $maxFiles) {
        throw new Exception('Слишком много файлов. Максимум ' . $maxFiles);
    }
    $title = sanitizeMetaText($opts['title'] ?? '', 140);
    $author = sanitizeMetaText($opts['author'] ?? '', 80);
    $content = trim((string)($opts['content'] ?? ''));
    if (mb_strlen($content) > 80000) {
        throw new Exception('Статья слишком длинная');
    }
    $custom = (string)($opts['alias'] ?? '');

    if ($mode === 'article') {
        if ($title === '') {
            throw new Exception('Нужен заголовок статьи');
        }
        if ($content === '' && !$files) {
            throw new Exception('Напиши текст или добавь фото');
        }
        $kind = 'article';
    } else {
        if (!$files) {
            throw new Exception('Добавь хотя бы одну картинку');
        }
        $kind = count($files) > 1 ? 'story' : 'photo';
    }

    $ttl = defined('MEDIA_TTL_DAYS') ? MEDIA_TTL_DAYS : 365;
    $expires = date('Y-m-d H:i:s', strtotime('+' . $ttl . ' days'));
    $short_code = allocateUniqueShortCode($custom);
    $original = 'relink://' . $kind;

    $editToken = $kind === 'article' ? generateHostedEditToken() : '';
    dbExecute(
        "INSERT INTO links (short_code, original_url, custom_alias, expires_at, delay_seconds, kind, page_title, page_author, page_content, meta_og_locked, meta_og_use_photo, edit_token)
         VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?, 1, 1, ?)",
        [
            $short_code,
            $original,
            $custom !== '' ? normalizeAlias($custom) : null,
            $expires,
            $kind,
            $title,
            $author,
            $content,
            $editToken !== '' ? hashHostedEditToken($editToken) : null,
        ]
    );

    $photos = [];
    try {
        foreach ($files as $i => $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $photos[] = storeUploadedImage($short_code, $file, $i);
        }
        if ($mode === 'photo' && !$photos) {
            throw new Exception('Не удалось сохранить картинки');
        }
        if ($kind === 'article' && $photos) {
            $content = rewriteArticleBlobs($short_code, $content, $photos);
        }
        if ($kind === 'photo' && $title === '') {
            $title = 'Фото';
        }
        if ($kind === 'story' && $title === '') {
            $title = 'История · ' . count($photos) . ' фото';
        }
        $description = $kind === 'article'
            ? excerptFromMarkdown($content)
            : (count($photos) > 1
                ? (count($photos) . ' фото в оригинальном качестве · 1 год')
                : 'Фото в оригинальном качестве · 1 год');
        $firstUrl = $photos ? $photos[0]['public_url'] : '';
        dbExecute(
            "UPDATE links SET page_title = ?, page_content = ?, meta_title = ?, meta_description = ?, meta_image = ?, meta_fetched_at = ?
             WHERE short_code = ?",
            [
                $title,
                $content,
                $title,
                $description,
                $firstUrl,
                date('Y-m-d H:i:s'),
                $short_code,
            ]
        );
    } catch (Exception $e) {
        deleteHostedMediaByShortCode($short_code);
        dbExecute("DELETE FROM links WHERE short_code = ?", [$short_code]);
        throw $e;
    }

    rememberOwnedShortCode($short_code);
    $out = [
        'success' => true,
        'short_code' => $short_code,
        'kind' => $kind,
        'url' => getPublicShortUrl($short_code),
        'photos' => $photos,
        'title' => $title,
    ];
    if ($kind === 'article' && $editToken !== '') {
        grantHostedEditAccess($short_code, $editToken);
        $out['edit_url'] = getHostedEditUrl($short_code, $editToken);
    }
    return $out;
}

function deleteHostedMediaByShortCode($short_code) {
    $code = normalizeAlias($short_code);
    if ($code === '') {
        return;
    }
    $rows = dbQueryAll("SELECT photo_code, ext FROM media_files WHERE short_code = ?", [$code]);
    $dir = mediaDirForCode($code);
    foreach ($rows as $row) {
        foreach (['photo_', 'file_'] as $prefix) {
            $path = $dir . '/' . $prefix . $row['photo_code'] . '.' . $row['ext'];
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
    dbExecute("DELETE FROM media_files WHERE short_code = ?", [$code]);
    if (is_dir($dir)) {
        @rmdir($dir);
    }
}

function deleteHostedMediaByLinkIds(array $ids) {
    if (!$ids) {
        return;
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $rows = dbQueryAll("SELECT short_code, kind FROM links WHERE id IN ({$placeholders})", $ids);
    foreach ($rows as $row) {
        if (isHostedLinkKind($row['kind'] ?? '') || ($row['kind'] ?? '') === 'media') {
            deleteHostedMediaByShortCode($row['short_code']);
        }
    }
}

function serveMediaPhoto($short_code, $photo_code, $ext, $prefix = 'photo') {
    $short_code = normalizeAlias($short_code);
    $ext = strtolower((string)$ext);
    if ($ext === 'jpeg') {
        $ext = 'jpg';
    }
    $row = dbQueryOne(
        "SELECT m.ext, m.mime, m.photo_code, l.expires_at, l.is_active, l.kind
         FROM media_files m
         JOIN links l ON l.short_code = m.short_code
         WHERE m.short_code = ? AND m.photo_code = ?",
        [$short_code, $photo_code]
    );
    if (!$row || empty($row['is_active'])) {
        http_response_code(404);
        echo 'Not found';
        exit;
    }
    if (!empty($row['expires_at']) && strtotime($row['expires_at']) < time()) {
        http_response_code(404);
        echo 'Expired';
        exit;
    }
    $storedExt = strtolower((string)$row['ext']);
    $want = $ext === 'jpg' ? ['jpg', 'jpeg'] : [$ext];
    if (!in_array($storedExt, $want, true) && $storedExt !== $ext) {
        http_response_code(404);
        echo 'Not found';
        exit;
    }
    if (!in_array($prefix, ['photo', 'file'], true)) {
        http_response_code(404);
        exit;
    }
    $path = mediaDirForCode($short_code) . '/' . $prefix . '_' . $row['photo_code'] . '.' . $row['ext'];
    if (!is_file($path)) {
        http_response_code(404);
        echo 'Not found';
        exit;
    }
    $mime = (string)$row['mime'] ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Robots-Tag: noindex');
    readfile($path);
    exit;
}

function hostedResolveMeta($short_code, array $link) {
    $photos = listMediaFiles($short_code);
    $kind = $link['kind'] ?? 'photo';
    $title = sanitizeMetaText($link['page_title'] ?? ($link['meta_title'] ?? ''), 110);
    if ($title === '') {
        $title = hostedKindLabel($kind);
    }
    $description = sanitizeMetaText($link['page_content'] ? excerptFromMarkdown($link['page_content']) : ($link['meta_description'] ?? ''), 180);
    if ($description === '') {
        $description = count($photos) > 1
            ? (count($photos) . ' фото · оригинал · 1 год')
            : 'Оригинал без сжатия · 1 год на go-re.ru';
    }
    $image = '';
    $imageType = 'image/jpeg';
    $w = 1200;
    $h = 630;
    if ($photos) {
        $image = getPublicPhotoUrl($short_code, $photos[0]['photo_code'], $photos[0]['ext']);
        $imageType = $photos[0]['mime'] ?: 'image/jpeg';
        $w = max(1, (int)$photos[0]['width']);
        $h = max(1, (int)$photos[0]['height']);
    } else {
        $image = getPublicOgImageUrl($short_code, ogImageRevision($link));
    }
    return [
        'title' => $title,
        'description' => $description,
        'image' => $image,
        'image_width' => $w,
        'image_height' => $h,
        'image_type' => $imageType,
        'site_name' => defined('PUBLIC_DOMAIN') ? PUBLIC_DOMAIN : 'go-re.ru',
        'url' => getPublicShortUrl($short_code),
        'original_url' => getPublicShortUrl($short_code),
        'og_type' => $kind === 'article' ? 'article' : 'website',
    ];
}

function hostedEditCookieTtl() {
    return 180 * 86400;
}

function generateHostedEditToken($length = 24) {
    $alphabet = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $bytes = random_bytes($length);
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[ord($bytes[$i]) % 62];
    }
    return $out;
}

function hashHostedEditToken($token) {
    return hash('sha256', (string)$token);
}

function getHostedEditUrl($short_code, $token) {
    return rtrim(PUBLIC_BASE_URL, '/') . '/' . ltrim((string)$short_code, '/') . '/edit_' . $token;
}

function parseHostedEditRequest($request) {
    if (!preg_match('#^(.+)/edit_([A-Za-z0-9]{20,48})$#', (string)$request, $m)) {
        return null;
    }
    return [
        'code' => normalizeAlias($m[1]),
        'token' => $m[2],
    ];
}

function hostedEditCookieMap() {
    $raw = (string)($_COOKIE['relink_edits'] ?? '');
    if ($raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function saveHostedEditCookie(array $map) {
    if (count($map) > 40) {
        $map = array_slice($map, -40, 40, true);
    }
    $payload = json_encode($map, JSON_UNESCAPED_SLASHES);
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $isLocal = strpos($host, '127.0.0.1') !== false || strpos($host, 'localhost') !== false;
    $secure = !$isLocal && (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (defined('PUBLIC_BASE_URL') && strpos(PUBLIC_BASE_URL, 'https://') === 0)
    );
    setcookie('relink_edits', $payload, [
        'expires' => time() + hostedEditCookieTtl(),
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['relink_edits'] = $payload;
}

function grantHostedEditAccess($short_code, $token) {
    $code = normalizeAlias($short_code);
    $token = (string)$token;
    if ($code === '' || $token === '') {
        return;
    }
    rememberOwnedShortCode($code);
    $map = hostedEditCookieMap();
    $map[$code] = $token;
    saveHostedEditCookie($map);
}

function hostedEditTokenHash($short_code) {
    $row = dbQueryOne('SELECT edit_token FROM links WHERE short_code = ?', [normalizeAlias($short_code)]);
    return (string)($row['edit_token'] ?? '');
}

function verifyHostedEditToken($short_code, $token) {
    $stored = hostedEditTokenHash($short_code);
    $token = (string)$token;
    if ($stored === '' || $token === '') {
        return false;
    }
    return hash_equals($stored, hashHostedEditToken($token));
}

function canEditHostedByCookie($short_code) {
    $code = normalizeAlias($short_code);
    $token = hostedEditCookieMap()[$code] ?? '';
    return $token !== '' && verifyHostedEditToken($code, $token);
}

function canEditHostedPage($short_code) {
    if (!canEditLinkMeta($short_code)) {
        return false;
    }
    $row = dbQueryOne('SELECT kind FROM links WHERE short_code = ?', [normalizeAlias($short_code)]);
    return ($row['kind'] ?? '') === 'article';
}

function handleSavePublishAjax() {
    header('Content-Type: application/json; charset=utf-8');
    $code = normalizeAlias($_POST['short_code'] ?? '');
    if ($code === '' || !canEditHostedPage($code)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Нет доступа к правкам'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $row = dbQueryOne(
        'SELECT kind, page_title, page_author, page_content, meta_image FROM links WHERE short_code = ? AND is_active = 1',
        [$code]
    );
    if (!$row || ($row['kind'] ?? '') !== 'article') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Это не статья'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $title = sanitizeMetaText($_POST['title'] ?? '', 140);
    $author = sanitizeMetaText($_POST['author'] ?? '', 80);
    $content = trim((string)($_POST['content'] ?? ''));
    if ($title === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Нужен заголовок'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (mb_strlen($content) > 80000) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Статья слишком длинная'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        $files = normalizeUploadedFileList($_FILES['files'] ?? []);
        $newPhotos = [];
        $existing = listMediaFiles($code);
        $sortFrom = count($existing);
        foreach ($files as $i => $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $newPhotos[] = storeUploadedImage($code, $file, $sortFrom + $i);
        }
        if ($newPhotos) {
            $content = rewriteArticleBlobs($code, $content, $newPhotos);
        }
        $description = excerptFromMarkdown($content);
        $photos = listMediaFiles($code);
        $image = $photos ? getPublicPhotoUrl($code, $photos[0]['photo_code'], $photos[0]['ext']) : (string)($row['meta_image'] ?? '');
        dbExecute(
            'UPDATE links SET page_title = ?, page_author = ?, page_content = ?, meta_title = ?, meta_description = ?, meta_fetched_at = ? WHERE short_code = ?',
            [$title, $author, $content, $title, $description, date('Y-m-d H:i:s'), $code]
        );
        if ($image !== '') {
            dbExecute('UPDATE links SET meta_image = ? WHERE short_code = ?', [$image, $code]);
        }
        echo json_encode([
            'success' => true,
            'title' => $title,
            'url' => getPublicShortUrl($code),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

function handlePublishAjax() {
    $action = (string)($_POST['action'] ?? $_GET['action'] ?? '');
    if ($action === 'save_publish') {
        handleSavePublishAjax();
        return true;
    }
    if ($action !== 'create_publish') {
        return false;
    }
    header('Content-Type: application/json; charset=utf-8');
    if (!defined('ALLOW_PUBLIC_CREATE') || !ALLOW_PUBLIC_CREATE) {
        if (!function_exists('checkAdminAuth') || !checkAdminAuth()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Создание выключено'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
    try {
        $result = createHostedPublish([
            'mode' => $_POST['mode'] ?? 'photo',
            'title' => $_POST['title'] ?? '',
            'author' => $_POST['author'] ?? '',
            'content' => $_POST['content'] ?? '',
            'alias' => $_POST['custom_alias'] ?? '',
            'files' => $_FILES['files'] ?? [],
        ]);
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

<?php
/**
 * Определение пути к файлу базы данных
 * Автоматически выбирает директорию с правами на запись
 */
function getDbFilePath() {
    $db_name = 'relink.db';
    $base_dir = __DIR__;
    
    // Пробуем использовать поддиректорию data/ для базы данных
    $data_dir = $base_dir . '/data';
    
    // Если директория data/ существует и доступна для записи, используем её
    if (is_dir($data_dir) && is_writable($data_dir)) {
        return $data_dir . '/' . $db_name;
    }
    
    // Пробуем создать директорию data/
    if (!is_dir($data_dir)) {
        @mkdir($data_dir, 0755, true);
    }
    
    if (is_dir($data_dir) && is_writable($data_dir)) {
        return $data_dir . '/' . $db_name;
    }
    
    // Если текущая директория доступна для записи, используем её
    if (is_writable($base_dir)) {
        return $base_dir . '/' . $db_name;
    }
    
    // В крайнем случае используем системную временную директорию
    $temp_dir = sys_get_temp_dir();
    if (is_writable($temp_dir)) {
        return $temp_dir . '/relink_' . md5($base_dir) . '.db';
    }
    
    // Если ничего не подошло, возвращаем путь в текущей директории
    // (ошибка будет обработана позже)
    return $base_dir . '/' . $db_name;
}

// Конфигурация базы данных
define('DB_FILE', getDbFilePath());
error_log("RELink DB_FILE path: " . DB_FILE);

// Конфигурация администратора
define('ADMIN_USERNAME', 'rel0ker');
define('ADMIN_PASSWORD', 'change-me'); // Измените на свой пароль

// Настройки приложения
$siteScheme = 'http';
if (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
) {
    $siteScheme = 'https';
}
define('SITE_URL', $siteScheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
define('PUBLIC_DOMAIN', 'go-re.ru');
define('PUBLIC_BASE_URL', 'https://go-re.ru');
define('META_DESCRIPTION_SUFFIX', '- сокращенная ссылка go-re.ru');
define('SITE_BRAND', 'RELink');
define('ALLOW_PUBLIC_CREATE', true);
define('SHORT_URL_LENGTH', 6);
define('MIN_ALIAS_LENGTH', 3);
define('MAX_ALIAS_LENGTH', 20);
define('MEDIA_MAX_BYTES', 18 * 1024 * 1024);
define('MEDIA_MAX_FILES', 20);
define('MEDIA_TTL_DAYS', 365);
define('MEDIA_ALLOWED_MIME', 'image/jpeg,image/png,image/gif,image/webp');
// Публичные загрузки через api.php?mode=media всегда живут ровно столько.
// Срок не принимается из запроса, чтобы открытый API нельзя было использовать
// как вечное хранилище файлов.
define('API_MEDIA_TTL_DAYS', 7);
define('API_MEDIA_MAX_BYTES', 100 * 1024 * 1024);
define('API_MEDIA_ALLOWED_MIME', 'image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime');

// Создание базы данных при первом запуске
function initDatabase() {
    $db = null;
    
    $db_file = DB_FILE;
    $db_dir = dirname($db_file);
    
    // Создаем директорию для БД, если нужно
    if (!is_dir($db_dir)) {
        @mkdir($db_dir, 0755, true);
    }
    
    // Пробуем использовать PDO
    if (class_exists('PDO')) {
        try {
            $db = new PDO('sqlite:' . $db_file);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            // Устанавливаем права на файл
            if (file_exists($db_file)) {
                @chmod($db_file, 0644);
            }
        } catch (PDOException $e) {
            error_log("RELink PDO init error: " . $e->getMessage());
            throw new Exception('Не удалось подключиться к базе данных через PDO: ' . $e->getMessage());
        }
    } elseif (class_exists('SQLite3')) {
        try {
            $db = new SQLite3($db_file);
            // Устанавливаем права на файл
            if (file_exists($db_file)) {
                @chmod($db_file, 0644);
            }
        } catch (Exception $e) {
            error_log("RELink SQLite3 init error: " . $e->getMessage());
            throw new Exception('Не удалось подключиться к базе данных через SQLite3: ' . $e->getMessage());
        }
    } else {
        throw new Exception('Требуется PDO или SQLite3 для работы с базой данных');
    }
    
    // Создание таблицы ссылок
    $createLinksTable = "
        CREATE TABLE IF NOT EXISTS links (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            short_code TEXT UNIQUE NOT NULL,
            original_url TEXT NOT NULL,
            custom_alias TEXT,
            clicks INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME,
            is_active BOOLEAN DEFAULT 1,
            delay_seconds INTEGER DEFAULT 0
        )
    ";
    
    // Создание таблицы администраторов
    $createAdminsTable = "
        CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ";
    
    if ($db instanceof PDO) {
        $db->exec($createLinksTable);
        $db->exec($createAdminsTable);
        migrateLinksMetaColumns($db);
        initAnalyticsTables($db);
        initOgUserPresetsTable($db);
        initPublishTables($db);
        
        // Добавление администратора по умолчанию, если его нет
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM admins WHERE username = ?");
        $stmt->execute([ADMIN_USERNAME]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (($row['count'] ?? 0) == 0) {
            $stmt = $db->prepare("INSERT INTO admins (username, password_hash) VALUES (?, ?)");
            $stmt->execute([ADMIN_USERNAME, password_hash(ADMIN_PASSWORD, PASSWORD_DEFAULT)]);
        }
    } else {
        $db->exec($createLinksTable);
        $db->exec($createAdminsTable);
        migrateLinksMetaColumns($db);
        initAnalyticsTables($db);
        initOgUserPresetsTable($db);
        initPublishTables($db);
        
        // Добавление администратора по умолчанию, если его нет
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM admins WHERE username = ?");
        $stmt->bindValue(1, ADMIN_USERNAME, SQLITE3_TEXT);
        $result = $stmt->execute();
        $row = $result->fetchArray();
        
        if (($row['count'] ?? 0) == 0) {
            $stmt = $db->prepare("INSERT INTO admins (username, password_hash) VALUES (?, ?)");
            $stmt->bindValue(1, ADMIN_USERNAME, SQLITE3_TEXT);
            $stmt->bindValue(2, password_hash(ADMIN_PASSWORD, PASSWORD_DEFAULT), SQLITE3_TEXT);
            $stmt->execute();
        }
        
        $db->close();
    }
}

/**
 * Добавление колонок кэша мета-информации (миграция)
 */
function migrateLinksMetaColumns($db) {
    $columns = [
        'meta_title' => 'TEXT',
        'meta_description' => 'TEXT',
        'meta_image' => 'TEXT',
        'meta_site_name' => 'TEXT',
        'meta_fetched_at' => 'DATETIME',
        'meta_og_style' => 'TEXT',
        'meta_og_layout' => 'TEXT',
        'meta_og_locked' => 'INTEGER DEFAULT 0',
        'meta_og_use_photo' => 'INTEGER DEFAULT 1',
        'meta_logo' => 'TEXT',
        'kind' => "TEXT DEFAULT 'url'",
        'page_title' => 'TEXT',
        'page_author' => 'TEXT',
        'page_content' => 'TEXT',
        'edit_token' => 'TEXT',
    ];

    $existing = [];
    if ($db instanceof PDO) {
        $result = $db->query("PRAGMA table_info(links)");
        foreach ($result->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $existing[$row['name']] = true;
        }
        foreach ($columns as $name => $type) {
            if (!isset($existing[$name])) {
                $db->exec("ALTER TABLE links ADD COLUMN {$name} {$type}");
            }
        }
    } else {
        $result = $db->query("PRAGMA table_info(links)");
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $existing[$row['name']] = true;
        }
        foreach ($columns as $name => $type) {
            if (!isset($existing[$name])) {
                $db->exec("ALTER TABLE links ADD COLUMN {$name} {$type}");
            }
        }
    }
}

/**
 * Таблицы аналитики переходов и кэш GeoIP
 */
function initAnalyticsTables($db) {
    $createClicks = "
        CREATE TABLE IF NOT EXISTS clicks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            link_id INTEGER NOT NULL,
            short_code TEXT NOT NULL,
            ip TEXT,
            country TEXT,
            country_code TEXT,
            region TEXT,
            city TEXT,
            lat REAL,
            lon REAL,
            isp TEXT,
            referer TEXT,
            referer_host TEXT,
            referer_source TEXT,
            user_agent TEXT,
            browser TEXT,
            os TEXT,
            device TEXT,
            language TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ";

    $createGeoCache = "
        CREATE TABLE IF NOT EXISTS geoip_cache (
            ip TEXT PRIMARY KEY,
            country TEXT,
            country_code TEXT,
            region TEXT,
            city TEXT,
            lat REAL,
            lon REAL,
            isp TEXT,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ";

    $db->exec($createClicks);
    $db->exec($createGeoCache);
    $db->exec("CREATE INDEX IF NOT EXISTS idx_clicks_link_id ON clicks(link_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_clicks_created_at ON clicks(created_at)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_clicks_short_code ON clicks(short_code)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_clicks_country ON clicks(country_code)");
}

function initOgUserPresetsTable($db) {
    $db->exec("
        CREATE TABLE IF NOT EXISTS og_user_presets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            owner_key TEXT NOT NULL,
            name TEXT NOT NULL,
            style TEXT NOT NULL,
            layout TEXT NOT NULL,
            use_photo INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_og_user_presets_owner ON og_user_presets(owner_key)");
}

function initPublishTables($db) {
    $db->exec("
        CREATE TABLE IF NOT EXISTS media_files (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            short_code TEXT NOT NULL,
            photo_code TEXT NOT NULL,
            ext TEXT NOT NULL,
            mime TEXT NOT NULL,
            original_name TEXT,
            size_bytes INTEGER NOT NULL DEFAULT 0,
            width INTEGER DEFAULT 0,
            height INTEGER DEFAULT 0,
            sort_order INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (short_code, photo_code)
        )
    ");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_media_files_code ON media_files(short_code)");
}

// Инициализация базы данных
try {
    initDatabase();
} catch (Exception $e) {
    // Игнорируем ошибки инициализации для отладки
    // error_log("RELink init error: " . $e->getMessage());
}

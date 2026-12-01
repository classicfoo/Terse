<?php
function get_db() {
    static $db = null;
    if ($db !== null) {
        return $db;
    }

    $database_path = getenv('BLOG_DATABASE_PATH');
    if ($database_path === false || trim($database_path) === '') {
        $legacy_database_path = __DIR__ . '/blog.db';
        $database_path = is_file($legacy_database_path)
            ? $legacy_database_path
            : dirname(__DIR__) . '/terse-data/blog.db';
    }

    if ($database_path !== ':memory:') {
        $database_directory = dirname($database_path);
        if (!is_dir($database_directory) && !mkdir($database_directory, 0700, true) && !is_dir($database_directory)) {
            throw new RuntimeException('Could not create the database directory.');
        }

        // Create the database and SQLite journal files with private permissions.
        $previous_umask = umask(0077);
        try {
            $db = new PDO('sqlite:' . $database_path);
        } finally {
            umask($previous_umask);
        }
        @chmod($database_path, 0600);
    } else {
        $db = new PDO('sqlite::memory:');
    }

    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT UNIQUE NOT NULL,
        password TEXT NOT NULL
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS posts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        content TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT NULL,
        section_id INTEGER,
        is_public INTEGER NOT NULL DEFAULT 1,
        password_hash TEXT DEFAULT NULL,
        password_hint TEXT DEFAULT '',
        automation_key TEXT DEFAULT NULL,
        post_type TEXT NOT NULL DEFAULT 'general'
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS sections (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL,
        parent_id INTEGER REFERENCES sections(id),
        template TEXT DEFAULT '',
        is_public INTEGER NOT NULL DEFAULT 1
    )");
    $db->exec('CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL)');

    $columns = $db->query('PRAGMA table_info(posts)')->fetchAll(PDO::FETCH_COLUMN, 1);
    $post_migrations = [
        'section_id' => 'ALTER TABLE posts ADD COLUMN section_id INTEGER',
        'is_public' => 'ALTER TABLE posts ADD COLUMN is_public INTEGER NOT NULL DEFAULT 1',
        'password_hash' => 'ALTER TABLE posts ADD COLUMN password_hash TEXT DEFAULT NULL',
        'password_hint' => "ALTER TABLE posts ADD COLUMN password_hint TEXT DEFAULT ''",
        'updated_at' => 'ALTER TABLE posts ADD COLUMN updated_at TEXT DEFAULT NULL',
        'automation_key' => 'ALTER TABLE posts ADD COLUMN automation_key TEXT DEFAULT NULL',
        'post_type' => "ALTER TABLE posts ADD COLUMN post_type TEXT NOT NULL DEFAULT 'general'",
    ];
    foreach ($post_migrations as $column => $sql) {
        if (!in_array($column, $columns, true)) {
            $db->exec($sql);
        }
    }
    migrate_post_title_column($db, $columns);
    $db->exec(
        "CREATE UNIQUE INDEX IF NOT EXISTS posts_automation_key_idx " .
        "ON posts (automation_key) WHERE automation_key IS NOT NULL AND automation_key <> ''"
    );

    $section_columns = $db->query('PRAGMA table_info(sections)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('template', $section_columns, true)) {
        $db->exec("ALTER TABLE sections ADD COLUMN template TEXT DEFAULT ''");
    }
    if (!in_array('is_public', $section_columns, true)) {
        $db->exec('ALTER TABLE sections ADD COLUMN is_public INTEGER NOT NULL DEFAULT 1');
    }

    ensure_setting($db, 'blog_title', 'Blog');
    ensure_setting($db, 'default_post_visibility', 'public');
    ensure_setting($db, 'default_section_visibility', 'public');

    $user_count = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($user_count === 0) {
        $insert = $db->prepare('INSERT INTO users (username, password) VALUES (?, ?)');
        $insert->execute(['admin', password_hash('password', PASSWORD_DEFAULT)]);
    }

    return $db;
}

function ensure_setting(PDO $db, string $key, string $default_value): void {
    $stmt = $db->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)');
    $stmt->execute([$key, $default_value]);
}

function migrate_post_title_column(PDO $db, array $columns): void {
    if (!in_array('title', $columns, true)) {
        return;
    }

    require_once __DIR__ . '/markdown.php';
    $db->exec('BEGIN IMMEDIATE TRANSACTION');
    try {
        $current_columns = $db->query('PRAGMA table_info(posts)')->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('title', $current_columns, true)) {
            $db->exec('COMMIT');
            return;
        }

        $posts = $db->query('SELECT id, title, content FROM posts')->fetchAll(PDO::FETCH_ASSOC);
        $update = $db->prepare('UPDATE posts SET content = ? WHERE id = ?');
        foreach ($posts as $post) {
            $original_content = (string)$post['content'];
            $content = unwrap_markdown_document_fences($original_content);
            $legacy_title = trim((string)$post['title']);

            if (get_post_heading_title($content) === null && $legacy_title !== '') {
                $content = '# ' . $legacy_title . ($content === '' ? '' : "\n\n" . $content);
            }

            if ($content !== $original_content) {
                $update->execute([$content, (int)$post['id']]);
            }
        }

        $db->exec('ALTER TABLE posts DROP COLUMN title');
        $db->exec('COMMIT');
    } catch (Throwable $error) {
        $db->exec('ROLLBACK');
        throw $error;
    }
}

function get_blog_title() {
    $stmt = get_db()->prepare("SELECT value FROM settings WHERE key = 'blog_title'");
    $stmt->execute();
    $title = $stmt->fetchColumn();
    return $title !== false ? $title : 'Blog';
}

function set_blog_title($title) {
    $stmt = get_db()->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('blog_title', ?)");
    $stmt->execute([$title]);
}

function get_default_post_visibility() {
    $stmt = get_db()->prepare("SELECT value FROM settings WHERE key = 'default_post_visibility'");
    $stmt->execute();
    return $stmt->fetchColumn() !== 'private' ? 1 : 0;
}

function set_default_post_visibility($is_public) {
    $value = $is_public ? 'public' : 'private';
    $stmt = get_db()->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('default_post_visibility', ?)");
    $stmt->execute([$value]);
}

function get_default_section_visibility() {
    $stmt = get_db()->prepare("SELECT value FROM settings WHERE key = 'default_section_visibility'");
    $stmt->execute();
    return $stmt->fetchColumn() !== 'private' ? 1 : 0;
}

function set_default_section_visibility($is_public) {
    $value = $is_public ? 'public' : 'private';
    $stmt = get_db()->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('default_section_visibility', ?)");
    $stmt->execute([$value]);
}
?>

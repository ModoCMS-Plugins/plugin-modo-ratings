<?php
/**
 * Plugin Name: Modo Ratings
 * Description: Gwiazdki, kciuki i oceny plus/minus dla stron, wpisów i dowolnych elementów — bez logowania, z ochroną przed wielokrotnym głosowaniem i danymi schema.org.
 * Version: 1.0.0
 * Author: multicolor-rgb
 * Author URI: https://ko-fi.com/multicolorplugins
 * Plugin URI: https://github.com/ModoCMS-Plugins/plugin-modo-ratings
 * Text Domain: modo-ratings
 * Credits: GS Ratings by risingisland (functional inspiration).
 *
 * @package ModoRatings
 */

declare(strict_types=1);

if (!defined('MODO_RATINGS_VERSION')) {
    define('MODO_RATINGS_VERSION', '1.0.0');
    define('MODO_RATINGS_ID', 'modo-ratings');
    define('MODO_RATINGS_DIR', __DIR__);
}

/**
 * Translation layer. English source strings are used as dictionary keys.
 */
if (!class_exists('ModoRatings_I18n')) {
    final class ModoRatings_I18n
    {
        /** @var array<string,array<string,string>> */
        private static array $dictionaries = [];

        /** @var array<string,bool> */
        private static array $loaded = [];

        public static function locale(): string
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true && class_exists('\Core\I18n')) {
                return (string) \Core\I18n::getAdminLocale();
            }
            if (class_exists('\Core\I18n')) {
                return (string) \Core\I18n::getLocale();
            }
            return 'en';
        }

        /** @return array<string,string> */
        private static function dictionary(string $locale): array
        {
            $locale = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $locale));
            if ($locale === '') {
                $locale = 'en';
            }
            if (isset(self::$loaded[$locale])) {
                return self::$dictionaries[$locale] ?? [];
            }

            $data = [];
            $directories = [
                MODO_RATINGS_DIR . '/assets/lang/',
                MODO_RATINGS_DIR . '/lang/',
            ];
            $candidates = [$locale];
            if (strlen($locale) > 2) {
                $candidates[] = substr($locale, 0, 2);
            }
            $candidates[] = 'en';

            foreach ($candidates as $candidate) {
                foreach ($directories as $directory) {
                    $file = $directory . $candidate . '.php';
                    if (!is_file($file)) {
                        continue;
                    }
                    $tmp = include $file;
                    if (is_array($tmp)) {
                        $data += $tmp;
                    }
                    break;
                }
            }

            self::$loaded[$locale] = true;
            self::$dictionaries[$locale] = $data;
            return $data;
        }

        /** @param array<int,string|int|float> $args */
        public static function t(string $key, array $args = []): string
        {
            $dictionary = self::dictionary(self::locale());
            $value = isset($dictionary[$key]) && is_string($dictionary[$key]) && $dictionary[$key] !== ''
                ? $dictionary[$key]
                : $key;
            if ($args !== []) {
                try {
                    $value = vsprintf($value, $args);
                } catch (\Throwable $e) {
                    $value = $key;
                }
            }
            return $value;
        }

        /** @param array<int,string|int|float> $args */
        public static function e(string $key, array $args = []): void
        {
            echo htmlspecialchars(self::t($key, $args), ENT_QUOTES, 'UTF-8');
        }
    }
}

/**
 * Main controller: settings, secrets, keys and URLs.
 */
if (!class_exists('ModoRatings')) {
    final class ModoRatings
    {
        public const ID             = MODO_RATINGS_ID;
        public const VERSION        = MODO_RATINGS_VERSION;
        public const PREFIX         = 'mrt_';
        public const SCHEMA_VERSION = '1';
        public const ITEMS_TABLE    = 'modo_rating_items';
        public const VOTES_TABLE    = 'modo_rating_votes';
        public const REPO_URL       = 'https://github.com/ModoCMS-Plugins/plugin-modo-ratings';
        public const DONATE_URL     = 'https://ko-fi.com/multicolorplugins';

        private static bool $booted = false;

        /** @var array<string,string>|null */
        private static ?array $settingsCache = null;

        /** @var array<string,string> */
        private static array $defaults = [
            'default_type'  => 'stars',
            'allow_guests'  => '1',
            'cooldown'      => '60',
            'rate_limit'    => '30',
            'schema'        => '1',
            'show_count'    => '1',
            'star_color'    => '#f59e0b',
            'secret'        => '',
            'schema_version' => '0',
            'asset_version' => '',
        ];

        public static function init(): void
        {
            if (self::$booted) {
                return;
            }
            self::$booted = true;

            self::register();

            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                ModoRatings_Admin::init();
            } elseif (class_exists('\Core\Hooks')) {
                \Core\Hooks::addAction('plugins_loaded', [ModoRatings_Frontend::class, 'init']);
            } else {
                ModoRatings_Frontend::init();
            }

            self::maybeUpgrade();
        }

        private static function register(): void
        {
            if (function_exists('register_plugin')) {
                register_plugin(
                    self::ID,
                    'Modo Ratings',
                    self::VERSION,
                    'multicolor-rgb',
                    self::DONATE_URL,
                    self::t('Ratings for pages, posts and custom elements with stars, thumbs or plus/minus.'),
                    'settings',
                    'ModoRatings_Admin::render'
                );
            }

            if (defined('IN_ADMIN') && IN_ADMIN === true
                && function_exists('createSideMenu')
                && class_exists('\Core\Auth')
                && \Core\Auth::can('manage_settings')) {
                createSideMenu(
                    self::ID,
                    self::t('Modo Ratings'),
                    self::ID,
                    '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.519 4.674c.3.921-.755 1.688-1.539 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.784.57-1.838-.197-1.539-1.118l1.519-4.674a1 1 0 00-.363-1.118L2.05 10.1c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>'
                );
            }
        }

        private static function maybeUpgrade(): void
        {
            if (self::opt('asset_version') === self::VERSION) {
                return;
            }
            self::setOption('asset_version', self::VERSION);
            self::purgeCache();
        }

        /** @return array<string,string> */
        public static function settings(): array
        {
            if (self::$settingsCache !== null) {
                return self::$settingsCache;
            }

            $settings = self::$defaults;
            try {
                if (class_exists('\Core\Database')) {
                    $db = \Core\Database::getConnection();
                    $rows = $db->query("SELECT key, value FROM settings WHERE key GLOB 'mrt_*'")->fetchAll() ?: [];
                    foreach ($rows as $row) {
                        $key = (string) ($row['key'] ?? '');
                        if (str_starts_with($key, self::PREFIX)) {
                            $name = substr($key, strlen(self::PREFIX));
                            if ($name !== '') {
                                $settings[$name] = (string) ($row['value'] ?? '');
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                self::log($e, 'Modo Ratings: settings read failed');
            }

            self::$settingsCache = $settings;
            return $settings;
        }

        public static function opt(string $key, ?string $default = null): string
        {
            $settings = self::settings();
            if (array_key_exists($key, $settings)) {
                return (string) $settings[$key];
            }
            return (string) ($default ?? self::$defaults[$key] ?? '');
        }

        public static function bool(string $key, ?bool $default = null): bool
        {
            $fallback = $default !== null ? ($default ? '1' : '0') : (self::$defaults[$key] ?? '0');
            return self::opt($key, $fallback) === '1';
        }

        public static function int(string $key, ?int $default = null): int
        {
            $fallback = $default !== null ? (string) $default : (self::$defaults[$key] ?? '0');
            return (int) self::opt($key, $fallback);
        }

        public static function setOption(string $key, string $value): void
        {
            try {
                $db = \Core\Database::getConnection();
                $stmt = $db->prepare(
                    'INSERT INTO settings (key, value) VALUES (:key, :value)
                     ON CONFLICT(key) DO UPDATE SET value = :value2'
                );
                $stmt->execute([
                    ':key'    => self::PREFIX . $key,
                    ':value'  => $value,
                    ':value2' => $value,
                ]);
                if (self::$settingsCache !== null) {
                    self::$settingsCache[$key] = $value;
                }
            } catch (\Throwable $e) {
                self::log($e, 'Modo Ratings: settings write failed');
            }
        }

        public static function secret(): string
        {
            $secret = self::opt('secret');
            if ($secret !== '') {
                return $secret;
            }
            try {
                $secret = bin2hex(random_bytes(32));
            } catch (\Throwable $e) {
                $secret = hash('sha256', microtime(true) . (string) mt_rand());
            }
            self::setOption('secret', $secret);
            return $secret;
        }

        public static function resetSecret(): void
        {
            try {
                self::setOption('secret', bin2hex(random_bytes(32)));
            } catch (\Throwable $e) {
                self::setOption('secret', hash('sha256', microtime(true) . (string) mt_rand()));
            }
        }

        public static function clientToken(): string
        {
            $cookie = isset($_COOKIE['mrt_client']) ? (string) $_COOKIE['mrt_client'] : '';
            if (preg_match('/^[a-f0-9]{32,64}$/', $cookie) === 1) {
                return $cookie;
            }

            try {
                $cookie = bin2hex(random_bytes(16));
            } catch (\Throwable $e) {
                $cookie = hash('sha256', microtime(true) . (string) mt_rand() . (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            }
            $cookie = substr($cookie, 0, 32);
            $_COOKIE['mrt_client'] = $cookie;

            if (!headers_sent()) {
                $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
                $path = class_exists('\Core\Router') ? (string) \Core\Router::getBaseSubdirectory() : '';
                $path = $path !== '' ? $path : '/';
                setcookie('mrt_client', $cookie, [
                    'expires'  => time() + 31536000,
                    'path'     => $path,
                    'secure'   => $secure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }

            return $cookie;
        }

        public static function voterHash(string $itemKey): string
        {
            if (class_exists('\Core\Auth') && \Core\Auth::check()) {
                $identity = 'user:' . \Core\Auth::id();
            } else {
                $ip = class_exists('\Core\Security') ? \Core\Security::clientIp() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
                $identity = 'client:' . self::clientToken() . '|' . $ip;
            }
            return hash_hmac('sha256', $itemKey . '|' . $identity, self::secret());
        }

        public static function token(string $itemKey): string
        {
            $expires = time() + 86400;
            $signature = hash_hmac('sha256', $itemKey . '|' . $expires, self::secret());
            return $expires . '.' . $signature;
        }

        public static function verifyToken(string $itemKey, string $token): bool
        {
            $parts = explode('.', $token, 2);
            if (count($parts) !== 2) {
                return false;
            }
            $expires = (int) $parts[0];
            if ($expires < time()) {
                return false;
            }
            $expected = hash_hmac('sha256', $itemKey . '|' . $expires, self::secret());
            return hash_equals($expected, $parts[1]);
        }

        public static function normalizeType(string $type): string
        {
            return in_array($type, ['stars', 'thumbs', 'updown'], true) ? $type : 'stars';
        }

        public static function canVote(): bool
        {
            if (class_exists('\Core\Auth') && \Core\Auth::check()) {
                return true;
            }
            return self::bool('allow_guests', true);
        }

        public static function itemKey(array $args): string
        {
            $type = self::normalizeType((string) ($args['type'] ?? self::opt('default_type', 'stars')));
            $raw  = '';

            if (isset($args['key']) && trim((string) $args['key']) !== '') {
                $raw = 'custom:' . preg_replace('/[^a-z0-9_\-]/i', '', (string) $args['key']);
            } elseif (isset($args['id']) && trim((string) $args['id']) !== '') {
                $id = trim((string) $args['id']);
                if (str_starts_with($id, 'page:') || str_starts_with($id, 'custom:')) {
                    $raw = $id;
                } elseif (ctype_digit($id)) {
                    $raw = 'page:' . (int) $id;
                } else {
                    $raw = 'custom:' . preg_replace('/[^a-z0-9_\-]/i', '', $id);
                }
            } else {
                $page = class_exists('\ThemeState') ? (\ThemeState::$currentPage ?? null) : null;
                if (is_array($page) && !empty($page['id'])) {
                    $raw = 'page:' . (int) $page['id'];
                }
            }

            $raw = rtrim($raw, ':');
            if ($raw === '' || $raw === 'custom') {
                return '';
            }

            return $raw . ':' . $type;
        }

        public static function pageIdFromKey(string $itemKey): int
        {
            if (preg_match('/^page:(\d+):/', $itemKey, $m)) {
                return (int) $m[1];
            }
            return 0;
        }

        public static function assetUrl(string $file): string
        {
            $base = class_exists('\Core\Router') ? rtrim(\Core\Router::getBaseSubdirectory(), '/') : '';
            return $base . '/plugins/' . self::ID . '/assets/' . ltrim($file, '/')
                . '?v=' . rawurlencode(self::VERSION);
        }

        public static function adminUrl(string $query = ''): string
        {
            $base = class_exists('\Core\Router') ? rtrim(\Core\Router::getBaseSubdirectory(), '/') : '';
            $url = $base . '/admin/plugins.php?id=' . urlencode(self::ID);
            if ($query !== '') {
                $url .= '&' . ltrim($query, '&');
            }
            return $url;
        }

        public static function purgeCache(): void
        {
            if (class_exists('\Core\PageCache')) {
                try {
                    \Core\PageCache::purge();
                } catch (\Throwable $e) {
                    // Best effort.
                }
            }
        }

        public static function t(string $key, array $args = []): string
        {
            return ModoRatings_I18n::t($key, $args);
        }

        public static function e(string $key, array $args = []): void
        {
            ModoRatings_I18n::e($key, $args);
        }

        public static function log(\Throwable $e, string $context = ''): void
        {
            if (class_exists('\Core\Logger')) {
                try {
                    \Core\Logger::exception($e, $context !== '' ? $context : 'Modo Ratings error');
                    return;
                } catch (\Throwable $ignored) {
                    // Fall through.
                }
            }
            $message = trim($context . ' ' . $e->getMessage());
            if ($message !== '') {
                error_log('[Modo Ratings] ' . $message);
            }
        }
    }
}

/**
 * Database access for items, votes and aggregates.
 */
if (!class_exists('ModoRatings_Repo')) {
    final class ModoRatings_Repo
    {
        private static bool $schemaChecked = false;

        public static function db(): ?\PDO
        {
            try {
                return \Core\Database::getConnection();
            } catch (\Throwable $e) {
                ModoRatings::log($e, 'Modo Ratings: database connection failed');
                return null;
            }
        }

        public static function ensureTables(): void
        {
            if (self::$schemaChecked) {
                return;
            }
            self::$schemaChecked = true;

            $db = self::db();
            if (!$db) {
                return;
            }

            try {
                $db->exec("CREATE TABLE IF NOT EXISTS " . ModoRatings::ITEMS_TABLE . " (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    item_key TEXT NOT NULL UNIQUE,
                    page_id INTEGER REFERENCES pages(id) ON DELETE SET NULL,
                    rating_type TEXT NOT NULL DEFAULT 'stars',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mrt_items_page ON " . ModoRatings::ITEMS_TABLE . "(page_id)");

                $db->exec("CREATE TABLE IF NOT EXISTS " . ModoRatings::VOTES_TABLE . " (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    item_id INTEGER NOT NULL REFERENCES " . ModoRatings::ITEMS_TABLE . "(id) ON DELETE CASCADE,
                    value INTEGER NOT NULL,
                    voter_hash TEXT NOT NULL,
                    user_id INTEGER,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE(item_id, voter_hash)
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mrt_votes_item ON " . ModoRatings::VOTES_TABLE . "(item_id)");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mrt_votes_hash ON " . ModoRatings::VOTES_TABLE . "(voter_hash)");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mrt_votes_updated ON " . ModoRatings::VOTES_TABLE . "(updated_at)");

                if (ModoRatings::opt('schema_version') !== ModoRatings::SCHEMA_VERSION) {
                    ModoRatings::setOption('schema_version', ModoRatings::SCHEMA_VERSION);
                }
            } catch (\Throwable $e) {
                ModoRatings::log($e, 'Modo Ratings: schema creation failed');
            }
        }

        /** @return array<string,mixed>|null */
        public static function findItem(string $itemKey): ?array
        {
            $db = self::db();
            if (!$db || $itemKey === '') {
                return null;
            }
            try {
                $stmt = $db->prepare("SELECT * FROM " . ModoRatings::ITEMS_TABLE . " WHERE item_key = :k LIMIT 1");
                $stmt->execute([':k' => $itemKey]);
                $row = $stmt->fetch();
                return $row ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        }

        /** @return array<string,mixed>|null */
        public static function getOrCreateItem(string $itemKey, int $pageId, string $type): ?array
        {
            $item = self::findItem($itemKey);
            if ($item !== null) {
                return $item;
            }

            $db = self::db();
            if (!$db) {
                return null;
            }
            try {
                $stmt = $db->prepare("INSERT INTO " . ModoRatings::ITEMS_TABLE . " (item_key, page_id, rating_type) VALUES (:k, :p, :t)");
                $stmt->execute([':k' => $itemKey, ':p' => $pageId > 0 ? $pageId : null, ':t' => $type]);
                $item = self::findItem($itemKey);
                return $item;
            } catch (\Throwable $e) {
                // A concurrent request may have inserted the same key.
                return self::findItem($itemKey);
            }
        }

        /** @return array{count:int,sum:int,average:float,up:int,down:int} */
        public static function aggregate(int $itemId): array
        {
            $out = ['count' => 0, 'sum' => 0, 'average' => 0.0, 'up' => 0, 'down' => 0];
            $db = self::db();
            if (!$db || $itemId <= 0) {
                return $out;
            }
            try {
                $stmt = $db->prepare("
                    SELECT COUNT(*) AS c,
                           COALESCE(SUM(value), 0) AS s,
                           COALESCE(AVG(value), 0) AS a,
                           COALESCE(SUM(CASE WHEN value > 0 THEN 1 ELSE 0 END), 0) AS up,
                           COALESCE(SUM(CASE WHEN value < 0 THEN 1 ELSE 0 END), 0) AS down
                    FROM " . ModoRatings::VOTES_TABLE . "
                    WHERE item_id = :id
                ");
                $stmt->execute([':id' => $itemId]);
                $row = $stmt->fetch();
                if ($row) {
                    $out['count']   = (int) $row['c'];
                    $out['sum']     = (int) $row['s'];
                    $out['average'] = (float) $row['a'];
                    $out['up']      = (int) $row['up'];
                    $out['down']    = (int) $row['down'];
                }
            } catch (\Throwable $e) {
                // Defaults are safe.
            }
            return $out;
        }

        public static function userVote(int $itemId, string $voterHash): int
        {
            $db = self::db();
            if (!$db || $itemId <= 0 || $voterHash === '') {
                return 0;
            }
            try {
                $stmt = $db->prepare("SELECT value FROM " . ModoRatings::VOTES_TABLE . " WHERE item_id = :i AND voter_hash = :h LIMIT 1");
                $stmt->execute([':i' => $itemId, ':h' => $voterHash]);
                $value = $stmt->fetchColumn();
                return $value === false || $value === null ? 0 : (int) $value;
            } catch (\Throwable $e) {
                return 0;
            }
        }

        /**
         * @return array{status:string,aggregate:array<string,mixed>,user_value:int}
         */
        public static function vote(string $itemKey, string $type, int $value, string $voterHash, int $userId, int $cooldown): array
        {
            $item = self::getOrCreateItem($itemKey, ModoRatings::pageIdFromKey($itemKey), $type);
            if ($item === null) {
                return ['status' => 'error', 'aggregate' => self::aggregate(0), 'user_value' => 0];
            }
            $itemId = (int) $item['id'];
            $db = self::db();
            if (!$db) {
                return ['status' => 'error', 'aggregate' => self::aggregate($itemId), 'user_value' => 0];
            }

            try {
                $stmt = $db->prepare("SELECT id, value, updated_at,
                        (strftime('%s', 'now') - strftime('%s', updated_at)) AS age
                    FROM " . ModoRatings::VOTES_TABLE . "
                    WHERE item_id = :i AND voter_hash = :h LIMIT 1");
                $stmt->execute([':i' => $itemId, ':h' => $voterHash]);
                $existing = $stmt->fetch();

                if ($existing) {
                    $age = isset($existing['age']) ? (int) $existing['age'] : $cooldown;
                    if ($cooldown > 0 && $age >= 0 && $age < $cooldown) {
                        return ['status' => 'cooldown', 'aggregate' => self::aggregate($itemId), 'user_value' => (int) $existing['value']];
                    }
                    $update = $db->prepare("UPDATE " . ModoRatings::VOTES_TABLE . " SET value = :v, user_id = :u, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
                    $update->execute([':v' => $value, ':u' => $userId > 0 ? $userId : null, ':id' => (int) $existing['id']]);
                } else {
                    $insert = $db->prepare("INSERT INTO " . ModoRatings::VOTES_TABLE . " (item_id, value, voter_hash, user_id) VALUES (:i, :v, :h, :u)");
                    $insert->execute([
                        ':i' => $itemId,
                        ':v' => $value,
                        ':h' => $voterHash,
                        ':u' => $userId > 0 ? $userId : null,
                    ]);
                }
            } catch (\Throwable $e) {
                ModoRatings::log($e, 'Modo Ratings: vote failed');
                return ['status' => 'error', 'aggregate' => self::aggregate($itemId), 'user_value' => 0];
            }

            return [
                'status'     => 'ok',
                'aggregate'  => self::aggregate($itemId),
                'user_value' => $value,
            ];
        }

        public static function resetItem(int $itemId): int
        {
            $db = self::db();
            if (!$db || $itemId <= 0) {
                return 0;
            }
            try {
                $stmt = $db->prepare("DELETE FROM " . ModoRatings::VOTES_TABLE . " WHERE item_id = :id");
                $stmt->execute([':id' => $itemId]);
                return $stmt->rowCount();
            } catch (\Throwable $e) {
                return 0;
            }
        }

        public static function resetAll(): int
        {
            $db = self::db();
            if (!$db) {
                return 0;
            }
            try {
                return (int) $db->exec("DELETE FROM " . ModoRatings::VOTES_TABLE);
            } catch (\Throwable $e) {
                return 0;
            }
        }

        /** @return array<int,array<string,mixed>> */
        public static function listItems(int $limit = 200): array
        {
            $db = self::db();
            if (!$db) {
                return [];
            }
            $limit = max(1, min(500, $limit));
            try {
                $sql = "SELECT i.*, p.title AS page_title, p.slug AS page_slug,
                               COUNT(v.id) AS votes,
                               COALESCE(AVG(v.value), 0) AS average,
                               COALESCE(SUM(CASE WHEN v.value > 0 THEN 1 ELSE 0 END), 0) AS up,
                               COALESCE(SUM(CASE WHEN v.value < 0 THEN 1 ELSE 0 END), 0) AS down,
                               MAX(v.updated_at) AS last_vote
                        FROM " . ModoRatings::ITEMS_TABLE . " i
                        LEFT JOIN pages p ON p.id = i.page_id
                        LEFT JOIN " . ModoRatings::VOTES_TABLE . " v ON v.item_id = i.id
                        GROUP BY i.id
                        ORDER BY votes DESC, i.id DESC
                        LIMIT " . $limit;
                return $db->query($sql)->fetchAll() ?: [];
            } catch (\Throwable $e) {
                return [];
            }
        }

        /** @return array{items:int,votes:int,average:float} */
        public static function summary(): array
        {
            $db = self::db();
            $out = ['items' => 0, 'votes' => 0, 'average' => 0.0];
            if (!$db) {
                return $out;
            }
            try {
                $out['items'] = (int) $db->query("SELECT COUNT(*) FROM " . ModoRatings::ITEMS_TABLE)->fetchColumn();
                $out['votes'] = (int) $db->query("SELECT COUNT(*) FROM " . ModoRatings::VOTES_TABLE)->fetchColumn();
                $out['average'] = (float) ($db->query("SELECT COALESCE(AVG(value), 0) FROM " . ModoRatings::VOTES_TABLE)->fetchColumn() ?: 0);
            } catch (\Throwable $e) {
                // Defaults.
            }
            return $out;
        }
    }
}

/**
 * Frontend rendering, shortcode and vote endpoint.
 */
if (!class_exists('ModoRatings_Frontend')) {
    final class ModoRatings_Frontend
    {
        private static bool $rendered = false;
        private static bool $cssDone = false;
        private static bool $jsDone = false;

        /** @var array<string,bool> */
        private static array $schemaPrinted = [];

        public static function init(): void
        {
            ModoRatings_Repo::ensureTables();
            ModoRatings::clientToken();
            self::handleVoteRequest();

            if (class_exists('\Core\Hooks')) {
                \Core\Hooks::addFilter('the_content', [self::class, 'filterContent'], 20);
                \Core\Hooks::addAction('theme-header', [self::class, 'headAssets']);
                \Core\Hooks::addAction('theme-footer', [self::class, 'footerAssets']);
            }
        }

        private static function handleVoteRequest(): void
        {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['mrt_submit'])) {
                return;
            }

            $ajax = isset($_POST['mrt_ajax']) && (string) $_POST['mrt_ajax'] === '1';
            $key  = isset($_POST['mrt_key']) ? trim((string) $_POST['mrt_key']) : '';
            $type = ModoRatings::normalizeType((string) ($_POST['mrt_type'] ?? 'stars'));
            $value = (int) ($_POST['mrt_value'] ?? 0);
            $token = (string) ($_POST['mrt_token'] ?? '');

            $fail = static function (string $code, string $message) use ($ajax): void {
                if ($ajax) {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-store, private');
                    echo json_encode(['ok' => false, 'code' => $code, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    exit;
                }
                self::redirectBack($code, '');
            };

            if ($key === '' || !ModoRatings::verifyToken($key, $token)) {
                $fail('invalid', ModoRatings::t('The vote could not be verified. Refresh the page and try again.'));
            }
            if (!ModoRatings::canVote()) {
                $fail('login', ModoRatings::t('Sign in to rate this item.'));
            }
            if (!self::validValue($type, $value)) {
                $fail('invalid', ModoRatings::t('Invalid rating value.'));
            }

            $ip = class_exists('\Core\Security') ? \Core\Security::clientIp() : '';
            $max = max(1, ModoRatings::int('rate_limit', 30));
            if (class_exists('\Core\Security') && !\Core\Security::rateLimit('mrt:' . hash('sha256', $ip), $max, 3600)) {
                $fail('rate', ModoRatings::t('Too many votes. Please try again later.'));
            }

            $voterHash = ModoRatings::voterHash($key);
            $userId = class_exists('\Core\Auth') && \Core\Auth::check() ? \Core\Auth::id() : 0;
            $result = ModoRatings_Repo::vote($key, $type, $value, $voterHash, $userId, max(0, ModoRatings::int('cooldown', 60)));

            if ($result['status'] !== 'ok') {
                $message = $result['status'] === 'cooldown'
                    ? ModoRatings::t('Please wait a moment before voting again.')
                    : ModoRatings::t('The vote could not be saved.');
                if ($ajax) {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-store, private');
                    echo json_encode([
                        'ok'        => false,
                        'code'      => $result['status'],
                        'message'   => $message,
                        'aggregate' => $result['aggregate'],
                        'user_value' => $result['user_value'],
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    exit;
                }
                self::redirectBack($result['status'], self::itemHash($key));
            }

            if ($ajax) {
                $html = self::renderWidget($key, $type, [], false, 'ok');
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store, private');
                echo json_encode([
                    'ok'         => true,
                    'message'    => ModoRatings::t('Thanks for your vote.'),
                    'aggregate'  => $result['aggregate'],
                    'user_value' => $result['user_value'],
                    'html'       => $html,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            self::redirectBack('ok', self::itemHash($key));
        }

        private static function redirectBack(string $code, string $itemHash): void
        {
            $return = isset($_POST['mrt_return']) ? trim((string) $_POST['mrt_return']) : '';
            if ($return === '' || $return[0] !== '/' || str_starts_with($return, '//')) {
                $return = '/';
            }
            $parts = parse_url($return);
            $path = (string) ($parts['path'] ?? '/');
            $query = [];
            if (!empty($parts['query'])) {
                parse_str((string) $parts['query'], $query);
            }
            foreach (array_keys($query) as $key) {
                if (str_starts_with((string) $key, 'mrt_')) {
                    unset($query[$key]);
                }
            }
            $query['mrt_vote'] = $code;
            if ($itemHash !== '') {
                $query['mrt_item'] = $itemHash;
            }
            $target = $path !== '' ? $path : '/';
            $target .= '?' . http_build_query($query);

            if (!headers_sent()) {
                header('Location: ' . $target, true, 303);
            }
            exit;
        }

        private static function validValue(string $type, int $value): bool
        {
            if ($type === 'stars') {
                return $value >= 1 && $value <= 5;
            }
            return $value === 1 || $value === -1;
        }

        public static function filterContent(string $content): string
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                return $content;
            }
            if ($content === '' || stripos($content, '[modo_rating') === false) {
                return $content;
            }

            $result = preg_replace_callback('/\[modo_rating\b([^\]]*)\]/i', static function (array $m): string {
                $attrs = self::parseAttributes((string) $m[1]);
                $html = self::renderShortcode($attrs);
                if ($html !== '') {
                    self::$rendered = true;
                }
                return $html;
            }, $content);

            return $result === null ? $content : $result;
        }

        /** @param array<string,string> $attrs */
        private static function renderShortcode(array $attrs): string
        {
            $type = ModoRatings::normalizeType((string) ($attrs['type'] ?? ModoRatings::opt('default_type', 'stars')));
            $key  = ModoRatings::itemKey($attrs + ['type' => $type]);
            if ($key === '') {
                return '';
            }

            return self::renderWidget($key, $type, [
                'label'      => (string) ($attrs['label'] ?? ''),
                'show_count' => isset($attrs['show_count']) ? self::truthy($attrs['show_count']) : ModoRatings::bool('show_count', true),
                'readonly'   => isset($attrs['readonly']) ? self::truthy($attrs['readonly']) : false,
                'schema'     => isset($attrs['schema']) ? self::truthy($attrs['schema']) : ModoRatings::bool('schema', true),
                'class'      => (string) ($attrs['class'] ?? ''),
            ]);
        }

        /**
         * @param array<string,mixed> $args
         */
        public static function renderWidget(string $itemKey, string $type, array $args = [], bool $includeSchema = true, string $messageCode = ''): string
        {
            $type = ModoRatings::normalizeType($type);
            $item = ModoRatings_Repo::findItem($itemKey);
            if ($item === null) {
                $item = ModoRatings_Repo::getOrCreateItem($itemKey, ModoRatings::pageIdFromKey($itemKey), $type);
            }
            if ($item === null) {
                return '';
            }

            $itemId = (int) $item['id'];
            $agg = ModoRatings_Repo::aggregate($itemId);
            $voterHash = ModoRatings::voterHash($itemKey);
            $userVote = ModoRatings_Repo::userVote($itemId, $voterHash);
            $canVote = ModoRatings::canVote() && empty($args['readonly']);
            $showCount = $args['show_count'] ?? ModoRatings::bool('show_count', true);
            $label = trim((string) ($args['label'] ?? ''));
            $extraClass = preg_replace('/[^a-z0-9_\- ]/i', '', (string) ($args['class'] ?? ''));
            $id = 'mrt-' . self::itemHash($itemKey);

            $message = '';
            if ($messageCode !== '') {
                $message = self::messageFor($messageCode);
            } elseif (isset($_GET['mrt_vote'], $_GET['mrt_item']) && (string) $_GET['mrt_item'] === self::itemHash($itemKey)) {
                $message = self::messageFor((string) $_GET['mrt_vote']);
            }

            $classes = 'mrt-rating mrt-rating--' . $type;
            if ($extraClass !== '') {
                $classes .= ' ' . $extraClass;
            }
            $color = ModoRatings::opt('star_color', '#f59e0b');
            if (preg_match('/^#[0-9a-f]{3,8}$/i', $color) !== 1) {
                $color = '#f59e0b';
            }

            $html  = '<div class="' . self::esc($classes) . '" id="' . self::esc($id) . '" data-mrt-item="' . self::esc($itemKey) . '" data-mrt-type="' . self::esc($type) . '" style="--mrt-star-color:' . self::esc($color) . '">';
            if ($label !== '') {
                $html .= '<div class="mrt-rating__label">' . self::esc($label) . '</div>';
            }
            $html .= '<div class="mrt-rating__body">';
            $html .= self::renderSummary($type, $agg, $showCount);
            if ($canVote) {
                $html .= self::renderForm($itemKey, $type, $userVote, $agg);
            } elseif (!ModoRatings::canVote()) {
                $html .= '<div class="mrt-rating__login">' . self::esc(ModoRatings::t('Sign in to rate this item.')) . '</div>';
            }
            $html .= '</div>';
            if ($message !== '') {
                $html .= '<div class="mrt-rating__message" role="status">' . self::esc($message) . '</div>';
            } else {
                $html .= '<div class="mrt-rating__message" role="status" aria-live="polite"></div>';
            }
            $schemaEnabled = array_key_exists('schema', $args)
                ? (bool) $args['schema']
                : ModoRatings::bool('schema', true);
            if ($includeSchema && $schemaEnabled && $type === 'stars' && $agg['count'] > 0
                && ModoRatings::pageIdFromKey($itemKey) > 0) {
                $html .= self::schema($itemKey, $agg);
            }
            $html .= '</div>';

            return $html;
        }

        /** @param array<string,mixed> $agg */
        private static function renderSummary(string $type, array $agg, bool $showCount): string
        {
            $count = (int) $agg['count'];
            $avg = (float) $agg['average'];
            $sum = (int) $agg['sum'];
            $up = (int) $agg['up'];
            $down = (int) $agg['down'];

            $html = '<div class="mrt-rating__summary">';
            if ($type === 'stars') {
                $html .= '<span class="mrt-rating__value">' . ($count > 0 ? number_format($avg, 1, '.', '') : '—') . '</span>';
                $html .= '<span class="mrt-rating__scale">/ 5</span>';
                $html .= '<span class="mrt-rating__stars-static" aria-hidden="true">' . self::stars($avg) . '</span>';
            } elseif ($type === 'thumbs') {
                $html .= '<span class="mrt-rating__value">👍 ' . $up . '</span>';
                $html .= '<span class="mrt-rating__value">👎 ' . $down . '</span>';
            } else {
                $html .= '<span class="mrt-rating__value">' . ($sum > 0 ? '+' : '') . $sum . '</span>';
            }
            if ($showCount) {
                $html .= '<span class="mrt-rating__count">' . self::countLabel($count) . '</span>';
            }
            $html .= '</div>';
            return $html;
        }

        /** @param array<string,mixed> $agg */
        private static function renderForm(string $itemKey, string $type, int $userVote, array $agg): string
        {
            $token = ModoRatings::token($itemKey);
            $return = self::currentReturnUrl();
            $html = '<form method="post" action="" class="mrt-rating__form" data-mrt-form>';
            $html .= '<input type="hidden" name="mrt_submit" value="1">';
            $html .= '<input type="hidden" name="mrt_key" value="' . self::esc($itemKey) . '">';
            $html .= '<input type="hidden" name="mrt_type" value="' . self::esc($type) . '">';
            $html .= '<input type="hidden" name="mrt_token" value="' . self::esc($token) . '">';
            $html .= '<input type="hidden" name="mrt_return" value="' . self::esc($return) . '">';

            if ($type === 'stars') {
                $html .= '<div class="mrt-stars" role="group" aria-label="' . self::esc(ModoRatings::t('Rate this item')) . '">';
                for ($i = 1; $i <= 5; $i++) {
                    $class = 'mrt-star' . ($i <= $userVote ? ' is-selected' : '');
                    $html .= '<button type="submit" name="mrt_value" value="' . $i . '" class="' . $class . '" aria-label="'
                        . self::esc(sprintf(ModoRatings::t('Rate %d out of 5'), $i)) . '" aria-pressed="' . ($i === $userVote ? 'true' : 'false') . '">★</button>';
                }
                $html .= '</div>';
            } else {
                if ($type === 'thumbs') {
                    $html .= '<button type="submit" name="mrt_value" value="1" class="mrt-thumb' . ($userVote === 1 ? ' is-selected' : '') . '" aria-label="' . self::esc(ModoRatings::t('Thumbs up')) . '">👍</button>';
                    $html .= '<button type="submit" name="mrt_value" value="-1" class="mrt-thumb' . ($userVote === -1 ? ' is-selected' : '') . '" aria-label="' . self::esc(ModoRatings::t('Thumbs down')) . '">👎</button>';
                } else {
                    $html .= '<button type="submit" name="mrt_value" value="1" class="mrt-updown' . ($userVote === 1 ? ' is-selected' : '') . '">+1</button>';
                    $html .= '<button type="submit" name="mrt_value" value="-1" class="mrt-updown' . ($userVote === -1 ? ' is-selected' : '') . '">-1</button>';
                }
            }

            $html .= '</form>';
            return $html;
        }

        private static function schema(string $itemKey, array $agg): string
        {
            if (isset(self::$schemaPrinted[$itemKey])) {
                return '';
            }
            self::$schemaPrinted[$itemKey] = true;

            $pageId = ModoRatings::pageIdFromKey($itemKey);
            $title = '';
            $url = '';
            if ($pageId > 0 && class_exists('\Core\Database')) {
                try {
                    $db = \Core\Database::getConnection();
                    $stmt = $db->prepare("SELECT title, slug, type FROM pages WHERE id = :id AND deleted_at IS NULL LIMIT 1");
                    $stmt->execute([':id' => $pageId]);
                    $page = $stmt->fetch();
                    if ($page) {
                        $title = (string) ($page['title'] ?? '');
                        $url = function_exists('page_url') ? (string) page_url($page, false) : '';
                    }
                } catch (\Throwable $e) {
                    // Schema is optional.
                }
            }
            if ($url === '' && class_exists('\Core\Router')) {
                $url = (string) \Core\Router::getSiteUrl();
            }
            if ($url !== '' && !preg_match('#^https?://#i', $url)) {
                $url = rtrim((string) \Core\Router::getSiteUrl(), '/') . '/' . ltrim($url, '/');
            }

            $data = [
                '@context' => 'https://schema.org',
                '@type'    => 'AggregateRating',
                'ratingValue' => round((float) $agg['average'], 1),
                'ratingCount' => (int) $agg['count'],
                'bestRating'  => 5,
                'worstRating' => 1,
            ];
            if ($url !== '') {
                $data['itemReviewed'] = [
                    '@type' => 'WebPage',
                    '@id'   => $url,
                    'name'  => $title !== '' ? $title : $url,
                ];
            }

            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            return is_string($json) ? '<script type="application/ld+json">' . $json . '</script>' : '';
        }

        public static function headAssets(): void
        {
            if (self::$cssDone || (defined('IN_ADMIN') && IN_ADMIN === true)) {
                return;
            }
            $content = class_exists('\ThemeState') ? (string) (\ThemeState::$currentPage['content'] ?? '') : '';
            if (self::$rendered || stripos($content, '[modo_rating') !== false) {
                self::printCss();
            }
        }

        public static function footerAssets(): void
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                return;
            }
            if (self::$rendered) {
                self::printCss();
                self::printJs();
            }
        }

        private static function printCss(): void
        {
            if (self::$cssDone) {
                return;
            }
            self::$cssDone = true;
            echo '<link rel="stylesheet" href="' . self::esc(ModoRatings::assetUrl('ratings.css')) . '">' . PHP_EOL;
        }

        private static function printJs(): void
        {
            if (self::$jsDone) {
                return;
            }
            self::$jsDone = true;
            echo '<script src="' . self::esc(ModoRatings::assetUrl('ratings.js')) . '" defer></script>' . PHP_EOL;
        }

        private static function currentReturnUrl(): string
        {
            $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            $parts = parse_url($uri);
            $path = (string) ($parts['path'] ?? '/');
            if ($path === '' || $path[0] !== '/') {
                $path = '/';
            }
            $query = [];
            if (!empty($parts['query'])) {
                parse_str((string) $parts['query'], $query);
            }
            foreach (array_keys($query) as $key) {
                if (str_starts_with((string) $key, 'mrt_')) {
                    unset($query[$key]);
                }
            }
            return $path . ($query !== [] ? '?' . http_build_query($query) : '');
        }

        private static function itemHash(string $itemKey): string
        {
            return substr(hash('sha256', $itemKey), 0, 10);
        }

        private static function messageFor(string $code): string
        {
            switch ($code) {
                case 'ok':
                    return ModoRatings::t('Thanks for your vote.');
                case 'cooldown':
                    return ModoRatings::t('Please wait a moment before voting again.');
                case 'login':
                    return ModoRatings::t('Sign in to rate this item.');
                case 'rate':
                    return ModoRatings::t('Too many votes. Please try again later.');
                default:
                    return ModoRatings::t('The vote could not be saved.');
            }
        }

        private static function countLabel(int $count): string
        {
            $locale = ModoRatings_I18n::locale();
            if (str_starts_with($locale, 'pl')) {
                if ($count === 1) {
                    return sprintf(ModoRatings::t('%d vote'), $count);
                }
                $mod10 = $count % 10;
                $mod100 = $count % 100;
                if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
                    return sprintf(ModoRatings::t('%d votes (few)'), $count);
                }
                return sprintf(ModoRatings::t('%d votes (many)'), $count);
            }
            return sprintf(ModoRatings::t('%d votes'), $count);
        }

        private static function stars(float $average): string
        {
            $rounded = (int) round($average);
            $rounded = max(0, min(5, $rounded));
            return str_repeat('★', $rounded) . str_repeat('☆', 5 - $rounded);
        }

        /** @param array<string,string> $attrs @return array<string,string> */
        private static function parseAttributes(string $raw): array
        {
            $attrs = [];
            if (preg_match_all('/([a-zA-Z0-9_\-]+)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s]+))/', $raw, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $value = $match[3] !== '' ? $match[3] : ($match[4] !== '' ? $match[4] : $match[5]);
                    $attrs[strtolower($match[1])] = $value;
                }
            }
            return $attrs;
        }

        private static function truthy($value): bool
        {
            if (is_bool($value)) {
                return $value;
            }
            return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
        }

        private static function esc(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }
    }
}

/**
 * Admin dashboard, settings and reset tools.
 */
if (!class_exists('ModoRatings_Admin')) {
    final class ModoRatings_Admin
    {
        public static function init(): void
        {
            ModoRatings_Repo::ensureTables();
            self::handleActions();
            if (class_exists('\Core\Hooks')) {
                \Core\Hooks::addAction('admin_head', [self::class, 'headAssets']);
                \Core\Hooks::addAction('admin_footer', [self::class, 'footerAssets']);
            }
        }

        private static function handleActions(): void
        {
            if (!class_exists('\Core\Auth') || !\Core\Auth::check()) {
                return;
            }
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['mrt_action'])) {
                return;
            }
            if (($_GET['id'] ?? '') !== ModoRatings::ID) {
                return;
            }
            if (!\Core\Auth::can('manage_settings')) {
                self::redirect('mrt_view=dashboard&mrt_notice=capability');
            }
            if (!class_exists('\Core\Security') || !\Core\Security::verifyCsrfToken((string) ($_POST['csrf_token'] ?? ''))) {
                self::redirect('mrt_view=dashboard&mrt_notice=csrf');
            }

            $action = (string) $_POST['mrt_action'];
            if ($action === 'save_settings') {
                self::saveSettings($_POST);
                self::redirect('mrt_view=settings&mrt_notice=saved');
            }
            if ($action === 'reset_item') {
                $count = ModoRatings_Repo::resetItem((int) ($_POST['item_id'] ?? 0));
                self::audit('modo_ratings.reset_item', 'item:' . (int) ($_POST['item_id'] ?? 0));
                ModoRatings::purgeCache();
                self::redirect('mrt_view=dashboard&mrt_notice=reset&mrt_count=' . $count);
            }
            if ($action === 'reset_all') {
                $count = ModoRatings_Repo::resetAll();
                self::audit('modo_ratings.reset_all', ModoRatings::ID);
                ModoRatings::purgeCache();
                self::redirect('mrt_view=dashboard&mrt_notice=reset_all&mrt_count=' . $count);
            }
        }

        /** @param array<string,mixed> $post */
        private static function saveSettings(array $post): void
        {
            $type = (string) ($post['default_type'] ?? 'stars');
            if (!in_array($type, ['stars', 'thumbs', 'updown'], true)) {
                $type = 'stars';
            }
            $color = (string) ($post['star_color'] ?? '#f59e0b');
            if (preg_match('/^#[0-9a-f]{3,8}$/i', $color) !== 1) {
                $color = '#f59e0b';
            }

            $values = [
                'default_type' => $type,
                'allow_guests' => isset($post['allow_guests']) ? '1' : '0',
                'cooldown'     => (string) max(0, min(86400, (int) ($post['cooldown'] ?? 60))),
                'rate_limit'   => (string) max(1, min(1000, (int) ($post['rate_limit'] ?? 30))),
                'schema'       => isset($post['schema']) ? '1' : '0',
                'show_count'   => isset($post['show_count']) ? '1' : '0',
                'star_color'   => $color,
            ];
            foreach ($values as $key => $value) {
                ModoRatings::setOption($key, $value);
            }
            if (!empty($post['secret_reset'])) {
                ModoRatings::resetSecret();
            }
            self::audit('modo_ratings.settings', ModoRatings::ID);
            ModoRatings::purgeCache();
        }

        public static function headAssets(): void
        {
            if (($_GET['id'] ?? '') !== ModoRatings::ID) {
                return;
            }
            echo '<link rel="stylesheet" href="' . self::esc(ModoRatings::assetUrl('admin.css')) . '">' . PHP_EOL;
        }

        public static function footerAssets(): void
        {
            if (($_GET['id'] ?? '') !== ModoRatings::ID) {
                return;
            }
            echo '<script src="' . self::esc(ModoRatings::assetUrl('admin.js')) . '" defer></script>' . PHP_EOL;
        }

        public static function render(): void
        {
            if (!class_exists('\Core\Auth') || !\Core\Auth::can('manage_settings')) {
                echo '<div class="card"><p>' . self::esc(ModoRatings::t('You do not have permission to manage ratings.')) . '</p></div>';
                return;
            }

            $view = (string) ($_GET['mrt_view'] ?? 'dashboard');
            if (!in_array($view, ['dashboard', 'settings', 'help'], true)) {
                $view = 'dashboard';
            }
            $notice = (string) ($_GET['mrt_notice'] ?? '');
            $count = (int) ($_GET['mrt_count'] ?? 0);

            echo '<div class="mrt-admin">';
            echo '<div class="page-header"><div><h1 class="page-title">' . self::esc(ModoRatings::t('Modo Ratings')) . '</h1>';
            echo '<p style="color:var(--text-muted);font-size:13px;margin:4px 0 0;">'
                . self::esc(ModoRatings::t('Stars, thumbs and plus/minus ratings with spam protection.')) . '</p></div></div>';

            echo '<nav class="mrt-tabs">';
            foreach (['dashboard' => 'Dashboard', 'settings' => 'Settings', 'help' => 'Help'] as $key => $label) {
                $class = $view === $key ? ' is-active' : '';
                echo '<a class="mrt-tab' . $class . '" href="' . self::esc(ModoRatings::adminUrl('mrt_view=' . $key)) . '">'
                    . self::esc(ModoRatings::t($label)) . '</a>';
            }
            echo '</nav>';

            self::notice($notice, $count);

            if ($view === 'settings') {
                self::renderSettings();
            } elseif ($view === 'help') {
                self::renderHelp();
            } else {
                self::renderDashboard();
            }
            echo '</div>';
        }

        private static function notice(string $notice, int $count): void
        {
            if ($notice === '') {
                return;
            }
            $map = [
                'saved'      => ['success', ModoRatings::t('Settings saved.')],
                'reset'      => ['success', sprintf(ModoRatings::t('Removed %d votes.'), $count)],
                'reset_all'  => ['success', sprintf(ModoRatings::t('Removed %d votes.'), $count)],
                'csrf'       => ['error', ModoRatings::t('Invalid security token. Refresh the page and try again.')],
                'capability' => ['error', ModoRatings::t('You do not have permission to manage ratings.')],
            ];
            [$type, $text] = $map[$notice] ?? ['info', $notice];
            echo '<div class="mrt-notice mrt-notice--' . self::esc($type) . '" role="status">' . self::esc($text) . '</div>';
        }

        private static function renderDashboard(): void
        {
            $summary = ModoRatings_Repo::summary();
            $items = ModoRatings_Repo::listItems(200);

            echo '<div class="mrt-cards">';
            echo '<div class="card mrt-stat"><span class="mrt-stat__value">' . (int) $summary['items'] . '</span><span class="mrt-stat__label">' . self::esc(ModoRatings::t('Rated items')) . '</span></div>';
            echo '<div class="card mrt-stat"><span class="mrt-stat__value">' . (int) $summary['votes'] . '</span><span class="mrt-stat__label">' . self::esc(ModoRatings::t('Votes')) . '</span></div>';
            echo '<div class="card mrt-stat"><span class="mrt-stat__value">' . ($summary['votes'] > 0 ? number_format((float) $summary['average'], 1, '.', '') : '—') . '</span><span class="mrt-stat__label">' . self::esc(ModoRatings::t('Average')) . '</span></div>';
            echo '</div>';

            echo '<div class="card mrt-table-card">';
            echo '<div class="mrt-table-head"><h2>' . self::esc(ModoRatings::t('Rated items')) . '</h2>';
            echo '<form method="post" action="' . self::esc(ModoRatings::adminUrl('mrt_view=dashboard')) . '" data-mrt-confirm="' . self::esc(ModoRatings::t('Remove all votes?')) . '">';
            echo '<input type="hidden" name="csrf_token" value="' . self::esc(\Core\Security::generateCsrfToken()) . '">';
            echo '<input type="hidden" name="mrt_action" value="reset_all">';
            echo '<button type="submit" class="btn btn-danger-ghost">' . self::esc(ModoRatings::t('Reset all votes')) . '</button></form></div>';

            if ($items === []) {
                echo '<p class="mrt-muted">' . self::esc(ModoRatings::t('No ratings yet. Add [modo_rating] to your content.')) . '</p>';
            } else {
                echo '<div class="mrt-table-wrap"><table class="mrt-table"><thead><tr>';
                echo '<th>' . self::esc(ModoRatings::t('Item')) . '</th><th>' . self::esc(ModoRatings::t('Type')) . '</th>';
                echo '<th>' . self::esc(ModoRatings::t('Average')) . '</th><th>' . self::esc(ModoRatings::t('Votes')) . '</th>';
                echo '<th>' . self::esc(ModoRatings::t('Last vote')) . '</th><th></th></tr></thead><tbody>';
                foreach ($items as $item) {
                    $itemId = (int) $item['id'];
                    $type = (string) ($item['rating_type'] ?? 'stars');
                    $title = (string) ($item['page_title'] ?? '');
                    if ($title === '') {
                        $title = (string) ($item['item_key'] ?? '');
                    }
                    $avg = (float) ($item['average'] ?? 0);
                    $votes = (int) ($item['votes'] ?? 0);
                    echo '<tr>';
                    echo '<td><strong>' . self::esc($title) . '</strong><br><code>' . self::esc((string) $item['item_key']) . '</code></td>';
                    echo '<td>' . self::esc($type) . '</td>';
                    echo '<td>' . ($type === 'stars' && $votes > 0 ? number_format($avg, 1, '.', '') : ($type === 'thumbs' ? '👍 ' . (int) ($item['up'] ?? 0) . ' / 👎 ' . (int) ($item['down'] ?? 0) : (string) (int) ($item['votes'] ?? 0))) . '</td>';
                    echo '<td>' . $votes . '</td>';
                    echo '<td>' . self::esc((string) ($item['last_vote'] ?? '—')) . '</td>';
                    echo '<td><form method="post" action="' . self::esc(ModoRatings::adminUrl('mrt_view=dashboard')) . '" data-mrt-confirm="' . self::esc(ModoRatings::t('Remove votes for this item?')) . '">';
                    echo '<input type="hidden" name="csrf_token" value="' . self::esc(\Core\Security::generateCsrfToken()) . '">';
                    echo '<input type="hidden" name="mrt_action" value="reset_item">';
                    echo '<input type="hidden" name="item_id" value="' . $itemId . '">';
                    echo '<button type="submit" class="btn btn-secondary mrt-btn-xs">' . self::esc(ModoRatings::t('Reset')) . '</button></form></td>';
                    echo '</tr>';
                }
                echo '</tbody></table></div>';
            }
            echo '</div>';
        }

        private static function renderSettings(): void
        {
            $checked = static fn(string $key): string => ModoRatings::bool($key) ? ' checked' : '';
            $opt = static fn(string $key): string => ModoRatings::opt($key);
            ?>
            <form method="post" action="<?= self::esc(ModoRatings::adminUrl('mrt_view=settings')) ?>" class="card mrt-settings">
                <input type="hidden" name="csrf_token" value="<?= self::esc(\Core\Security::generateCsrfToken()) ?>">
                <input type="hidden" name="mrt_action" value="save_settings">

                <div class="form-group">
                    <label class="form-label" for="mrt-default-type"><?php ModoRatings::e('Default rating type'); ?></label>
                    <select class="form-control" id="mrt-default-type" name="default_type">
                        <option value="stars"<?= $opt('default_type') === 'stars' ? ' selected' : '' ?>><?php ModoRatings::e('Stars (1–5)'); ?></option>
                        <option value="thumbs"<?= $opt('default_type') === 'thumbs' ? ' selected' : '' ?>><?php ModoRatings::e('Thumbs up/down'); ?></option>
                        <option value="updown"<?= $opt('default_type') === 'updown' ? ' selected' : '' ?>><?php ModoRatings::e('Plus/minus'); ?></option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-check"><input type="checkbox" name="allow_guests" value="1"<?= $checked('allow_guests') ?>> <span><?php ModoRatings::e('Allow guests to vote'); ?></span></label>
                    <small class="mrt-muted"><?php ModoRatings::e('When disabled, only signed-in users can rate.'); ?></small>
                </div>

                <div class="mrt-grid">
                    <div class="form-group">
                        <label class="form-label" for="mrt-cooldown"><?php ModoRatings::e('Cooldown per voter (seconds)'); ?></label>
                        <input class="form-control" type="number" min="0" max="86400" id="mrt-cooldown" name="cooldown" value="<?= self::esc($opt('cooldown')) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="mrt-rate"><?php ModoRatings::e('Votes per IP per hour'); ?></label>
                        <input class="form-control" type="number" min="1" max="1000" id="mrt-rate" name="rate_limit" value="<?= self::esc($opt('rate_limit')) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="mrt-star-color"><?php ModoRatings::e('Star colour'); ?></label>
                    <input class="form-control mrt-color" type="color" id="mrt-star-color" name="star_color" value="<?= self::esc($opt('star_color')) ?>">
                </div>

                <div class="form-group">
                    <label class="form-check"><input type="checkbox" name="show_count" value="1"<?= $checked('show_count') ?>> <span><?php ModoRatings::e('Show vote count'); ?></span></label>
                    <label class="form-check"><input type="checkbox" name="schema" value="1"<?= $checked('schema') ?>> <span><?php ModoRatings::e('Add AggregateRating JSON-LD'); ?></span></label>
                </div>

                <div class="form-group">
                    <label class="form-check"><input type="checkbox" name="secret_reset" value="1"> <span><?php ModoRatings::e('Reset the signing secret (invalidates old tokens)'); ?></span></label>
                </div>

                <button type="submit" class="btn btn-primary"><?php ModoRatings::e('Save settings'); ?></button>
            </form>
            <?php
        }

        private static function renderHelp(): void
        {
            ?>
            <div class="card mrt-help">
                <h2><?php ModoRatings::e('Shortcode'); ?></h2>
                <pre><code>[modo_rating]
[modo_rating id="12" type="stars"]
[modo_rating id="12" type="thumbs" label="Czy to pomogło?"]
[modo_rating key="product-42" type="updown"]
[modo_rating id="12" readonly="1"]</code></pre>
                <p><?php ModoRatings::e('Use the current page ID by default or pass a page ID / custom key.'); ?></p>

                <h2><?php ModoRatings::e('Template functions'); ?></h2>
                <pre><code>&lt;?php echo modo_rating(['id' =&gt; 12, 'type' =&gt; 'stars']); ?&gt;
&lt;?php echo modo_rating_average(12); ?&gt;
&lt;?php echo modo_rating_count(12); ?&gt;</code></pre>

                <h2><?php ModoRatings::e('Data'); ?></h2>
                <p><?php ModoRatings::e('Votes are stored in modo_rating_votes; items live in modo_rating_items. Only a keyed voter hash is stored — no raw IP address.'); ?></p>

                <h2><?php ModoRatings::e('Caching'); ?></h2>
                <p><?php ModoRatings::e('Voting works with full-page cache. The voter sees an instant update; other visitors may see the previous average until the cache refreshes.'); ?></p>
            </div>
            <?php
        }

        private static function redirect(string $query): void
        {
            if (!headers_sent()) {
                header('Location: ' . ModoRatings::adminUrl($query), true, 303);
            }
            exit;
        }

        private static function audit(string $action, string $target): void
        {
            if (class_exists('\Core\Audit')) {
                \Core\Audit::log($action, $target);
            }
        }

        private static function esc(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }
    }
}

// Public template helpers.
if (!function_exists('modo_rating')) {
    /** @param array<string,mixed> $args */
    function modo_rating(array $args = []): string
    {
        $type = ModoRatings::normalizeType((string) ($args['type'] ?? ModoRatings::opt('default_type', 'stars')));
        $key = ModoRatings::itemKey($args + ['type' => $type]);
        if ($key === '') {
            return '';
        }
        return ModoRatings_Frontend::renderWidget($key, $type, $args);
    }
}

if (!function_exists('modo_rating_average')) {
    function modo_rating_average($id, string $type = 'stars'): ?float
    {
        $type = ModoRatings::normalizeType($type);
        $key = ModoRatings::itemKey(['id' => (string) $id, 'type' => $type]);
        $item = $key !== '' ? ModoRatings_Repo::findItem($key) : null;
        if ($item === null) {
            return null;
        }
        $agg = ModoRatings_Repo::aggregate((int) $item['id']);
        return $agg['count'] > 0 ? (float) $agg['average'] : null;
    }
}

if (!function_exists('modo_rating_count')) {
    function modo_rating_count($id, string $type = 'stars'): int
    {
        $type = ModoRatings::normalizeType($type);
        $key = ModoRatings::itemKey(['id' => (string) $id, 'type' => $type]);
        $item = $key !== '' ? ModoRatings_Repo::findItem($key) : null;
        return $item !== null ? (int) ModoRatings_Repo::aggregate((int) $item['id'])['count'] : 0;
    }
}

ModoRatings::init();

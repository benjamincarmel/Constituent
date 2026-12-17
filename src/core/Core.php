<?php
/**
 * Core framework classes — small enough to live together.
 *
 *   Settings  key/value platform settings (branding, signup, anti-spam keys…)
 *   Csrf      per-session token for every logged-in POST form
 *   View      renders src/views/{name}.php inside a layout
 *   Router    maps "path/{id}" patterns to controller methods + guards
 *   Throttle  simple DB-backed rate limiter
 *   Audit     writes the admin-visible audit log
 *   Migrator  applies database/migrations/NNN_*.sql on top of schema.sql
 *
 * To add a page: add a route in src/routes.php, a controller method, and a
 * view under src/views/. Controllers are auto-loaded from src/controllers.
 */
namespace App;

/* =====================================================================
 * Settings
 * ===================================================================== */
class Settings
{
    private static ?array $cache = null;

    /** Defaults for every known setting. Add new platform settings here. */
    public const DEFAULTS = [
        'app_name'          => 'Constituent',
        'tagline'           => 'Customer feedback that drives action.',
        'accent_color'      => '#5f8f6e',
        'logo_path'         => '',
        'og_image_path'     => '',
        'support_email'     => '',
        'mail_from'         => '',
        'allow_signup'      => '0',   // public self-registration (new businesses start "pending")
        'landing_enabled'   => '1',   // show marketing landing page at "/" for logged-out visitors
        'default_max_surveys'   => '0',
        'default_max_responses' => '0',
        'default_max_members'   => '3',
        'turnstile_site_key'    => '',
        'turnstile_secret'      => '',
        'footer_text'       => '',
        'schema_version'    => '1',
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = self::DEFAULTS;
            try {
                foreach (DB::all('SELECT name, value FROM {settings}') as $row) {
                    self::$cache[$row['name']] = $row['value'];
                }
            } catch (\Throwable $e) {
                // Table missing (mid-install) — fall back to defaults.
            }
        }
        return self::$cache;
    }

    public static function get(string $key, $default = null)
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function set(string $key, $value): void
    {
        $exists = DB::value('SELECT COUNT(*) FROM {settings} WHERE name = ?', [$key]);
        if ($exists) {
            DB::update('settings', ['value' => (string)$value], 'name = ?', [$key]);
        } else {
            DB::insert('settings', ['name' => $key, 'value' => (string)$value]);
        }
        self::$cache = null;
    }
}

/* =====================================================================
 * Csrf
 * ===================================================================== */
class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function verify(): bool
    {
        $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        return is_string($sent) && hash_equals(self::token(), $sent);
    }

    /**
     * Stateless signed token for public forms (works inside third-party
     * iframes where session cookies may be blocked). Encodes survey id + time.
     */
    public static function signed(string $scope): string
    {
        $ts = time();
        return $ts . '.' . hash_hmac('sha256', $scope . '|' . $ts, (string)config('app.key'));
    }

    /** Valid if signed for $scope, at least $minAge seconds old (bot check) and not expired. */
    public static function checkSigned(string $scope, ?string $token, int $minAge = 1, int $maxAge = 86400): bool
    {
        if (!$token || !str_contains($token, '.')) return false;
        [$ts, $sig] = explode('.', $token, 2);
        $age = time() - (int)$ts;
        $expected = hash_hmac('sha256', $scope . '|' . (int)$ts, (string)config('app.key'));
        return hash_equals($expected, $sig) && $age >= $minAge && $age <= $maxAge;
    }
}

/* =====================================================================
 * View
 * ===================================================================== */
class View
{
    /** Shared data available to every view and layout (set by controllers). */
    public static array $shared = [];

    /**
     * Render a view inside a layout. Layouts: app (signed-in shell),
     * auth (centred card), public (survey/wall), landing, print, none.
     */
    public static function render(string $view, array $data = [], string $layout = 'app'): void
    {
        $data = array_merge(self::$shared, $data);
        $content = self::partial($view, $data);
        if ($layout === 'none') {
            echo $content;
            return;
        }
        extract($data, EXTR_SKIP);
        include CN_ROOT . '/src/views/layouts/' . $layout . '.php';
    }

    /** Render a view to a string (no layout). */
    public static function partial(string $view, array $data = []): string
    {
        extract(array_merge(self::$shared, $data), EXTR_SKIP);
        ob_start();
        include CN_ROOT . '/src/views/' . $view . '.php';
        return ob_get_clean();
    }
}

/* =====================================================================
 * Router
 * ===================================================================== */
class Router
{
    private array $routes = [];

    /**
     * Register a route.
     *   $methods  'GET', 'POST' or 'GET|POST'
     *   $pattern  'app/surveys/{id}/edit'  ({id} = digits, {slug}/{token} = url-safe text)
     *   $handler  [ControllerClass::class, 'method']
     *   $guard    null | guest | auth | admin | business | owner
     *   $csrf     false to skip session CSRF on POST (public forms use signed tokens instead)
     */
    public function add(string $methods, string $pattern, array $handler, ?string $guard = null, bool $csrf = true): void
    {
        $regex = preg_replace(
            ['/\\\{id\\\}/', '/\\\{(slug|token|format)\\\}/'],
            ['(\d+)', '([A-Za-z0-9_-]+)'],
            preg_quote(trim($pattern, '/'), '#')
        );
        $this->routes[] = [explode('|', $methods), '#^' . $regex . '$#', $handler, $guard, $csrf];
    }

    public function dispatch(string $path, string $method): void
    {
        $path = trim($path, '/');
        $allowed = false;
        foreach ($this->routes as [$methods, $regex, $handler, $guard, $csrf]) {
            if (!preg_match($regex, $path, $m)) continue;
            $allowed = true;
            if (!in_array($method, $methods, true)) continue;

            Auth::guard($guard);
            if ($method === 'POST' && $csrf && !Csrf::verify()) {
                http_response_code(419);
                flash('error', 'Your session expired. Please try again.');
                back();
            }
            array_shift($m);
            [$class, $fn] = $handler;
            (new $class())->$fn(...array_map(fn($v) => ctype_digit($v) ? (int)$v : $v, $m));
            return;
        }
        abort($allowed ? 405 : 404, $allowed ? 'Method not allowed.' : '');
    }
}

/* =====================================================================
 * Throttle — "max N hits per bucket per window".
 * ===================================================================== */
class Throttle
{
    /** Returns true when the action is allowed (and records the hit). */
    public static function hit(string $bucket, int $max, int $windowSeconds): bool
    {
        $since = gmdate('Y-m-d H:i:s', time() - $windowSeconds);
        $count = (int)DB::value('SELECT COUNT(*) FROM {throttle} WHERE bucket = ? AND created_at > ?', [$bucket, $since]);
        if ($count >= $max) return false;
        DB::insert('throttle', ['bucket' => $bucket, 'created_at' => now()]);
        // Opportunistic cleanup (~1% of requests) keeps the table small.
        if (random_int(1, 100) === 1) {
            DB::delete('throttle', 'created_at < ?', [days_ago(2)]);
        }
        return true;
    }

    public static function clear(string $bucket): void
    {
        DB::delete('throttle', 'bucket = ?', [$bucket]);
    }
}

/* =====================================================================
 * Audit
 * ===================================================================== */
class Audit
{
    public static function log(string $action, string $detail = '', ?int $businessId = null): void
    {
        try {
            DB::insert('audit_log', [
                'user_id'     => Auth::realId(),
                'business_id' => $businessId ?? (Auth::business()['id'] ?? null),
                'action'      => $action,
                'detail'      => mb_substr($detail, 0, 500),
                'ip'          => client_ip(),
                'created_at'  => now(),
            ]);
        } catch (\Throwable $e) {
            // Never let logging break a request.
        }
    }
}

/* =====================================================================
 * Migrator
 * ===================================================================== */
class Migrator
{
    /** Highest migration number shipped with this codebase. Bump when adding a file. */
    public const SCHEMA_VERSION = 1;

    /** Split an SQL file into statements and run each with the table prefix applied. */
    public static function runFile(string $file, string $prefix): void
    {
        $sql = str_replace('{p}', $prefix, file_get_contents($file));
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (preg_split('/;\s*$/m', $sql) as $stmt) {
            if (trim($stmt) !== '') {
                DB::pdo()->exec($stmt);
            }
        }
    }

    /** Apply database/migrations/NNN_name.sql files newer than the stored schema_version. */
    public static function migrate(): void
    {
        $current = (int)Settings::get('schema_version', 1);
        if ($current >= self::SCHEMA_VERSION) return;
        $files = glob(CN_ROOT . '/database/migrations/*.sql') ?: [];
        sort($files);
        foreach ($files as $file) {
            $n = (int)basename($file);
            if ($n > $current) {
                self::runFile($file, (string)config('db.prefix', ''));
                Settings::set('schema_version', $n);
            }
        }
    }
}

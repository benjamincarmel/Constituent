<?php
/**
 * Global helper functions used by controllers and views.
 * Keep these small and dependency-free; anything bigger belongs in a class.
 */

use App\DB;
use App\Settings;

/* ---------- Output & escaping ---------- */

/** HTML-escape for safe output. Use on EVERY dynamic value in views. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** JSON encoded and escaped for an HTML attribute, e.g. data-chart="<?= ja($data) ?>". */
function ja($data): string
{
    return e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/* ---------- Config & URLs ---------- */

function config(string $key, $default = null)
{
    $value = $GLOBALS['CN_CONFIG'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function setting(string $key, $default = null)
{
    return Settings::get($key, $default);
}

/** Absolute base URL without trailing slash, e.g. https://feedback.example.com */
function base_url(): string
{
    return rtrim((string)config('app.url', ''), '/');
}

/**
 * Build an app URL for a route path ("app/inbox") with optional query.
 * Honours the pretty_urls flag set in install.php (mod_rewrite via .htaccess).
 */
function url(string $path = '', array $query = []): string
{
    $path = trim($path, '/');
    if (config('app.pretty_urls', true)) {
        $u = base_url() . '/' . $path;
        return $query ? $u . '?' . http_build_query($query) : $u;
    }
    $q = $path !== '' ? array_merge(['r' => $path], $query) : $query;
    return base_url() . '/index.php' . ($q ? '?' . http_build_query($q) : '');
}

/** Versioned static asset URL (cache-busts when the file changes). */
function asset(string $path): string
{
    $file = CN_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 1;
    return base_url() . '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

/** Public URL of an uploaded file stored under /uploads. */
function upload_url(?string $path): ?string
{
    return $path ? base_url() . '/uploads/' . ltrim($path, '/') : null;
}

function redirect(string $path, array $query = []): void
{
    $target = preg_match('#^https?://#', $path) ? $path : url($path, $query);
    header('Location: ' . $target);
    exit;
}

function back(string $fallback = ''): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref && str_starts_with($ref, base_url())) {
        header('Location: ' . $ref);
        exit;
    }
    redirect($fallback);
}

/** Current route path (without query), e.g. "app/inbox". */
function current_route(): string
{
    return trim((string)($_GET['r'] ?? ''), '/');
}

/** True when the current route starts with $prefix — used for nav highlighting. */
function route_is(string $prefix): bool
{
    $r = current_route();
    return $r === $prefix || str_starts_with($r, rtrim($prefix, '/') . '/');
}

/* ---------- Request input ---------- */

function input(string $key, $default = null)
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function input_int(string $key, int $default = 0): int
{
    $v = input($key);
    return is_numeric($v) ? (int)$v : $default;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Repopulate a form field after a validation error. */
function old(string $key, $default = '')
{
    return $_SESSION['_old'][$key] ?? $default;
}

function keep_old(): void
{
    $_SESSION['_old'] = array_map(fn($v) => is_string($v) ? $v : '', array_diff_key($_POST, ['password' => 1, '_csrf' => 1]));
}

/* ---------- Flash messages ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash'], $_SESSION['_old']);
    return $f;
}

/* ---------- Dates ---------- */

/** Current UTC timestamp in DB format. */
function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** UTC timestamp N days ago (negative = future). */
function days_ago(int $days): string
{
    return gmdate('Y-m-d H:i:s', time() - $days * 86400);
}

/** Format a UTC DB timestamp in the given (or current business) timezone. */
function fmt_date(?string $utc, string $format = 'M j, Y g:i a', ?string $tz = null): string
{
    if (!$utc) {
        return '—';
    }
    $tz = $tz ?: current_tz();
    try {
        $d = new DateTime($utc, new DateTimeZone('UTC'));
        $d->setTimezone(new DateTimeZone($tz));
        return $d->format($format);
    } catch (Throwable $e) {
        return $utc;
    }
}

/** "3 hours ago"-style relative time. */
function time_ago(?string $utc): string
{
    if (!$utc) {
        return 'never';
    }
    $diff = time() - strtotime($utc . ' UTC');
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 86400 * 7) return floor($diff / 86400) . 'd ago';
    return fmt_date($utc, 'M j, Y');
}

/** Timezone for display: the signed-in business's, else the instance default. */
function current_tz(): string
{
    $b = \App\Auth::business();
    return $b['timezone'] ?? (string)config('app.timezone', 'UTC');
}

/* ---------- Strings & misc ---------- */

function slugify(string $text, int $max = 60): string
{
    $text = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text), '-'));
    return substr($text ?: 'item', 0, $max);
}

/** Short random URL-safe id, e.g. for survey links. Avoids look-alike characters. */
function random_slug(int $len = 8): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyz23456789';
    $s = '';
    for ($i = 0; $i < $len; $i++) {
        $s .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $s;
}

function str_limit(?string $s, int $len = 120): string
{
    $s = (string)$s;
    return mb_strlen($s) > $len ? rtrim(mb_substr($s, 0, $len - 1)) . '…' : $s;
}

function initials(?string $name): string
{
    $parts = preg_split('/\s+/', trim((string)$name)) ?: [];
    $i = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $i .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $i ?: '•';
}

/** "Jane Doe" → "Jane D." for public testimonials. */
function public_name(?string $name): string
{
    $parts = preg_split('/\s+/', trim((string)$name)) ?: [];
    if (!$parts || $parts[0] === '') return 'Verified customer';
    $out = $parts[0];
    if (count($parts) > 1) $out .= ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.';
    return $out;
}

function number(float|int|null $n, int $dec = 0): string
{
    return $n === null ? '—' : number_format((float)$n, $dec);
}

/** Valid #rrggbb colour or fallback. */
function safe_color(?string $c, string $fallback = '#5f8f6e'): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c) ? strtolower($c) : $fallback;
}

/** Safe http(s) URL or null. */
function safe_url(?string $u): ?string
{
    $u = trim((string)$u);
    return ($u !== '' && filter_var($u, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $u)) ? $u : null;
}

function abort(int $code, string $message = ''): void
{
    http_response_code($code);
    \App\View::render('public/error', [
        'code' => $code,
        'message' => $message ?: ($code === 404 ? 'We couldn’t find that page.' : 'Something went wrong.'),
    ], 'auth');
    exit;
}

/** Inline SVG icon from the registry in App\Icons. */
function icon(string $name, string $class = 'i'): string
{
    return \App\Icons::svg($name, $class);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(\App\Csrf::token()) . '">';
}

/** Sentiment label → CSS modifier + human text. */
function sentiment_badge(?string $label): string
{
    $label = $label ?: 'neutral';
    $map = ['positive' => 'Positive', 'neutral' => 'Neutral', 'negative' => 'Negative'];
    return '<span class="sent sent--' . e($label) . '"><i></i>' . e($map[$label] ?? 'Neutral') . '</span>';
}

/** NPS score → promoter / passive / detractor. */
function nps_group(?int $score): ?string
{
    if ($score === null) return null;
    return $score >= 9 ? 'promoter' : ($score >= 7 ? 'passive' : 'detractor');
}

/** Render stars for a 1–5 rating. */
function stars(?float $rating): string
{
    if ($rating === null) return '';
    $full = (int)round($rating);
    $out = '<span class="stars" aria-label="' . e(number_format($rating, 1)) . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) {
        $out .= '<span class="' . ($i <= $full ? 'on' : '') . '">★</span>';
    }
    return $out . '</span>';
}

/** Render a partial from src/views/partials with its own isolated variables. */
function partial(string $name, array $vars = []): string
{
    return \App\View::partial('partials/' . $name, $vars);
}

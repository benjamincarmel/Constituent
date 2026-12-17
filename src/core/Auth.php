<?php
/**
 * Auth — sessions, roles and tenant (business) context.
 *
 * Roles:
 *   admin   — instance operator; manages businesses, users, platform settings.
 *   owner   — small-business owner; full control of their workspace.
 *   member  — team login inside a business; everything except settings/team.
 *
 * Impersonation: an admin can "sign in as" a business owner for support.
 * The admin's id is kept in $_SESSION['impersonator_id'] so Audit records
 * the real actor and a banner offers "Return to admin".
 */
namespace App;

class Auth
{
    private static ?array $user = null;
    private static ?array $business = null;
    private static bool $loaded = false;

    /** Currently signed-in user row (or null). */
    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = $_SESSION['user_id'] ?? null;
            if ($id) {
                self::$user = DB::one('SELECT * FROM {users} WHERE id = ? AND status = ?', [$id, 'active']);
                if (!self::$user) {
                    unset($_SESSION['user_id']);
                } elseif (self::$user['business_id']) {
                    self::$business = DB::one('SELECT * FROM {businesses} WHERE id = ?', [self::$user['business_id']]);
                }
            }
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        return isset(self::user()['id']) ? (int)self::user()['id'] : null;
    }

    /** The human actually at the keyboard (the admin while impersonating). */
    public static function realId(): ?int
    {
        return isset($_SESSION['impersonator_id']) ? (int)$_SESSION['impersonator_id'] : self::id();
    }

    /** Business row for owner/member users. */
    public static function business(): ?array
    {
        self::user();
        return self::$business;
    }

    public static function businessId(): int
    {
        return (int)(self::business()['id'] ?? 0);
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    public static function isOwner(): bool
    {
        return (self::user()['role'] ?? '') === 'owner';
    }

    public static function impersonating(): bool
    {
        return !empty($_SESSION['impersonator_id']);
    }

    /** Check credentials. Returns the user row or an error string. */
    public static function attempt(string $email, string $password): array|string
    {
        $email = strtolower(trim($email));
        $bucket = 'login:' . client_ip();
        if (!Throttle::hit($bucket, 10, 900)) {
            return 'Too many attempts. Please wait 15 minutes and try again.';
        }
        $user = DB::one('SELECT * FROM {users} WHERE email = ?', [$email]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return 'That email and password don’t match.';
        }
        if ($user['status'] !== 'active') {
            return 'This login has been disabled. Contact your administrator.';
        }
        if ($user['business_id']) {
            $status = DB::value('SELECT status FROM {businesses} WHERE id = ?', [$user['business_id']]);
            if ($status === 'pending') return 'Your account is awaiting approval. We’ll email you once it’s active.';
            if ($status === 'suspended') return 'This workspace is suspended. Contact your administrator.';
        }
        Throttle::clear($bucket);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        }
        return $user;
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        DB::update('users', ['last_login_at' => now()], 'id = ?', [$user['id']]);
        self::$loaded = false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$loaded = false;
        self::$user = self::$business = null;
    }

    /** Admin → become a business owner (support mode). */
    public static function impersonate(array $user): void
    {
        $_SESSION['impersonator_id'] = self::id();
        $_SESSION['user_id'] = (int)$user['id'];
        self::$loaded = false;
    }

    public static function stopImpersonating(): void
    {
        if (!empty($_SESSION['impersonator_id'])) {
            $_SESSION['user_id'] = (int)$_SESSION['impersonator_id'];
            unset($_SESSION['impersonator_id']);
            self::$loaded = false;
        }
    }

    /** Where a user lands after login. */
    public static function home(): string
    {
        return self::isAdmin() ? 'admin' : 'app';
    }

    /** Route guard used by the Router. */
    public static function guard(?string $guard): void
    {
        if ($guard === null) return;
        $user = self::user();

        if ($guard === 'guest') {
            if ($user) redirect(self::home());
            return;
        }
        if (!$user) {
            $_SESSION['intended'] = current_route();
            redirect('login');
        }
        if ($guard === 'admin' && !self::isAdmin()) abort(403, 'Admins only.');
        if (in_array($guard, ['business', 'owner'], true)) {
            if (self::isAdmin()) redirect('admin');
            $b = self::business();
            if (!$b || $b['status'] !== 'active') {
                self::logout();
                flash('error', 'This workspace is not active.');
                redirect('login');
            }
            if ($guard === 'owner' && !self::isOwner()) abort(403, 'Only the workspace owner can do that.');
        }
    }
}

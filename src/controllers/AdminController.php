<?php
/**
 * AdminController — the instance operator's console.
 *
 * Businesses: create, approve, suspend/reactivate, set limits, edit, delete,
 * and "sign in as" for support. Users: all logins, add admins, reset
 * passwords, disable. Settings: white-label branding, signup, anti-spam.
 */
namespace App;

class AdminController
{
    /* ---------------- Dashboard ---------------- */

    public function dashboard(): void
    {
        $since = days_ago(30);
        $stats = [
            'businesses' => (int)DB::value("SELECT COUNT(*) FROM {businesses}"),
            'active'     => (int)DB::value("SELECT COUNT(*) FROM {businesses} WHERE status = 'active'"),
            'pending'    => (int)DB::value("SELECT COUNT(*) FROM {businesses} WHERE status = 'pending'"),
            'suspended'  => (int)DB::value("SELECT COUNT(*) FROM {businesses} WHERE status = 'suspended'"),
            'users'      => (int)DB::value("SELECT COUNT(*) FROM {users}"),
            'surveys'    => (int)DB::value("SELECT COUNT(*) FROM {surveys}"),
            'live'       => (int)DB::value("SELECT COUNT(*) FROM {surveys} WHERE status = 'live'"),
            'responses'  => (int)DB::value("SELECT COUNT(*) FROM {responses}"),
            'responses30' => (int)DB::value("SELECT COUNT(*) FROM {responses} WHERE created_at >= ?", [$since]),
            'negative30' => (int)DB::value("SELECT COUNT(*) FROM {responses} WHERE created_at >= ? AND sentiment_label = 'negative'", [$since]),
        ];
        // Daily platform volume (UTC days).
        $byDay = [];
        foreach (DB::all("SELECT SUBSTR(created_at, 1, 10) AS d, COUNT(*) AS c FROM {responses} WHERE created_at >= ? GROUP BY SUBSTR(created_at, 1, 10)", [$since]) as $r) {
            $byDay[$r['d']] = (int)$r['c'];
        }
        $trend = ['labels' => [], 'count' => []];
        for ($i = 29; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', time() - $i * 86400);
            $trend['labels'][] = date('M j', strtotime($d));
            $trend['count'][] = $byDay[$d] ?? 0;
        }
        $top = DB::all("SELECT b.id, b.name, b.status, COUNT(r.id) AS responses,
                AVG(r.rating) AS rating, AVG(r.sentiment) AS sentiment
            FROM {businesses} b LEFT JOIN {responses} r ON r.business_id = b.id AND r.created_at >= ?
            GROUP BY b.id, b.name, b.status ORDER BY responses DESC LIMIT 6", [$since]);
        $pending = DB::all("SELECT b.*, u.name AS owner_name, u.email AS owner_email FROM {businesses} b
            LEFT JOIN {users} u ON u.business_id = b.id AND u.role = 'owner' WHERE b.status = 'pending' ORDER BY b.created_at");
        $audit = DB::all('SELECT a.*, u.name AS user_name FROM {audit_log} a LEFT JOIN {users} u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8');
        View::render('admin/dashboard', compact('stats', 'trend', 'top', 'pending', 'audit') + ['title' => 'Overview']);
    }

    /* ---------------- Businesses ---------------- */

    public function businesses(): void
    {
        $q = (string)input('q', '');
        $status = (string)input('status', '');
        $sql = "SELECT b.*, u.name AS owner_name, u.email AS owner_email, u.last_login_at,
                (SELECT COUNT(*) FROM {surveys} s WHERE s.business_id = b.id) AS surveys,
                (SELECT COUNT(*) FROM {responses} r WHERE r.business_id = b.id) AS responses,
                (SELECT COUNT(*) FROM {responses} r WHERE r.business_id = b.id AND r.created_at >= ?) AS responses30
            FROM {businesses} b LEFT JOIN {users} u ON u.business_id = b.id AND u.role = 'owner' WHERE 1 = 1";
        $p = [days_ago(30)];
        if ($q !== '') {
            $sql .= ' AND (b.name LIKE ? OR u.email LIKE ? OR u.name LIKE ?)';
            array_push($p, "%$q%", "%$q%", "%$q%");
        }
        if (in_array($status, ['active', 'pending', 'suspended'], true)) {
            $sql .= ' AND b.status = ?';
            $p[] = $status;
        }
        $rows = DB::all($sql . ' ORDER BY b.created_at DESC', $p);
        $counts = [];
        foreach (DB::all('SELECT status, COUNT(*) AS c FROM {businesses} GROUP BY status') as $r) $counts[$r['status']] = (int)$r['c'];
        View::render('admin/businesses', ['title' => 'Businesses', 'rows' => $rows, 'q' => $q, 'status' => $status, 'counts' => $counts]);
    }

    /** Shared by admin "new business" and public signup. Returns business id. */
    public static function createBusiness(string $business, string $ownerName, string $email, string $password, string $status = 'active', array $extra = []): int
    {
        return DB::transaction(function () use ($business, $ownerName, $email, $password, $status, $extra) {
            $slug = slugify($business, 50);
            while (DB::value('SELECT id FROM {businesses} WHERE slug = ?', [$slug])) $slug = slugify($business, 44) . '-' . random_slug(4);
            $id = DB::insert('businesses', array_merge([
                'name' => $business,
                'slug' => $slug,
                'brand_color' => safe_color(setting('accent_color')),
                'timezone' => (string)config('app.timezone', 'UTC'),
                'status' => $status,
                'max_surveys' => (int)setting('default_max_surveys', 0),
                'max_responses_month' => (int)setting('default_max_responses', 0),
                'max_members' => (int)setting('default_max_members', 3),
                'webhook_secret' => bin2hex(random_bytes(16)),
                'alert_email' => $email,
                'created_at' => now(),
                'updated_at' => now(),
            ], $extra));
            DB::insert('users', [
                'business_id' => $id, 'role' => 'owner', 'name' => $ownerName, 'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            // Starter tags so the inbox is useful on day one.
            foreach ([['Follow up', '#d4741a'], ['Staff', '#5f8f6e'], ['Product', '#4b6cb7'], ['Idea', '#8e5bb5']] as [$n, $c]) {
                DB::insert('tags', ['business_id' => $id, 'name' => $n, 'color' => $c]);
            }
            return $id;
        });
    }

    public function businessNew(): void
    {
        if (is_post()) {
            $name = mb_substr((string)input('name'), 0, 160);
            $owner = mb_substr((string)input('owner_name'), 0, 120);
            $email = strtolower((string)input('email'));
            $password = (string)($_POST['password'] ?? '');
            $error = null;
            if ($name === '' || $owner === '') $error = 'Business and owner name are required.';
            elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid owner email.';
            elseif (DB::value('SELECT id FROM {users} WHERE email = ?', [$email])) $error = 'A login with that email already exists.';
            elseif ($password !== '' && strlen($password) < 8) $error = 'Passwords need at least 8 characters.';
            if ($error) {
                keep_old();
                flash('error', $error);
                redirect('admin/businesses/new');
            }
            $generated = $password === '';
            if ($generated) $password = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 14);
            $id = self::createBusiness($name, $owner, $email, $password, 'active', [
                'industry' => mb_substr((string)input('industry'), 0, 80) ?: null,
                'timezone' => in_array(input('timezone'), \DateTimeZone::listIdentifiers(), true) ? input('timezone') : (string)config('app.timezone', 'UTC'),
                'max_surveys' => max(0, input_int('max_surveys')),
                'max_responses_month' => max(0, input_int('max_responses_month')),
                'max_members' => max(0, input_int('max_members')),
            ]);
            Audit::log('business.create', $name, $id);
            if (input('send_welcome')) {
                Notifier::mail($email, 'Your ' . setting('app_name') . ' workspace is ready',
                    "Hi $owner,\n\nYour feedback workspace for $name is ready.\n\nSign in: " . url('login') . "\nEmail: $email\nPassword: $password\n\nPlease change your password after signing in.");
            }
            flash('success', "$name created." . ($generated ? " Temporary password: $password" : ''));
            redirect('admin/businesses/' . $id);
        }
        View::render('admin/business_form', ['title' => 'Add business', 'b' => null, 'owner' => null]);
    }

    public function businessEdit(int $id): void
    {
        $b = DB::one('SELECT * FROM {businesses} WHERE id = ?', [$id]) ?? abort(404);
        $owner = DB::one("SELECT * FROM {users} WHERE business_id = ? AND role = 'owner' ORDER BY id LIMIT 1", [$id]);
        if (is_post()) {
            $name = mb_substr((string)input('name'), 0, 160);
            if ($name === '') {
                flash('error', 'Name is required.');
                redirect('admin/businesses/' . $id);
            }
            DB::update('businesses', [
                'name' => $name,
                'industry' => mb_substr((string)input('industry'), 0, 80) ?: null,
                'timezone' => in_array(input('timezone'), \DateTimeZone::listIdentifiers(), true) ? input('timezone') : $b['timezone'],
                'max_surveys' => max(0, input_int('max_surveys')),
                'max_responses_month' => max(0, input_int('max_responses_month')),
                'max_members' => max(0, input_int('max_members')),
                'admin_notes' => mb_substr((string)input('admin_notes'), 0, 5000) ?: null,
                'updated_at' => now(),
            ], 'id = ?', [$id]);
            Audit::log('business.update', $name, $id);
            flash('success', 'Business updated.');
            redirect('admin/businesses/' . $id);
        }
        $users = DB::all('SELECT * FROM {users} WHERE business_id = ? ORDER BY role DESC, name', [$id]);
        $surveys = DB::all('SELECT * FROM {surveys} WHERE business_id = ? ORDER BY created_at DESC', [$id]);
        $summary = Insights::forRange($id, $b['timezone'], '30')->summary();
        $usage = (int)DB::value('SELECT COUNT(*) FROM {responses} WHERE business_id = ? AND created_at >= ?', [$id, gmdate('Y-m-01 00:00:00')]);
        View::render('admin/business_form', ['title' => $b['name'], 'b' => $b, 'owner' => $owner, 'users' => $users, 'surveys' => $surveys, 'summary' => $summary, 'usage' => $usage]);
    }

    public function businessStatus(int $id): void
    {
        $b = DB::one('SELECT * FROM {businesses} WHERE id = ?', [$id]) ?? abort(404);
        $status = (string)input('status');
        if (!in_array($status, ['active', 'suspended'], true)) back('admin/businesses');
        DB::update('businesses', ['status' => $status, 'updated_at' => now()], 'id = ?', [$id]);
        $wasPending = $b['status'] === 'pending';
        Audit::log('business.' . ($wasPending && $status === 'active' ? 'approve' : $status), $b['name'], $id);
        if ($wasPending && $status === 'active') {
            $owner = DB::one("SELECT * FROM {users} WHERE business_id = ? AND role = 'owner' LIMIT 1", [$id]);
            if ($owner) Notifier::mail($owner['email'], 'You’re approved — welcome to ' . setting('app_name'), "Hi {$owner['name']},\n\nYour workspace for {$b['name']} is now active.\nSign in: " . url('login'));
        }
        flash('success', $b['name'] . ($status === 'active' ? ($wasPending ? ' approved.' : ' reactivated.') : ' suspended. Their forms stop accepting feedback.'));
        back('admin/businesses');
    }

    public function businessDelete(int $id): void
    {
        $b = DB::one('SELECT * FROM {businesses} WHERE id = ?', [$id]) ?? abort(404);
        if (input('confirm') !== $b['name']) {
            flash('error', 'Type the business name exactly to confirm deletion.');
            redirect('admin/businesses/' . $id);
        }
        Upload::delete($b['logo_path']);
        // Child rows go via FK cascades; explicit deletes keep MyISAM/legacy hosts clean too.
        $sids = array_column(DB::all('SELECT id FROM {surveys} WHERE business_id = ?', [$id]), 'id');
        if ($sids) {
            $rids = array_column(DB::all('SELECT id FROM {responses} WHERE survey_id IN (' . DB::in($sids) . ')', $sids), 'id');
            foreach (array_chunk($rids, 500) as $chunk) {
                DB::delete('answers', 'response_id IN (' . DB::in($chunk) . ')', $chunk);
                DB::delete('notes', 'response_id IN (' . DB::in($chunk) . ')', $chunk);
                DB::delete('response_tags', 'response_id IN (' . DB::in($chunk) . ')', $chunk);
            }
            DB::delete('responses', 'survey_id IN (' . DB::in($sids) . ')', $sids);
            DB::delete('questions', 'survey_id IN (' . DB::in($sids) . ')', $sids);
        }
        foreach (['surveys', 'tags', 'updates', 'users'] as $t) DB::delete($t, 'business_id = ?', [$id]);
        DB::delete('businesses', 'id = ?', [$id]);
        Audit::log('business.delete', $b['name'], null);
        flash('success', $b['name'] . ' and all of its data were deleted.');
        redirect('admin/businesses');
    }

    public function impersonate(int $id): void
    {
        $owner = DB::one("SELECT * FROM {users} WHERE business_id = ? AND role = 'owner' AND status = 'active' ORDER BY id LIMIT 1", [$id]);
        $b = DB::one('SELECT * FROM {businesses} WHERE id = ?', [$id]);
        if (!$owner || !$b || $b['status'] !== 'active') {
            flash('error', 'You can only sign in as an active business with an active owner.');
            back('admin/businesses');
        }
        Audit::log('admin.impersonate', $b['name'], $id);
        Auth::impersonate($owner);
        flash('info', 'You’re viewing ' . $b['name'] . ' as its owner.');
        redirect('app');
    }

    /* ---------------- Users ---------------- */

    public function users(): void
    {
        $q = (string)input('q', '');
        $sql = 'SELECT u.*, b.name AS business_name FROM {users} u LEFT JOIN {businesses} b ON b.id = u.business_id WHERE 1 = 1';
        $p = [];
        if ($q !== '') {
            $sql .= ' AND (u.name LIKE ? OR u.email LIKE ? OR b.name LIKE ?)';
            array_push($p, "%$q%", "%$q%", "%$q%");
        }
        $rows = DB::all($sql . " ORDER BY CASE WHEN u.role = 'admin' THEN 0 ELSE 1 END, u.created_at DESC LIMIT 500", $p);
        View::render('admin/users', ['title' => 'Users', 'rows' => $rows, 'q' => $q]);
    }

    public function userCreate(): void
    {
        $name = mb_substr((string)input('name'), 0, 120);
        $email = strtolower((string)input('email'));
        $password = (string)($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            flash('error', 'Name, valid email and an 8+ character password are required.');
            redirect('admin/users');
        }
        if (DB::value('SELECT id FROM {users} WHERE email = ?', [$email])) {
            flash('error', 'That email is already in use.');
            redirect('admin/users');
        }
        DB::insert('users', ['business_id' => null, 'role' => 'admin', 'name' => $name, 'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('admin.user.create', $email, null);
        flash('success', "Admin $name added.");
        redirect('admin/users');
    }

    public function userPassword(int $id): void
    {
        $u = DB::one('SELECT * FROM {users} WHERE id = ?', [$id]) ?? abort(404);
        $password = (string)($_POST['password'] ?? '');
        if (strlen($password) < 8) {
            flash('error', 'Passwords need at least 8 characters.');
            back('admin/users');
        }
        DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => now()], 'id = ?', [$id]);
        Audit::log('admin.user.password', $u['email'], $u['business_id'] ? (int)$u['business_id'] : null);
        flash('success', 'Password reset for ' . $u['email'] . '.');
        back('admin/users');
    }

    public function userStatus(int $id): void
    {
        $u = DB::one('SELECT * FROM {users} WHERE id = ?', [$id]) ?? abort(404);
        if ($id === Auth::realId()) {
            flash('error', 'You can’t disable yourself.');
            back('admin/users');
        }
        $status = $u['status'] === 'active' ? 'suspended' : 'active';
        DB::update('users', ['status' => $status, 'updated_at' => now()], 'id = ?', [$id]);
        Audit::log('admin.user.' . $status, $u['email'], $u['business_id'] ? (int)$u['business_id'] : null);
        flash('success', $u['email'] . ($status === 'active' ? ' enabled.' : ' disabled.'));
        back('admin/users');
    }

    public function userDelete(int $id): void
    {
        $u = DB::one('SELECT * FROM {users} WHERE id = ?', [$id]) ?? abort(404);
        if ($id === Auth::realId() || $u['role'] === 'owner') {
            flash('error', $u['role'] === 'owner' ? 'Owners are removed by deleting their business.' : 'You can’t delete yourself.');
            back('admin/users');
        }
        if ($u['role'] === 'admin' && (int)DB::value("SELECT COUNT(*) FROM {users} WHERE role = 'admin'") <= 1) {
            flash('error', 'Keep at least one admin.');
            back('admin/users');
        }
        DB::delete('users', 'id = ?', [$id]);
        Audit::log('admin.user.delete', $u['email'], $u['business_id'] ? (int)$u['business_id'] : null);
        flash('success', $u['email'] . ' deleted.');
        back('admin/users');
    }

    /* ---------------- Settings & audit ---------------- */

    public function settings(): void
    {
        if (is_post()) {
            $text = ['app_name' => 120, 'tagline' => 190, 'support_email' => 190, 'mail_from' => 190, 'footer_text' => 300,
                'turnstile_site_key' => 120, 'turnstile_secret' => 120];
            foreach ($text as $k => $max) Settings::set($k, mb_substr((string)input($k, ''), 0, $max));
            Settings::set('app_name', setting('app_name') ?: 'Constituent');
            Settings::set('accent_color', safe_color(input('accent_color')));
            foreach (['allow_signup', 'landing_enabled'] as $k) Settings::set($k, input($k) ? '1' : '0');
            foreach (['default_max_surveys', 'default_max_responses', 'default_max_members'] as $k) Settings::set($k, (string)max(0, input_int($k)));
            try {
                foreach (['logo_path' => 'logo', 'og_image_path' => 'og_image'] as $key => $field) {
                    if (input('remove_' . $field)) {
                        Upload::delete(setting($key));
                        Settings::set($key, '');
                    }
                    if ($path = Upload::image($field, 'brand', 4_000_000)) {
                        Upload::delete(setting($key));
                        Settings::set($key, $path);
                    }
                }
            } catch (\RuntimeException $e) {
                flash('error', $e->getMessage());
                redirect('admin/settings');
            }
            Audit::log('admin.settings', 'Platform settings updated', null);
            flash('success', 'Settings saved.');
            redirect('admin/settings');
        }
        View::render('admin/settings', ['title' => 'Platform settings', 's' => Settings::all()]);
    }

    public function audit(): void
    {
        $page = max(1, input_int('page', 1));
        $rows = DB::all('SELECT a.*, u.name AS user_name, u.email AS user_email, b.name AS business_name FROM {audit_log} a
            LEFT JOIN {users} u ON u.id = a.user_id LEFT JOIN {businesses} b ON b.id = a.business_id
            ORDER BY a.id DESC LIMIT 50 OFFSET ' . (($page - 1) * 50));
        $total = (int)DB::value('SELECT COUNT(*) FROM {audit_log}');
        View::render('admin/audit', ['title' => 'Audit log', 'rows' => $rows, 'page' => $page, 'pages' => max(1, (int)ceil($total / 50))]);
    }
}

<?php
/**
 * AuthController — sign in/out, optional self-signup, password reset.
 * Self-signup is OFF by default; when on, new businesses start "pending"
 * until an admin approves them (Admin → Businesses).
 */
namespace App;

class AuthController
{
    public function login(): void
    {
        if (is_post()) {
            $result = Auth::attempt((string)input('email'), (string)($_POST['password'] ?? ''));
            if (is_string($result)) {
                keep_old();
                flash('error', $result);
                redirect('login');
            }
            Auth::login($result);
            Audit::log('auth.login', $result['email'], $result['business_id'] ? (int)$result['business_id'] : null);
            $intended = $_SESSION['intended'] ?? '';
            unset($_SESSION['intended']);
            redirect($intended && !str_starts_with($intended, 'log') ? $intended : Auth::home());
        }
        View::render('auth/login', ['title' => 'Sign in'], 'auth');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('login');
    }

    public function register(): void
    {
        if (setting('allow_signup') !== '1') abort(404);
        if (is_post()) {
            $business = mb_substr((string)input('business'), 0, 160);
            $name = mb_substr((string)input('name'), 0, 120);
            $email = strtolower((string)input('email'));
            $password = (string)($_POST['password'] ?? '');
            $error = null;
            if ($business === '' || $name === '') $error = 'Please fill in every field.';
            elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter a valid email.';
            elseif (strlen($password) < 8) $error = 'Use at least 8 characters for your password.';
            elseif (DB::value('SELECT id FROM {users} WHERE email = ?', [$email])) $error = 'That email already has an account.';
            elseif (!Throttle::hit('signup:' . client_ip(), 5, 3600)) $error = 'Too many sign-ups from your network. Try again later.';
            if ($error) {
                keep_old();
                flash('error', $error);
                redirect('register');
            }
            $id = AdminController::createBusiness($business, $name, $email, $password, 'pending');
            Audit::log('business.signup', $business, $id);
            foreach (DB::all("SELECT email FROM {users} WHERE role = 'admin' AND status = 'active'") as $a) {
                Notifier::mail($a['email'], 'New business awaiting approval: ' . $business, "$business ($name, $email) signed up.\nApprove: " . url('admin/businesses', ['status' => 'pending']));
            }
            flash('success', 'Thanks! Your workspace is awaiting approval — we’ll email you when it’s ready.');
            redirect('login');
        }
        View::render('auth/register', ['title' => 'Create your workspace'], 'auth');
    }

    public function forgot(): void
    {
        if (is_post()) {
            $email = strtolower((string)input('email'));
            if (Throttle::hit('forgot:' . client_ip(), 5, 3600)) {
                $user = DB::one("SELECT * FROM {users} WHERE email = ? AND status = 'active'", [$email]);
                if ($user) {
                    $token = bin2hex(random_bytes(24));
                    DB::insert('password_resets', ['user_id' => $user['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600)]);
                    Notifier::mail($user['email'], 'Reset your ' . setting('app_name') . ' password',
                        "Hi {$user['name']},\n\nReset your password with this link (valid for 1 hour):\n" . url('reset/' . $token) . "\n\nIf you didn’t ask for this, you can ignore this email.");
                }
            }
            flash('success', 'If that email has an account, a reset link is on its way.');
            redirect('login');
        }
        View::render('auth/forgot', ['title' => 'Reset password'], 'auth');
    }

    public function reset(string $token): void
    {
        $row = DB::one('SELECT * FROM {password_resets} WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?', [hash('sha256', $token), now()]);
        if (!$row) {
            flash('error', 'That reset link is invalid or has expired.');
            redirect('forgot');
        }
        if (is_post()) {
            $password = (string)($_POST['password'] ?? '');
            if (strlen($password) < 8) {
                flash('error', 'Use at least 8 characters.');
                redirect('reset/' . $token);
            }
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => now()], 'id = ?', [$row['user_id']]);
            DB::update('password_resets', ['used_at' => now()], 'id = ?', [$row['id']]);
            flash('success', 'Password updated. You can sign in now.');
            redirect('login');
        }
        View::render('auth/reset', ['title' => 'Choose a new password', 'token' => $token], 'auth');
    }
}

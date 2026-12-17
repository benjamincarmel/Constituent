<?php
/**
 * AccountController — the signed-in user's own profile and password,
 * plus "Return to admin" when an admin is impersonating a business.
 */
namespace App;

class AccountController
{
    public function index(): void
    {
        $user = Auth::user();
        if (is_post()) {
            $name = mb_substr((string)input('name'), 0, 120);
            $email = strtolower((string)input('email'));
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash('error', 'Please enter your name and a valid email.');
                redirect('account');
            }
            if (DB::value('SELECT id FROM {users} WHERE email = ? AND id <> ?', [$email, $user['id']])) {
                flash('error', 'That email is already in use.');
                redirect('account');
            }
            $data = ['name' => $name, 'email' => $email, 'updated_at' => now()];
            $new = (string)($_POST['new_password'] ?? '');
            if ($new !== '') {
                if (!password_verify((string)($_POST['current_password'] ?? ''), $user['password_hash']) && !Auth::impersonating()) {
                    flash('error', 'Your current password is incorrect.');
                    redirect('account');
                }
                if (strlen($new) < 8) {
                    flash('error', 'Use at least 8 characters for your new password.');
                    redirect('account');
                }
                $data['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
            }
            DB::update('users', $data, 'id = ?', [$user['id']]);
            Audit::log('account.update', $email);
            flash('success', 'Account updated.');
            redirect('account');
        }
        View::render('app/account', ['title' => 'Your account', 'user' => $user]);
    }

    public function stopImpersonating(): void
    {
        $bid = Auth::businessId();
        Auth::stopImpersonating();
        Audit::log('admin.impersonate.stop', '', $bid ?: null);
        redirect($bid ? 'admin/businesses/' . $bid : 'admin');
    }
}

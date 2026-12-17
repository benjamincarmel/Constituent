<?php
/**
 * SettingsController — a business's own workspace settings:
 * brand (logo + colour), timezone, review link, alerts (email/Slack/Discord),
 * webhook, testimonial wall, tags and team logins.
 */
namespace App;

class SettingsController
{
    public function index(): void
    {
        $b = Auth::business();
        if (is_post()) {
            $data = [
                'name' => mb_substr((string)input('name'), 0, 160) ?: $b['name'],
                'industry' => mb_substr((string)input('industry'), 0, 80) ?: null,
                'website' => safe_url(input('website')),
                'brand_color' => safe_color(input('brand_color'), $b['brand_color']),
                'timezone' => in_array(input('timezone'), \DateTimeZone::listIdentifiers(), true) ? input('timezone') : $b['timezone'],
                'review_url' => safe_url(input('review_url')),
                'alerts_enabled' => input('alerts_enabled') ? 1 : 0,
                'alert_email' => filter_var(input('alert_email'), FILTER_VALIDATE_EMAIL) ?: null,
                'alert_threshold' => max(0, min(10, input_int('alert_threshold', 6))),
                'alert_rating' => max(1, min(5, input_int('alert_rating', 3))),
                'slack_webhook' => safe_url(input('slack_webhook')),
                'discord_webhook' => safe_url(input('discord_webhook')),
                'webhook_url' => safe_url(input('webhook_url')),
                'wall_enabled' => input('wall_enabled') ? 1 : 0,
                'updated_at' => now(),
            ];
            if (input('regenerate_secret') || !$b['webhook_secret']) $data['webhook_secret'] = bin2hex(random_bytes(16));
            try {
                if (input('remove_logo')) {
                    Upload::delete($b['logo_path']);
                    $data['logo_path'] = null;
                }
                if ($path = Upload::image('logo', 'logos')) {
                    Upload::delete($b['logo_path']);
                    $data['logo_path'] = $path;
                }
            } catch (\RuntimeException $e) {
                flash('error', $e->getMessage());
                redirect('app/settings');
            }
            DB::update('businesses', $data, 'id = ?', [$b['id']]);
            Audit::log('business.settings', $data['name']);
            flash('success', 'Settings saved.');
            redirect('app/settings');
        }
        View::render('app/settings', [
            'title' => 'Settings', 'b' => $b,
            'tags' => DB::all('SELECT t.*, (SELECT COUNT(*) FROM {response_tags} rt WHERE rt.tag_id = t.id) AS uses FROM {tags} t WHERE t.business_id = ? ORDER BY t.name', [$b['id']]),
        ]);
    }

    public function testAlert(): void
    {
        $b = Auth::business();
        $fake = ['id' => 0, 'nps' => 3, 'rating' => 2.0, 'name' => 'Test Customer', 'email' => null, 'consent_contact' => 1,
            'quote' => 'This is a test alert from ' . setting('app_name') . '. Real alerts look just like this.', 'sentiment_label' => 'negative'];
        Notifier::alert($b, ['title' => 'Test survey'], $fake, []);
        flash('success', 'Test alert sent to your configured channels.');
        redirect('app/settings');
    }

    public function addTag(): void
    {
        $name = mb_substr(trim((string)input('name')), 0, 40);
        if ($name !== '' && !DB::value('SELECT id FROM {tags} WHERE business_id = ? AND name = ?', [Auth::businessId(), $name])) {
            DB::insert('tags', ['business_id' => Auth::businessId(), 'name' => $name, 'color' => safe_color(input('color'))]);
            flash('success', "Tag “{$name}” added.");
        }
        back('app/settings');
    }

    public function deleteTag(int $id): void
    {
        $owned = DB::value('SELECT id FROM {tags} WHERE id = ? AND business_id = ?', [$id, Auth::businessId()]);
        if ($owned) {
            DB::delete('response_tags', 'tag_id = ?', [$id]);
            DB::delete('tags', 'id = ?', [$id]);
            flash('success', 'Tag deleted.');
        }
        back('app/settings');
    }

    public function team(): void
    {
        $b = Auth::business();
        View::render('app/team', [
            'title' => 'Team', 'b' => $b,
            'members' => DB::all("SELECT * FROM {users} WHERE business_id = ? ORDER BY CASE WHEN role = 'owner' THEN 0 ELSE 1 END, name", [$b['id']]),
        ]);
    }

    public function addMember(): void
    {
        $b = Auth::business();
        $count = (int)DB::value("SELECT COUNT(*) FROM {users} WHERE business_id = ? AND role = 'member'", [$b['id']]);
        if ((int)$b['max_members'] > 0 && $count >= (int)$b['max_members']) {
            flash('error', 'Your plan allows ' . $b['max_members'] . ' team logins.');
            redirect('app/team');
        }
        $name = mb_substr((string)input('name'), 0, 120);
        $email = strtolower((string)input('email'));
        $password = (string)($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            flash('error', 'Name, valid email and an 8+ character password are required.');
            redirect('app/team');
        }
        if (DB::value('SELECT id FROM {users} WHERE email = ?', [$email])) {
            flash('error', 'That email already has a login.');
            redirect('app/team');
        }
        DB::insert('users', ['business_id' => $b['id'], 'role' => 'member', 'name' => $name, 'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('team.add', $email);
        if (input('send_welcome')) {
            Notifier::mail($email, 'You’ve been added to ' . $b['name'] . ' on ' . setting('app_name'),
                "Hi $name,\n\nYou now have access to {$b['name']}’s customer feedback.\nSign in: " . url('login') . "\nEmail: $email\nPassword: $password\n\nPlease change your password after signing in.");
        }
        flash('success', "$name added to your team.");
        redirect('app/team');
    }

    public function removeMember(int $id): void
    {
        $u = DB::one("SELECT * FROM {users} WHERE id = ? AND business_id = ? AND role = 'member'", [$id, Auth::businessId()]);
        if ($u) {
            DB::delete('users', 'id = ?', [$id]);
            DB::query('UPDATE {notes} SET user_id = NULL WHERE user_id = ?', [$id]);
            Audit::log('team.remove', $u['email']);
            flash('success', $u['name'] . ' removed.');
        }
        redirect('app/team');
    }
}

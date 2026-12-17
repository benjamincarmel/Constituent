<?php
/**
 * InboxController — the unified feedback inbox (triage + close the loop).
 *
 * Statuses: new → progress (in progress) → resolved, plus archived.
 * Replying to a customer emails them, logs the reply on the timeline and
 * marks the feedback resolved automatically.
 */
namespace App;

class InboxController
{
    public const STATUSES = ['new' => 'New', 'progress' => 'In progress', 'resolved' => 'Resolved', 'archived' => 'Archived'];
    private const PER_PAGE = 25;

    public static function find(int $id): array
    {
        $r = DB::one('SELECT r.*, s.title AS survey_title, s.slug AS survey_slug FROM {responses} r JOIN {surveys} s ON s.id = r.survey_id
            WHERE r.id = ? AND r.business_id = ?', [$id, Auth::businessId()]);
        if (!$r) abort(404, 'Feedback not found.');
        return $r;
    }

    /** Build WHERE clause + params from the filter query string. */
    public static function where(array $f): array
    {
        $w = ['r.business_id = ?'];
        $p = [Auth::businessId()];
        $status = $f['status'] ?? 'inbox';
        if ($status === 'inbox') { $w[] = "r.status <> 'archived'"; }
        elseif (isset(self::STATUSES[$status])) { $w[] = 'r.status = ?'; $p[] = $status; }
        if (!empty($f['q'])) {
            $w[] = '(r.name LIKE ? OR r.email LIKE ? OR r.quote LIKE ? OR r.customer_ref LIKE ? OR r.meta LIKE ? OR r.source LIKE ?)';
            array_push($p, ...array_fill(0, 6, '%' . $f['q'] . '%'));
        }
        if (in_array($f['sentiment'] ?? '', ['positive', 'neutral', 'negative'], true)) { $w[] = 'r.sentiment_label = ?'; $p[] = $f['sentiment']; }
        if (!empty($f['survey'])) { $w[] = 'r.survey_id = ?'; $p[] = (int)$f['survey']; }
        if (!empty($f['source'])) { $w[] = 'r.source = ?'; $p[] = $f['source']; }
        if (!empty($f['tag'])) { $w[] = 'r.id IN (SELECT response_id FROM {response_tags} WHERE tag_id = ?)'; $p[] = (int)$f['tag']; }
        if (!empty($f['followup'])) $w[] = 'r.consent_contact = 1';
        if (!empty($f['starred'])) $w[] = 'r.starred = 1';
        if (!empty($f['email'])) { $w[] = 'r.email = ?'; $p[] = $f['email']; }
        switch ($f['score'] ?? '') {
            case 'promoter': $w[] = 'r.nps >= 9'; break;
            case 'passive': $w[] = 'r.nps BETWEEN 7 AND 8'; break;
            case 'detractor': $w[] = 'r.nps <= 6'; break;
            case 'high': $w[] = 'r.rating >= 4'; break;
            case 'low': $w[] = 'r.rating <= 2'; break;
        }
        if (!empty($f['range']) && isset(DashboardController::RANGES[$f['range']]) && $f['range'] !== 'all') {
            $w[] = 'r.created_at >= ?';
            $p[] = days_ago((int)$f['range']);
        }
        return [implode(' AND ', $w), $p];
    }

    public function index(): void
    {
        $keys = ['status', 'q', 'sentiment', 'survey', 'source', 'tag', 'followup', 'starred', 'score', 'range', 'email'];
        $f = [];
        foreach ($keys as $k) {
            $v = input($k);
            if ($v !== null && $v !== '') $f[$k] = $v;
        }
        $f['status'] ??= 'inbox';
        [$where, $p] = self::where($f);
        $page = max(1, input_int('page', 1));
        $total = (int)DB::value("SELECT COUNT(*) FROM {responses} r WHERE $where", $p);
        $rows = DB::all("SELECT r.*, s.title AS survey_title FROM {responses} r JOIN {surveys} s ON s.id = r.survey_id
            WHERE $where ORDER BY r.created_at DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $p);

        $tagMap = [];
        if ($rows) {
            $ids = array_column($rows, 'id');
            foreach (DB::all('SELECT rt.response_id, t.* FROM {response_tags} rt JOIN {tags} t ON t.id = rt.tag_id WHERE rt.response_id IN (' . DB::in($ids) . ')', $ids) as $t) {
                $tagMap[(int)$t['response_id']][] = $t;
            }
        }
        $bid = Auth::businessId();
        $counts = ['inbox' => 0];
        foreach (DB::all('SELECT status, COUNT(*) AS c FROM {responses} WHERE business_id = ? GROUP BY status', [$bid]) as $r) {
            $counts[$r['status']] = (int)$r['c'];
            if ($r['status'] !== 'archived') $counts['inbox'] += (int)$r['c'];
        }
        View::render('app/inbox', [
            'title' => 'Inbox', 'rows' => $rows, 'f' => $f, 'total' => $total, 'page' => $page,
            'pages' => max(1, (int)ceil($total / self::PER_PAGE)), 'tagMap' => $tagMap, 'counts' => $counts,
            'tags' => DB::all('SELECT * FROM {tags} WHERE business_id = ? ORDER BY name', [$bid]),
            'surveys' => DB::all('SELECT id, title FROM {surveys} WHERE business_id = ? ORDER BY title', [$bid]),
            'sources' => array_column(DB::all('SELECT DISTINCT source FROM {responses} WHERE business_id = ? AND source IS NOT NULL ORDER BY source LIMIT 50', [$bid]), 'source'),
        ]);
    }

    public function show(int $id): void
    {
        $r = self::find($id);
        $bid = Auth::businessId();
        $questions = DB::all('SELECT * FROM {questions} WHERE survey_id = ? ORDER BY position, id', [$r['survey_id']]);
        $answers = FeedbackService::answersFor([$id])[$id] ?? [];
        $notes = DB::all('SELECT n.*, u.name AS user_name FROM {notes} n LEFT JOIN {users} u ON u.id = n.user_id WHERE n.response_id = ? ORDER BY n.created_at', [$id]);
        $tags = DB::all('SELECT * FROM {tags} WHERE business_id = ? ORDER BY name', [$bid]);
        $active = array_map('intval', array_column(DB::all('SELECT tag_id FROM {response_tags} WHERE response_id = ?', [$id]), 'tag_id'));
        $history = $r['email'] ? DB::all('SELECT r.id, r.created_at, r.nps, r.rating, r.sentiment_label, r.quote, s.title AS survey_title FROM {responses} r
            JOIN {surveys} s ON s.id = r.survey_id WHERE r.business_id = ? AND r.email = ? AND r.id <> ? ORDER BY r.created_at DESC LIMIT 10', [$bid, $r['email'], $id]) : [];
        $prev = DB::value('SELECT id FROM {responses} WHERE business_id = ? AND created_at > ? ORDER BY created_at ASC LIMIT 1', [$bid, $r['created_at']]);
        $next = DB::value('SELECT id FROM {responses} WHERE business_id = ? AND created_at < ? ORDER BY created_at DESC LIMIT 1', [$bid, $r['created_at']]);
        $analysis = $r['quote'] ? Sentiment::analyze($r['quote']) : null;
        $themes = $r['quote'] ? Sentiment::themes(implode(' ', array_filter($answers, 'is_string'))) : [];
        View::render('app/inbox_show', compact('r', 'questions', 'answers', 'notes', 'tags', 'active', 'history', 'prev', 'next', 'analysis', 'themes') + ['title' => 'Feedback #' . $id]);
    }

    public function update(int $id): void
    {
        $r = self::find($id);
        $changes = [];
        if (($s = input('status')) && isset(self::STATUSES[$s]) && $s !== $r['status']) {
            $changes['status'] = $s;
            DB::insert('notes', ['response_id' => $id, 'user_id' => Auth::realId(), 'kind' => 'status', 'body' => 'Marked as ' . self::STATUSES[$s], 'created_at' => now()]);
        }
        if (input('toggle') === 'starred') $changes['starred'] = $r['starred'] ? 0 : 1;
        if (input('toggle') === 'featured') {
            if (!$r['featured'] && !$r['consent_testimonial']) {
                flash('error', 'This customer didn’t give permission to publish their feedback.');
                redirect('app/inbox/' . $id);
            }
            $changes['featured'] = $r['featured'] ? 0 : 1;
        }
        if (input('tags_submitted')) {
            $valid = array_map('intval', array_column(DB::all('SELECT id FROM {tags} WHERE business_id = ?', [Auth::businessId()]), 'id'));
            DB::delete('response_tags', 'response_id = ?', [$id]);
            foreach (array_intersect(array_map('intval', (array)($_POST['tags'] ?? [])), $valid) as $tid) {
                DB::insert('response_tags', ['response_id' => $id, 'tag_id' => $tid]);
            }
        }
        if ($changes) DB::update('responses', $changes + ['updated_at' => now()], 'id = ?', [$id]);
        if (input('ajax')) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true]);
            exit;
        }
        flash('success', 'Updated.');
        redirect('app/inbox/' . $id);
    }

    public function note(int $id): void
    {
        self::find($id);
        $body = mb_substr(trim((string)input('body')), 0, 5000);
        if ($body !== '') {
            DB::insert('notes', ['response_id' => $id, 'user_id' => Auth::realId(), 'kind' => 'note', 'body' => $body, 'created_at' => now()]);
            DB::query("UPDATE {responses} SET status = 'progress', updated_at = ? WHERE id = ? AND status = 'new'", [now(), $id]);
        }
        redirect('app/inbox/' . $id);
    }

    public function reply(int $id): void
    {
        $r = self::find($id);
        $b = Auth::business();
        $body = mb_substr(trim((string)input('body')), 0, 8000);
        if (!$r['email'] || $body === '') {
            flash('error', $r['email'] ? 'Write a message first.' : 'This customer didn’t leave an email address.');
            redirect('app/inbox/' . $id);
        }
        $me = Auth::user();
        $subject = mb_substr((string)input('subject'), 0, 190) ?: 'Re: your feedback for ' . $b['name'];
        $sent = Notifier::mail($r['email'], $subject, $body . "\n\n— {$me['name']}, {$b['name']}", $me['email']);
        DB::insert('notes', ['response_id' => $id, 'user_id' => Auth::realId(), 'kind' => 'reply',
            'body' => "To {$r['email']} · $subject\n\n$body" . ($sent ? '' : "\n\n(Delivery could not be confirmed by the mail server.)"), 'created_at' => now()]);
        DB::update('responses', ['status' => 'resolved', 'updated_at' => now()], 'id = ?', [$id]);
        Audit::log('inbox.reply', 'Feedback #' . $id);
        flash($sent ? 'success' : 'info', $sent ? 'Reply sent and feedback marked resolved.' : 'Reply logged and marked resolved, but the server could not confirm email delivery. Check your mail settings.');
        redirect('app/inbox/' . $id);
    }

    public function bulk(): void
    {
        $ids = array_map('intval', (array)($_POST['ids'] ?? []));
        $action = (string)input('action');
        if (!$ids) back('app/inbox');
        $bid = Auth::businessId();
        $owned = array_map('intval', array_column(DB::all('SELECT id FROM {responses} WHERE business_id = ? AND id IN (' . DB::in($ids) . ')', array_merge([$bid], $ids)), 'id'));
        if (!$owned) back('app/inbox');
        $in = DB::in($owned);
        if (isset(self::STATUSES[$action])) {
            DB::query("UPDATE {responses} SET status = ?, updated_at = ? WHERE id IN ($in)", array_merge([$action, now()], $owned));
            flash('success', count($owned) . ' marked ' . strtolower(self::STATUSES[$action]) . '.');
        } elseif (str_starts_with($action, 'tag:')) {
            $tid = (int)substr($action, 4);
            if (DB::value('SELECT id FROM {tags} WHERE id = ? AND business_id = ?', [$tid, $bid])) {
                foreach ($owned as $rid) {
                    if (!DB::value('SELECT COUNT(*) FROM {response_tags} WHERE response_id = ? AND tag_id = ?', [$rid, $tid])) {
                        DB::insert('response_tags', ['response_id' => $rid, 'tag_id' => $tid]);
                    }
                }
                flash('success', 'Tag added to ' . count($owned) . '.');
            }
        } elseif ($action === 'delete' && Auth::isOwner()) {
            foreach (['answers', 'notes', 'response_tags'] as $t) DB::delete($t, "response_id IN ($in)", $owned);
            $surveys = DB::all("SELECT survey_id, COUNT(*) AS c FROM {responses} WHERE id IN ($in) GROUP BY survey_id", $owned);
            DB::delete('responses', "id IN ($in)", $owned);
            foreach ($surveys as $s) DB::query('UPDATE {surveys} SET response_count = response_count - ? WHERE id = ?', [(int)$s['c'], $s['survey_id']]);
            Audit::log('inbox.delete', count($owned) . ' responses');
            flash('success', count($owned) . ' deleted.');
        }
        back('app/inbox');
    }

    public function delete(int $id): void
    {
        $r = self::find($id);
        foreach (['answers', 'notes', 'response_tags'] as $t) DB::delete($t, 'response_id = ?', [$id]);
        DB::delete('responses', 'id = ?', [$id]);
        DB::query('UPDATE {surveys} SET response_count = response_count - 1 WHERE id = ?', [$r['survey_id']]);
        Audit::log('inbox.delete', 'Feedback #' . $id);
        flash('success', 'Feedback deleted.');
        redirect('app/inbox');
    }
}

<?php
/**
 * PublicController — what customers see. No login, mobile-first, fast.
 *
 *   GET  /s/{slug}        the feedback form (also ?embed=1, ?kiosk=1, ?preview=1)
 *   POST /s/{slug}/vote   one-click score capture (fired by JS on load when ?score= is present)
 *   POST /s/{slug}        full submission
 *   GET  /wall/{slug}     public testimonial wall + "You said, we did"
 *
 * URL params: score, src, ref, name, email, ch (link|qr|email|sms) and any
 * other key (staff, location, order_id…) which is stored as metadata.
 * Anti-spam: signed time token (min 2s), honeypot, IP rate limit and
 * optional Cloudflare Turnstile.
 */
namespace App;

class PublicController
{
    private const CHANNELS = ['link', 'qr', 'email', 'sms', 'embed', 'kiosk', 'receipt'];

    /** Load survey + business; handles preview, closed and suspended states. */
    private function load(string $slug, bool $allowPreview = true): array
    {
        $s = DB::one('SELECT * FROM {surveys} WHERE slug = ?', [$slug]);
        if (!$s) abort(404, 'This feedback form doesn’t exist.');
        $b = DB::one('SELECT * FROM {businesses} WHERE id = ?', [$s['business_id']]);
        $preview = $allowPreview && input('preview') && Auth::businessId() === (int)$b['id'];
        if (!$preview && ($b['status'] !== 'active' || $s['status'] !== 'live')) {
            View::render('public/closed', ['title' => $s['title'], 'b' => $b, 's' => $s, 'embed' => (bool)input('embed')], 'public');
            exit;
        }
        return [$s, $b, $preview];
    }

    /** Context captured from the URL, carried through the form in a signed field. */
    private function contextFromQuery(): array
    {
        $ch = (string)input('ch', '');
        if (input('embed')) $ch = 'embed';
        if (input('kiosk')) $ch = 'kiosk';
        $email = strtolower(trim((string)input('email', '')));
        return [
            'source' => substr(preg_replace('/[^A-Za-z0-9 _.-]/', '', (string)input('src', '')), 0, 80) ?: null,
            'ref' => substr(preg_replace('/[^A-Za-z0-9 _.#:\/-]/', '', (string)input('ref', '')), 0, 80) ?: null,
            'channel' => in_array($ch, self::CHANNELS, true) ? $ch : 'link',
            'known_name' => mb_substr(trim((string)input('name', '')), 0, 120) ?: null,
            'known_email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'meta' => FeedbackService::metaFrom($_GET),
            'started_at' => time(),
        ];
    }

    private static function packContext(array $ctx): string
    {
        $data = rtrim(strtr(base64_encode(json_encode($ctx)), '+/', '-_'), '=');
        return $data . '.' . hash_hmac('sha256', $data, (string)config('app.key'));
    }

    private static function unpackContext(?string $packed): array
    {
        if (!$packed || !str_contains($packed, '.')) return [];
        [$data, $sig] = explode('.', $packed, 2);
        if (!hash_equals(hash_hmac('sha256', $data, (string)config('app.key')), $sig)) return [];
        return json_decode(base64_decode(strtr($data, '-_', '+/')), true) ?: [];
    }

    /** Signed handle for a partial (one-click) response. */
    private static function responseToken(int $id): string
    {
        return $id . '.' . substr(hash_hmac('sha256', 'resp|' . $id, (string)config('app.key')), 0, 32);
    }

    private static function checkResponseToken(?string $t): ?int
    {
        if (!$t || !preg_match('/^(\d+)\.([a-f0-9]{32})$/', $t, $m)) return null;
        return hash_equals(substr(hash_hmac('sha256', 'resp|' . $m[1], (string)config('app.key')), 0, 32), $m[2]) ? (int)$m[1] : null;
    }

    public function survey(string $slug): void
    {
        [$s, $b, $preview] = $this->load($slug);
        if (!$preview && FeedbackService::overLimit($b)) {
            View::render('public/closed', ['title' => $s['title'], 'b' => $b, 's' => $s, 'embed' => (bool)input('embed'), 'paused' => true], 'public');
            return;
        }
        $questions = FeedbackService::questions((int)$s['id']);
        $ctx = $this->contextFromQuery();
        $primary = FeedbackService::primaryMetric($questions);
        $score = input('score');
        $prefill = ($primary && is_numeric($score)) ? (int)$score : null;
        $this->renderForm($s, $b, $questions, $ctx, $preview, [], $prefill !== null && $primary ? [(int)$primary['id'] => $prefill] : [], $prefill);
    }

    private function renderForm(array $s, array $b, array $questions, array $ctx, bool $preview, array $errors, array $old, ?int $prefill = null, ?string $rt = null): void
    {
        View::render('public/survey', [
            'title' => $s['title'] . ' · ' . $b['name'],
            's' => $s, 'b' => $b, 'questions' => $questions, 'preview' => $preview,
            'primary' => FeedbackService::primaryMetric($questions),
            'errors' => $errors, 'old' => $old, 'prefill' => $prefill, 'rt' => $rt,
            'ctx' => $ctx, 'ctxPacked' => self::packContext($ctx),
            'token' => Csrf::signed('survey|' . $s['id']),
            'embed' => $ctx['channel'] === 'embed', 'kiosk' => $ctx['channel'] === 'kiosk',
            'accent' => safe_color($s['theme_color'] ?: $b['brand_color']),
            'turnstile' => (string)setting('turnstile_site_key', ''),
        ], 'public');
    }

    /** One-click capture: records the score immediately, returns a handle the form uses to complete it. */
    public function vote(string $slug): void
    {
        header('Content-Type: application/json');
        [$s, $b, $preview] = $this->load($slug, true);
        $ctx = self::unpackContext($_POST['ctx'] ?? null);
        if ($preview || !$ctx || !Csrf::checkSigned('survey|' . $s['id'], $_POST['_t'] ?? null, 0)
            || FeedbackService::overLimit($b) || !Throttle::hit('vote:' . client_ip(), 30, 3600)) {
            echo json_encode(['ok' => false]);
            exit;
        }
        $id = FeedbackService::vote($s, $b, input_int('score', -1), $ctx);
        echo json_encode($id ? ['ok' => true, 'rt' => self::responseToken($id)] : ['ok' => false]);
        exit;
    }

    public function submit(string $slug): void
    {
        [$s, $b, $preview] = $this->load($slug);
        $questions = FeedbackService::questions((int)$s['id']);
        $ctx = self::unpackContext($_POST['ctx'] ?? null) ?: $this->contextFromQuery();
        $rt = $_POST['rt'] ?? null;
        $partial = self::checkResponseToken($rt);
        if ($partial && !DB::value('SELECT id FROM {responses} WHERE id = ? AND survey_id = ? AND completed = 0', [$partial, $s['id']])) $partial = null;

        $answers = (array)($_POST['q'] ?? []);
        $fail = function (string $msg) use ($s, $b, $questions, $ctx, $preview, $answers, $rt) {
            $this->renderForm($s, $b, $questions, $ctx, $preview, ['_form' => $msg], $answers, null, $rt);
            exit;
        };

        // Bot defences.
        if (!empty($_POST['website'])) $fail('Something went wrong. Please try again.');
        if (!Csrf::checkSigned('survey|' . $s['id'], $_POST['_t'] ?? null, 2)) $fail('That was quick! Please take a moment and submit again.');
        if (!$preview && !Throttle::hit('submit:' . client_ip() . ':' . $s['id'], 20, 3600)) $fail('Too many submissions from your network. Please try again later.');
        if (!$preview && !Notifier::turnstileOk($_POST['cf-turnstile-response'] ?? null)) $fail('Please complete the verification and try again.');
        if (!$preview && FeedbackService::overLimit($b)) $fail('This form is temporarily paused. Please try again later.');

        $input = [
            'answers' => $answers,
            'name' => input('name', ''), 'email' => input('email', ''), 'phone' => input('phone', ''),
            'consent_contact' => input('consent_contact'), 'consent_testimonial' => input('consent_testimonial'),
        ];

        if ($preview) {
            $response = ['nps' => null, 'rating' => null];
        } else {
            $result = FeedbackService::submit($s, $b, $input, $ctx, $partial);
            if (!$result['ok']) {
                $this->renderForm($s, $b, $questions, $ctx, $preview, $result['errors'], $answers + $input, null, $rt);
                return;
            }
            $response = $result['response'];
        }

        // Review routing — everyone may review publicly (Google policy); happy customers get the spotlight.
        $reviewUrl = $s['review_routing'] ? ($s['review_url'] ?: $b['review_url']) : null;
        $happy = ($response['rating'] !== null && (float)$response['rating'] >= 4) || ($response['nps'] !== null && (int)$response['nps'] >= 9);

        View::render('public/thanks', [
            'title' => $s['thank_you_title'] ?: 'Thank you!', 's' => $s, 'b' => $b, 'preview' => $preview,
            'reviewUrl' => $reviewUrl, 'happy' => $happy, 'quote' => $response['quote'] ?? null,
            'embed' => ($ctx['channel'] ?? '') === 'embed', 'kiosk' => ($ctx['channel'] ?? '') === 'kiosk',
            'restartUrl' => url('s/' . $s['slug'], array_filter(['kiosk' => ($ctx['channel'] ?? '') === 'kiosk' ? 1 : null, 'src' => $ctx['source'] ?? null])),
            'accent' => safe_color($s['theme_color'] ?: $b['brand_color']),
        ], 'public');
    }

    public function wall(string $slug): void
    {
        $b = DB::one("SELECT * FROM {businesses} WHERE slug = ? AND status = 'active' AND wall_enabled = 1", [$slug]);
        if (!$b) abort(404);
        $items = DB::all('SELECT name, quote, rating, nps, created_at FROM {responses} WHERE business_id = ? AND featured = 1 AND consent_testimonial = 1 AND quote IS NOT NULL ORDER BY created_at DESC LIMIT 60', [$b['id']]);
        $updates = DB::all('SELECT * FROM {updates} WHERE business_id = ? ORDER BY created_at DESC LIMIT 12', [$b['id']]);
        $avg = DB::one('SELECT AVG(rating) AS rating, COUNT(rating) AS n FROM {responses} WHERE business_id = ? AND rating IS NOT NULL', [$b['id']]);
        View::render('public/wall', [
            'title' => 'What customers say about ' . $b['name'], 'b' => $b, 'items' => $items, 'updates' => $updates, 'avg' => $avg,
            'embed' => (bool)input('embed'), 'accent' => safe_color($b['brand_color']),
        ], 'public');
    }
}

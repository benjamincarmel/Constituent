<?php
/**
 * DemoSeeder — optional sample workspace created by the installer so every
 * chart, theme and insight has something to show on day one.
 *
 * Creates "Sunrise Coffee Co." (login: owner@demo.test / demo1234) with two
 * live surveys and ~240 realistic responses over 90 days, tagged by source,
 * staff and location. Delete the business from Admin → Businesses anytime.
 */
namespace App;

class DemoSeeder
{
    private const POSITIVE = [
        'The barista was so friendly and remembered my order. Best latte in town!',
        'Fast service even with a line out the door. Love this place.',
        'Super clean, cozy atmosphere and great music. My favorite spot to work.',
        'Maria was incredibly helpful and the pastries were fresh and delicious.',
        'Quick, friendly and the coffee was perfect. Thank you!',
        'Great value for the price and the staff are always welcoming.',
        'Ordering on the app was easy and my drink was ready when I arrived.',
        'Amazing cold brew and the team is always kind. Highly recommend.',
        'Lovely atmosphere, comfortable seating and excellent espresso.',
        'Alex made my morning — so attentive and professional.',
    ];
    private const NEGATIVE = [
        'Waited almost 20 minutes for a simple drip coffee. Way too slow.',
        'The line was long and the staff seemed overwhelmed. Wait time was frustrating.',
        'My order was wrong and they forgot the oat milk again.',
        'Too expensive for what you get. $7 for a small latte is overpriced.',
        'Tables were dirty and the bathroom needed cleaning.',
        'The online order was missing an item and nobody answered the phone.',
        'Coffee was cold and bland today. Disappointing.',
        'Music was really loud and it was hard to find a seat.',
        'Cashier was rude when I asked a question about the menu.',
        'Parking is impossible and the wait was over 15 minutes.',
    ];
    private const NEUTRAL = [
        'It was fine. Coffee was okay, nothing special.',
        'Decent drinks but the wait was a bit long.',
        'Good coffee, though prices are a little high.',
        'Nice staff but it was crowded.',
    ];
    private const NAMES = ['Jordan Kim', 'Priya Patel', 'Marcus Lee', 'Sofia Garcia', 'Ethan Brooks', 'Hannah Nguyen', 'Diego Ramirez',
        'Chloe Martin', 'Noah Wilson', 'Ava Thompson', 'Liam Carter', 'Mia Robinson', 'Lucas Allen', 'Zoe Wright', 'Owen Hughes', 'Isla Bennett'];

    public static function run(): void
    {
        mt_srand(42);
        $bid = AdminController::createBusiness('Sunrise Coffee Co.', 'Avery Lane', 'owner@demo.test', 'demo1234', 'active', [
            'industry' => 'Café', 'timezone' => (string)config('app.timezone', 'UTC'), 'review_url' => 'https://g.page/r/sunrise-coffee/review',
            'website' => 'https://example.com', 'brand_color' => '#5f8f6e', 'max_members' => 5,
        ]);
        $csat = SurveyController::createSurvey($bid, 'After-visit check-in', Templates::get('csat')['questions'], [
            'status' => 'live', 'review_routing' => 1, 'review_url' => 'https://g.page/r/sunrise-coffee/review',
            'description' => 'Thanks for stopping by! Two quick questions — 20 seconds, tops.',
        ]);
        $nps = SurveyController::createSurvey($bid, 'Loyalty pulse', Templates::get('nps')['questions'], ['status' => 'live']);
        SurveyController::createSurvey($bid, 'Catering feedback', Templates::get('stars')['questions'], ['status' => 'draft']);

        $tags = [];
        foreach (DB::all('SELECT id, name FROM {tags} WHERE business_id = ?', [$bid]) as $t) $tags[$t['name']] = (int)$t['id'];
        $ownerId = (int)DB::value("SELECT id FROM {users} WHERE business_id = ? AND role = 'owner'", [$bid]);

        $sources = [['counter-qr', 'qr', 38], ['receipt', 'qr', 18], ['email', 'email', 20], ['sms', 'sms', 12], ['website', 'embed', 8], ['kiosk', 'kiosk', 4]];
        $staff = ['maria' => 0.9, 'alex' => 0.6, 'jordan' => 0.1];
        $positives = [];

        for ($n = 0; $n < 240; $n++) {
            $daysAgo = (int)floor(pow(mt_rand() / mt_getrandmax(), 1.35) * 89);
            $ts = time() - $daysAgo * 86400 - mt_rand(0, 3600 * 10) - 3600 * 1;
            $hour = [7, 8, 8, 9, 9, 10, 11, 12, 12, 13, 15, 16, 17][mt_rand(0, 12)];
            $ts = strtotime(gmdate('Y-m-d', $ts) . ' 00:00:00 UTC') + ($hour + 8) * 3600 + mt_rand(0, 3599);
            if ($ts > time()) $ts = time() - mt_rand(60, 7200);
            $created = gmdate('Y-m-d H:i:s', $ts);

            $s = self::pick($sources);
            $staffKey = array_rand($staff);
            $loc = mt_rand(0, 100) < 60 ? 'downtown' : 'eastside';
            // Mood improves slightly over time; Maria + downtown skew happier; Eastside has wait issues.
            $mood = 0.62 + $staff[$staffKey] * 0.2 - ($loc === 'eastside' ? 0.12 : 0) + (90 - $daysAgo) / 900;
            $roll = mt_rand() / mt_getrandmax();
            $bucket = $roll < $mood ? 'pos' : ($roll < $mood + 0.12 ? 'neu' : 'neg');

            $isNps = mt_rand(0, 100) < 30;
            $surveyId = $isNps ? $nps : $csat;
            $questions = FeedbackService::questions($surveyId);
            $primary = $questions[0];
            $score = $isNps
                ? ($bucket === 'pos' ? mt_rand(9, 10) : ($bucket === 'neu' ? mt_rand(7, 8) : mt_rand(1, 6)))
                : ($bucket === 'pos' ? mt_rand(4, 5) : ($bucket === 'neu' ? 3 : mt_rand(1, 2)));
            $hasText = mt_rand(0, 100) < 78;
            $text = $hasText ? ($bucket === 'pos' ? self::POSITIVE[array_rand(self::POSITIVE)] : ($bucket === 'neu' ? self::NEUTRAL[array_rand(self::NEUTRAL)] : self::NEGATIVE[array_rand(self::NEGATIVE)])) : null;
            if ($text && $loc === 'eastside' && $bucket === 'neg' && mt_rand(0, 1)) $text = self::NEGATIVE[mt_rand(0, 1)];

            $answers = [(int)$primary['id'] => $score];
            if ($text) {
                foreach ($questions as $q) {
                    if ($q['type'] === 'long_text' && FeedbackService::isVisible($q, $score)) { $answers[(int)$q['id']] = $text; break; }
                }
            }
            $rating = $isNps ? null : (float)$score;
            $sent = Sentiment::blend($text ? Sentiment::analyze($text) : null, Sentiment::fromScore($isNps ? $score : null, $rating));
            $named = mt_rand(0, 100) < 55;
            $name = $named ? self::NAMES[array_rand(self::NAMES)] : null;
            $email = $named ? strtolower(str_replace(' ', '.', $name)) . '@example.com' : null;
            $follow = $bucket === 'neg' && $named && mt_rand(0, 100) < 55 ? 1 : 0;
            $status = $daysAgo > 10 ? (mt_rand(0, 100) < 85 ? 'resolved' : 'archived') : ($daysAgo > 3 ? (mt_rand(0, 1) ? 'progress' : 'resolved') : 'new');
            $consentT = $bucket === 'pos' && $text && mt_rand(0, 100) < 65 ? 1 : 0;

            $rid = DB::insert('responses', [
                'survey_id' => $surveyId, 'business_id' => $bid, 'source' => $s[0], 'channel' => $s[1],
                'customer_ref' => mt_rand(0, 100) < 30 ? 'ORD-' . mt_rand(10000, 99999) : null,
                'meta' => json_encode(['staff' => $staffKey, 'location' => $loc]),
                'name' => $name, 'email' => $email, 'phone' => null,
                'consent_contact' => $follow, 'consent_testimonial' => $consentT, 'featured' => 0,
                'quote' => $text, 'nps' => $isNps ? $score : null, 'rating' => $rating,
                'sentiment' => $sent['score'] ?? null, 'sentiment_label' => $sent['label'] ?? null,
                'status' => $status, 'starred' => mt_rand(0, 100) < 4 ? 1 : 0, 'completed' => $text || mt_rand(0, 3) ? 1 : 0,
                'ip_hash' => null, 'user_agent' => 'Demo', 'duration_sec' => mt_rand(9, 70),
                'created_at' => $created, 'updated_at' => $created,
            ]);
            foreach ($answers as $qid => $v) {
                DB::insert('answers', ['response_id' => $rid, 'question_id' => $qid, 'value_text' => is_int($v) ? null : $v, 'value_number' => is_int($v) ? $v : null]);
            }
            if ($bucket === 'neg' && $status !== 'new' && mt_rand(0, 1)) {
                DB::insert('notes', ['response_id' => $rid, 'user_id' => $ownerId, 'kind' => $email ? 'reply' : 'note',
                    'body' => $email ? "To $email · Sorry about your visit\n\nThank you for letting us know — your next drink is on us. We’ve added a second barista during the morning rush." : 'Shared with the morning shift lead.',
                    'created_at' => gmdate('Y-m-d H:i:s', $ts + 3600 * mt_rand(1, 20))]);
                DB::insert('response_tags', ['response_id' => $rid, 'tag_id' => $tags['Follow up']]);
            }
            if ($text && str_contains(strtolower($text), 'staff') || ($text && preg_match('/barista|cashier|maria|alex/i', $text))) {
                DB::insert('response_tags', ['response_id' => $rid, 'tag_id' => $tags['Staff']]);
            }
            if ($consentT) $positives[] = $rid;
        }
        foreach (array_slice($positives, 0, 6) as $rid) DB::update('responses', ['featured' => 1], 'id = ?', [$rid]);
        foreach ([$csat, $nps] as $sid) {
            DB::query('UPDATE {surveys} SET response_count = (SELECT COUNT(*) FROM {responses} WHERE survey_id = ?), last_response_at = (SELECT MAX(created_at) FROM {responses} WHERE survey_id = ?) WHERE id = ?', [$sid, $sid, $sid]);
        }
        foreach ([
            ['You asked for oat milk at no extra charge — done!', 'Every plant milk is now included in the price.', 40],
            ['A second barista for the morning rush', 'Wait times at Eastside are down by about a third.', 21],
            ['Order-ahead pickup shelf', 'Grab your mobile order without waiting in line.', 6],
        ] as [$t, $b, $d]) {
            DB::insert('updates', ['business_id' => $bid, 'title' => $t, 'body' => $b, 'created_at' => days_ago($d)]);
        }
    }

    private static function pick(array $weighted): array
    {
        $total = array_sum(array_column($weighted, 2));
        $r = mt_rand(1, $total);
        foreach ($weighted as $w) {
            if (($r -= $w[2]) <= 0) return $w;
        }
        return $weighted[0];
    }
}

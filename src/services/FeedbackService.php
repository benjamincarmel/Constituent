<?php
/**
 * FeedbackService — turns a public form submission into a stored response.
 *
 * Pipeline: visible questions (conditional logic) → validation → derived
 * metrics (NPS, 1–5 rating, sentiment, quote) → insert/complete response →
 * counters → alerts + webhook.
 *
 * One-click capture: a score tapped in an email/SMS creates a partial
 * response (completed = 0) via vote(). The full form later completes that
 * same row, so a score is never lost if the customer closes the tab.
 */
namespace App;

class FeedbackService
{
    /** URL params with a built-in meaning; everything else is stored as metadata. */
    public const RESERVED_PARAMS = ['r', 'score', 'src', 'ref', 'name', 'email', 'phone', 'embed', 'kiosk', 'ch', 'preview', 'rt'];

    /** Active questions for a survey, ordered. */
    public static function questions(int $surveyId): array
    {
        $rows = DB::all('SELECT * FROM {questions} WHERE survey_id = ? AND archived = 0 ORDER BY position, id', [$surveyId]);
        foreach ($rows as &$q) {
            $q['options'] = json_decode((string)$q['options'], true) ?: [];
        }
        return $rows;
    }

    /** The first score question — drives conditional follow-ups and one-click links. */
    public static function primaryMetric(array $questions): ?array
    {
        foreach ($questions as $q) {
            if (QuestionTypes::isMetric($q['type'])) return $q;
        }
        return null;
    }

    public static function isVisible(array $q, ?int $primaryScore): bool
    {
        if ($q['show_min'] === null && $q['show_max'] === null) return true;
        if ($primaryScore === null) return false;
        $min = $q['show_min'] === null ? PHP_INT_MIN : (int)$q['show_min'];
        $max = $q['show_max'] === null ? PHP_INT_MAX : (int)$q['show_max'];
        return $primaryScore >= $min && $primaryScore <= $max;
    }

    /** Collect safe metadata from the query string (e.g. staff=alex&location=downtown). */
    public static function metaFrom(array $params): array
    {
        $meta = [];
        foreach ($params as $k => $v) {
            if (in_array($k, self::RESERVED_PARAMS, true) || !is_string($v) || $v === '') continue;
            $k = substr(preg_replace('/[^a-z0-9_]/', '', strtolower((string)$k)), 0, 32);
            if ($k === '' || count($meta) >= 10) continue;
            $meta[$k] = mb_substr(trim($v), 0, 80);
        }
        return $meta;
    }

    /** Has the business hit its monthly response cap? */
    public static function overLimit(array $business): bool
    {
        $max = (int)$business['max_responses_month'];
        if ($max <= 0) return false;
        $count = (int)DB::value('SELECT COUNT(*) FROM {responses} WHERE business_id = ? AND created_at >= ?', [$business['id'], gmdate('Y-m-01 00:00:00')]);
        return $count >= $max;
    }

    /**
     * One-click vote: store the primary score immediately.
     * @return int|null the partial response id
     */
    public static function vote(array $survey, array $business, int $score, array $ctx): ?int
    {
        $questions = self::questions((int)$survey['id']);
        $primary = self::primaryMetric($questions);
        if (!$primary) return null;
        $t = QuestionTypes::TYPES[$primary['type']];
        if ($score < $t['min'] || $score > $t['max']) return null;

        $metrics = self::metrics($questions, [$primary['id'] => $score], null);
        $id = self::store($survey, $business, $metrics, [(int)$primary['id'] => $score], $ctx, null, 0);
        return $id;
    }

    /**
     * Process a full submission.
     * @param array $input  ['answers' => [qid => value], 'name','email','phone','consent_contact','consent_testimonial']
     * @return array{ok: bool, errors?: array, response?: array}
     */
    public static function submit(array $survey, array $business, array $input, array $ctx, ?int $partialId = null): array
    {
        $questions = self::questions((int)$survey['id']);
        $primary = self::primaryMetric($questions);
        $raw = $input['answers'] ?? [];
        $primaryScore = ($primary && isset($raw[$primary['id']]) && is_numeric($raw[$primary['id']])) ? (int)$raw[$primary['id']] : null;

        $errors = [];
        $answers = [];
        foreach ($questions as $q) {
            if ($q['type'] === 'statement' || !self::isVisible($q, $primaryScore)) continue;
            $qid = (int)$q['id'];
            $v = $raw[$qid] ?? null;
            $type = QuestionTypes::TYPES[$q['type']] ?? null;

            if (QuestionTypes::isMetric($q['type'])) {
                $v = is_numeric($v) ? (int)$v : null;
                if ($v !== null && ($v < $type['min'] || $v > $type['max'])) $v = null;
            } elseif ($q['type'] === 'multi') {
                $v = array_values(array_intersect((array)$v, $q['options']));
                $v = $v ? $v : null;
            } elseif ($q['type'] === 'single') {
                $v = in_array($v, $q['options'], true) ? $v : null;
            } elseif ($q['type'] === 'yes_no') {
                $v = in_array($v, ['Yes', 'No'], true) ? $v : null;
            } else {
                $v = is_string($v) ? mb_substr(trim($v), 0, $q['type'] === 'long_text' ? 5000 : 500) : null;
                $v = $v === '' ? null : $v;
            }
            if ($v === null) {
                if ($q['required']) $errors[$qid] = 'Please answer this question.';
                continue;
            }
            $answers[$qid] = $v;
        }

        $email = trim((string)($input['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Please enter a valid email.';
        if ($survey['collect_contact'] === 'required' && $email === '' && empty($ctx['known_email'])) $errors['email'] = 'Please add your email so we can follow up.';
        if (!empty($input['consent_contact']) && $email === '' && trim((string)($input['phone'] ?? '')) === '' && empty($ctx['known_email'])) {
            $errors['email'] = 'Add an email or phone so we can reach you.';
        }
        if ($errors) return ['ok' => false, 'errors' => $errors];

        $metrics = self::metrics($questions, $answers, $input);
        $id = self::store($survey, $business, $metrics, $answers, $ctx, $partialId, 1);
        $response = DB::one('SELECT * FROM {responses} WHERE id = ?', [$id]);

        // Close-the-loop automation.
        if (Notifier::isAlertWorthy($business, $response)) {
            Notifier::alert($business, $survey, $response, $answers);
        }
        Notifier::webhook($business, 'response.created', self::payload($response, $survey, $questions, $answers));

        return ['ok' => true, 'response' => $response];
    }

    /** Derive NPS, rating, sentiment and quote from answers. */
    private static function metrics(array $questions, array $answers, ?array $input): array
    {
        $nps = null;
        $ratings = [];
        $texts = [];
        $quote = null;
        foreach ($questions as $q) {
            $v = $answers[(int)$q['id']] ?? null;
            if ($v === null) continue;
            if ($q['type'] === 'nps' && $nps === null) $nps = (int)$v;
            if (QuestionTypes::isMetric($q['type']) && $q['type'] !== 'nps') {
                $ratings[] = QuestionTypes::toRating($q['type'], (float)$v);
            }
            if (in_array($q['type'], ['long_text', 'short_text'], true)) {
                $texts[] = $v;
                if ($q['type'] === 'long_text' && mb_strlen($v) > mb_strlen((string)$quote)) $quote = $v;
            }
        }
        $rating = $ratings ? round(array_sum($ratings) / count($ratings), 2) : null;
        $text = $texts ? Sentiment::analyze(implode('. ', $texts)) : null;
        $sent = Sentiment::blend($text, Sentiment::fromScore($nps, $rating));

        return [
            'nps' => $nps,
            'rating' => $rating,
            'sentiment' => $sent['score'] ?? null,
            'sentiment_label' => $sent['label'] ?? null,
            'quote' => $quote,
            'name' => $input ? mb_substr(trim((string)($input['name'] ?? '')), 0, 120) : '',
            'email' => $input ? strtolower(trim((string)($input['email'] ?? ''))) : '',
            'phone' => $input ? mb_substr(preg_replace('/[^0-9+()\-\s.]/', '', (string)($input['phone'] ?? '')), 0, 40) : '',
            'consent_contact' => !empty($input['consent_contact']) ? 1 : 0,
            'consent_testimonial' => !empty($input['consent_testimonial']) ? 1 : 0,
        ];
    }

    /** Insert a new response or complete a partial one; writes answers. */
    private static function store(array $survey, array $business, array $m, array $answers, array $ctx, ?int $partialId, int $completed): int
    {
        return DB::transaction(function () use ($survey, $business, $m, $answers, $ctx, $partialId, $completed) {
            $row = [
                'nps' => $m['nps'],
                'rating' => $m['rating'],
                'sentiment' => $m['sentiment'],
                'sentiment_label' => $m['sentiment_label'],
                'quote' => $m['quote'],
                'name' => $m['name'] !== '' ? $m['name'] : ($ctx['known_name'] ?? null),
                'email' => $m['email'] !== '' ? $m['email'] : ($ctx['known_email'] ?? null),
                'phone' => $m['phone'] !== '' ? $m['phone'] : null,
                'consent_contact' => $m['consent_contact'],
                'consent_testimonial' => $m['consent_testimonial'],
                'completed' => $completed,
                'updated_at' => now(),
            ];
            if ($partialId) {
                if (!empty($ctx['started_at'])) $row['duration_sec'] = max(0, min(86400, time() - (int)$ctx['started_at']));
                DB::update('responses', $row, 'id = ? AND survey_id = ?', [$partialId, $survey['id']]);
                DB::delete('answers', 'response_id = ?', [$partialId]);
                $id = $partialId;
            } else {
                $id = DB::insert('responses', $row + [
                    'survey_id' => $survey['id'],
                    'business_id' => $business['id'],
                    'source' => $ctx['source'] ?? null,
                    'customer_ref' => $ctx['ref'] ?? null,
                    'meta' => !empty($ctx['meta']) ? json_encode($ctx['meta'], JSON_UNESCAPED_UNICODE) : null,
                    'channel' => $ctx['channel'] ?? 'link',
                    'status' => 'new',
                    'ip_hash' => hash('sha256', client_ip() . '|' . config('app.key')),
                    'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                    'duration_sec' => !empty($ctx['started_at']) ? max(0, min(86400, time() - (int)$ctx['started_at'])) : null,
                    'created_at' => now(),
                ]);
                DB::query('UPDATE {surveys} SET response_count = response_count + 1, last_response_at = ? WHERE id = ?', [now(), $survey['id']]);
            }
            foreach ($answers as $qid => $v) {
                DB::insert('answers', [
                    'response_id' => $id,
                    'question_id' => $qid,
                    'value_text' => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_int($v) ? null : $v),
                    'value_number' => is_int($v) ? $v : null,
                ]);
            }
            return $id;
        });
    }

    /** Clean JSON payload used by webhooks and the JSON export. */
    public static function payload(array $r, array $survey, array $questions, array $answers): array
    {
        $out = [];
        foreach ($questions as $q) {
            if (array_key_exists((int)$q['id'], $answers)) $out[] = ['question' => $q['label'], 'type' => $q['type'], 'answer' => $answers[(int)$q['id']]];
        }
        return [
            'id' => (int)$r['id'],
            'survey' => ['id' => (int)$survey['id'], 'title' => $survey['title']],
            'submitted_at' => gmdate('c', strtotime($r['created_at'] . ' UTC')),
            'nps' => $r['nps'] !== null ? (int)$r['nps'] : null,
            'rating' => $r['rating'] !== null ? (float)$r['rating'] : null,
            'sentiment' => ['score' => $r['sentiment'] !== null ? (float)$r['sentiment'] : null, 'label' => $r['sentiment_label']],
            'customer' => ['name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone'], 'ref' => $r['customer_ref'], 'wants_follow_up' => (bool)$r['consent_contact']],
            'source' => $r['source'],
            'channel' => $r['channel'],
            'meta' => json_decode((string)$r['meta'], true) ?: (object)[],
            'answers' => $out,
            'url' => url('app/inbox/' . $r['id']),
        ];
    }

    /** Load answers for a set of response ids → [response_id => [question_id => value]]. */
    public static function answersFor(array $responseIds): array
    {
        if (!$responseIds) return [];
        $rows = DB::all('SELECT response_id, question_id, value_text, value_number FROM {answers} WHERE response_id IN (' . DB::in($responseIds) . ')', $responseIds);
        $out = [];
        foreach ($rows as $a) {
            $v = $a['value_number'] !== null ? (float)$a['value_number'] + 0 : $a['value_text'];
            if (is_string($v) && str_starts_with($v, '[')) $v = json_decode($v, true) ?? $v;
            $out[(int)$a['response_id']][(int)$a['question_id']] = $v;
        }
        return $out;
    }
}

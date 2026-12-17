<?php
/**
 * SurveyController — micro-survey builder, sharing kit and QR codes.
 *
 * Questions are edited client-side (assets/js/builder.js) and posted as
 * JSON in "questions_json"; syncQuestions() updates/inserts and archives
 * removed questions that already have answers (so history stays intact).
 */
namespace App;

class SurveyController
{
    /** Load a survey owned by the current business or 404. */
    public static function find(int $id): array
    {
        $s = DB::one('SELECT * FROM {surveys} WHERE id = ? AND business_id = ?', [$id, Auth::businessId()]);
        if (!$s) abort(404, 'Survey not found.');
        return $s;
    }

    public static function publicUrl(array $survey, array $query = []): string
    {
        return url('s/' . $survey['slug'], $query);
    }

    public function index(): void
    {
        $bid = Auth::businessId();
        $surveys = DB::all('SELECT * FROM {surveys} WHERE business_id = ? ORDER BY created_at DESC', [$bid]);
        $stats = [];
        foreach (DB::all('SELECT survey_id, COUNT(*) AS c, AVG(rating) AS rating, AVG(sentiment) AS sentiment FROM {responses}
                WHERE business_id = ? AND created_at >= ? GROUP BY survey_id', [$bid, days_ago(30)]) as $r) {
            $stats[(int)$r['survey_id']] = $r;
        }
        $qcount = [];
        foreach (DB::all('SELECT q.survey_id, COUNT(*) AS c FROM {questions} q JOIN {surveys} s ON s.id = q.survey_id
                WHERE s.business_id = ? AND q.archived = 0 GROUP BY q.survey_id', [$bid]) as $r) {
            $qcount[(int)$r['survey_id']] = (int)$r['c'];
        }
        View::render('app/surveys', ['title' => 'Surveys', 'surveys' => $surveys, 'stats' => $stats, 'qcount' => $qcount]);
    }

    public function create(): void
    {
        $b = Auth::business();
        if ((int)$b['max_surveys'] > 0 && (int)DB::value('SELECT COUNT(*) FROM {surveys} WHERE business_id = ?', [$b['id']]) >= (int)$b['max_surveys']) {
            flash('error', 'Your plan allows ' . $b['max_surveys'] . ' surveys. Delete one or ask your administrator for more.');
            redirect('app/surveys');
        }
        if (is_post()) {
            $tpl = Templates::get((string)input('template')) ?? Templates::get('blank');
            $title = mb_substr((string)input('title'), 0, 190) ?: $tpl['name'];
            $id = self::createSurvey((int)$b['id'], $title, $tpl['questions'], [
                'review_url' => $b['review_url'],
                'review_routing' => $b['review_url'] ? 1 : 0,
            ]);
            Audit::log('survey.create', $title);
            flash('success', 'Survey created. Tweak the questions, then set it live.');
            redirect('app/surveys/' . $id . '/edit');
        }
        View::render('app/survey_new', ['title' => 'New survey', 'templates' => Templates::all()]);
    }

    public static function createSurvey(int $businessId, string $title, array $questions, array $extra = []): int
    {
        do { $slug = random_slug(8); } while (DB::value('SELECT id FROM {surveys} WHERE slug = ?', [$slug]));
        $id = DB::insert('surveys', array_merge([
            'business_id' => $businessId, 'title' => $title, 'slug' => $slug, 'status' => 'draft', 'mode' => 'steps',
            'thank_you_title' => 'Thank you!', 'thank_you_message' => 'Your feedback helps us get better every day.',
            'collect_contact' => 'optional', 'ask_testimonial' => 1, 'kiosk_reset' => 8,
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        foreach (array_values($questions) as $i => $q) {
            DB::insert('questions', [
                'survey_id' => $id, 'type' => $q['type'], 'label' => $q['label'], 'help_text' => $q['help'] ?? null,
                'required' => !empty($q['required']) ? 1 : 0, 'options' => json_encode($q['options'] ?? []),
                'show_min' => $q['show_min'] ?? null, 'show_max' => $q['show_max'] ?? null,
                'position' => $i, 'created_at' => now(),
            ]);
        }
        return $id;
    }

    public function edit(int $id): void
    {
        $s = self::find($id);
        if (is_post()) {
            $theme = input('theme_color') ? safe_color(input('theme_color')) : null;
            $data = [
                'title' => mb_substr((string)input('title'), 0, 190) ?: $s['title'],
                'description' => mb_substr((string)input('description'), 0, 2000) ?: null,
                'mode' => input('mode') === 'classic' ? 'classic' : 'steps',
                'theme_color' => $theme,
                'thank_you_title' => mb_substr((string)input('thank_you_title'), 0, 190) ?: 'Thank you!',
                'thank_you_message' => mb_substr((string)input('thank_you_message'), 0, 2000) ?: null,
                'redirect_url' => safe_url(input('redirect_url')),
                'collect_contact' => in_array(input('collect_contact'), ['off', 'optional', 'required'], true) ? input('collect_contact') : 'optional',
                'ask_testimonial' => input('ask_testimonial') ? 1 : 0,
                'review_routing' => input('review_routing') ? 1 : 0,
                'review_url' => safe_url(input('review_url')),
                'kiosk_reset' => max(3, min(120, input_int('kiosk_reset', 8))),
                'updated_at' => now(),
            ];
            if (in_array(input('status'), ['draft', 'live', 'closed'], true)) $data['status'] = input('status');
            DB::transaction(function () use ($id, $data) {
                DB::update('surveys', $data, 'id = ?', [$id]);
                self::syncQuestions($id, json_decode((string)($_POST['questions_json'] ?? '[]'), true) ?: []);
            });
            Audit::log('survey.update', $data['title']);
            flash('success', 'Survey saved.');
            redirect('app/surveys/' . $id . '/edit');
        }
        $questions = FeedbackService::questions($id);
        View::render('app/survey_edit', ['title' => $s['title'], 's' => $s, 'questions' => $questions, 'types' => QuestionTypes::TYPES]);
    }

    /** Apply the builder's JSON to the questions table. */
    private static function syncQuestions(int $surveyId, array $items): void
    {
        $existing = [];
        foreach (DB::all('SELECT id FROM {questions} WHERE survey_id = ? AND archived = 0', [$surveyId]) as $r) $existing[(int)$r['id']] = true;
        $kept = [];
        foreach (array_slice(array_values($items), 0, 30) as $pos => $q) {
            $type = (string)($q['type'] ?? '');
            $label = mb_substr(trim((string)($q['label'] ?? '')), 0, 500);
            if (!QuestionTypes::exists($type) || $label === '') continue;
            $options = QuestionTypes::hasChoices($type)
                ? array_values(array_unique(array_filter(array_map(fn($o) => mb_substr(trim((string)$o), 0, 120), (array)($q['options'] ?? [])), 'strlen')))
                : [];
            $row = [
                'type' => $type, 'label' => $label,
                'help_text' => mb_substr(trim((string)($q['help'] ?? '')), 0, 500) ?: null,
                'required' => !empty($q['required']) ? 1 : 0,
                'options' => json_encode(array_slice($options, 0, 30), JSON_UNESCAPED_UNICODE),
                'show_min' => isset($q['show_min']) && $q['show_min'] !== '' && $q['show_min'] !== null ? (int)$q['show_min'] : null,
                'show_max' => isset($q['show_max']) && $q['show_max'] !== '' && $q['show_max'] !== null ? (int)$q['show_max'] : null,
                'position' => $pos,
            ];
            $qid = (int)($q['id'] ?? 0);
            if ($qid && isset($existing[$qid])) {
                DB::update('questions', $row, 'id = ? AND survey_id = ?', [$qid, $surveyId]);
                $kept[$qid] = true;
            } else {
                DB::insert('questions', $row + ['survey_id' => $surveyId, 'created_at' => now()]);
            }
        }
        foreach (array_keys(array_diff_key($existing, $kept)) as $qid) {
            $hasAnswers = DB::value('SELECT COUNT(*) FROM {answers} WHERE question_id = ?', [$qid]);
            $hasAnswers ? DB::update('questions', ['archived' => 1], 'id = ?', [$qid]) : DB::delete('questions', 'id = ?', [$qid]);
        }
    }

    public function share(int $id): void
    {
        $s = self::find($id);
        $questions = FeedbackService::questions($id);
        $primary = FeedbackService::primaryMetric($questions);
        View::render('app/survey_share', [
            'title' => 'Share · ' . $s['title'], 's' => $s, 'primary' => $primary,
            'link' => self::publicUrl($s),
            'sources' => array_column(DB::all('SELECT DISTINCT source FROM {responses} WHERE survey_id = ? AND source IS NOT NULL LIMIT 20', [$id]), 'source'),
        ]);
    }

    /** QR code download: qr.svg or qr.png, optional ?src=table-4 tag. */
    public function qr(int $id, string $format): void
    {
        $s = self::find($id);
        $src = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)input('src', '')), 0, 40);
        $link = self::publicUrl($s, array_filter(['src' => $src ?: null, 'ch' => 'qr']));
        $name = 'qr-' . $s['slug'] . ($src ? '-' . $src : '');
        $download = input('download') ? 'attachment' : 'inline';
        if ($format === 'png') {
            header('Content-Type: image/png');
            header("Content-Disposition: $download; filename=\"$name.png\"");
            echo QrCode::png($link, max(4, min(30, input_int('scale', 14))));
        } else {
            header('Content-Type: image/svg+xml');
            header("Content-Disposition: $download; filename=\"$name.svg\"");
            echo QrCode::svg($link, 10);
        }
        exit;
    }

    /** Print-ready counter sign with a big QR. */
    public function sign(int $id): void
    {
        $s = self::find($id);
        $src = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)input('src', '')), 0, 40);
        $link = self::publicUrl($s, array_filter(['src' => $src ?: null, 'ch' => 'qr']));
        View::render('app/survey_sign', [
            'title' => 'Counter sign', 's' => $s, 'link' => $link, 'src' => $src,
            'headline' => mb_substr((string)input('headline', 'How did we do today?'), 0, 80),
            'sub' => mb_substr((string)input('sub', 'Scan to share feedback — it takes 20 seconds.'), 0, 140),
            'qr' => QrCode::svg($link, 10, '#111111'),
        ], 'print');
    }

    public function status(int $id): void
    {
        $s = self::find($id);
        $status = (string)input('status');
        if (in_array($status, ['draft', 'live', 'closed'], true)) {
            if ($status === 'live' && !FeedbackService::questions($id)) {
                flash('error', 'Add at least one question before going live.');
                back('app/surveys');
            }
            DB::update('surveys', ['status' => $status, 'updated_at' => now()], 'id = ?', [$id]);
            Audit::log('survey.' . $status, $s['title']);
            flash('success', '“' . $s['title'] . '” is now ' . ($status === 'live' ? 'live and collecting feedback.' : $status . '.'));
        }
        back('app/surveys');
    }

    public function duplicate(int $id): void
    {
        $s = self::find($id);
        $b = Auth::business();
        if ((int)$b['max_surveys'] > 0 && (int)DB::value('SELECT COUNT(*) FROM {surveys} WHERE business_id = ?', [$b['id']]) >= (int)$b['max_surveys']) {
            flash('error', 'Survey limit reached.');
            back('app/surveys');
        }
        $qs = array_map(fn($q) => ['type' => $q['type'], 'label' => $q['label'], 'help' => $q['help_text'], 'required' => $q['required'],
            'options' => $q['options'], 'show_min' => $q['show_min'], 'show_max' => $q['show_max']], FeedbackService::questions($id));
        $copy = array_intersect_key($s, array_flip(['description', 'mode', 'theme_color', 'thank_you_title', 'thank_you_message', 'redirect_url', 'collect_contact', 'ask_testimonial', 'review_routing', 'review_url', 'kiosk_reset']));
        $new = self::createSurvey((int)$b['id'], mb_substr($s['title'] . ' (copy)', 0, 190), $qs, $copy);
        Audit::log('survey.duplicate', $s['title']);
        flash('success', 'Survey duplicated.');
        redirect('app/surveys/' . $new . '/edit');
    }

    public function delete(int $id): void
    {
        $s = self::find($id);
        $rids = array_column(DB::all('SELECT id FROM {responses} WHERE survey_id = ?', [$id]), 'id');
        foreach (array_chunk($rids, 500) as $chunk) {
            foreach (['answers', 'notes', 'response_tags'] as $t) DB::delete($t, 'response_id IN (' . DB::in($chunk) . ')', $chunk);
        }
        DB::delete('responses', 'survey_id = ?', [$id]);
        DB::delete('questions', 'survey_id = ?', [$id]);
        DB::delete('surveys', 'id = ?', [$id]);
        Audit::log('survey.delete', $s['title']);
        flash('success', '“' . $s['title'] . '” and its responses were deleted.');
        redirect('app/surveys');
    }
}

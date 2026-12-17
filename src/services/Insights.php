<?php
/**
 * Insights — every number on the dashboard and Insights pages.
 *
 * Rows for the period are loaded once and aggregated in PHP. That keeps SQL
 * portable, makes day/hour buckets correct in the business's timezone, and
 * is plenty fast for small-business volumes (tens of thousands of rows).
 *
 * Usage:
 *   $ins = new Insights($businessId, $tz, $from, $to, $surveyId);
 *   $ins->summary(); $ins->trend(); $ins->sources(); $ins->themes(); …
 *
 * EXTEND: add a public method that reads $this->rows() and return arrays
 * shaped for assets/js/charts.js (labels + series), then render it in a view.
 */
namespace App;

class Insights
{
    private ?array $rows = null;
    private ?array $texts = null;

    public function __construct(
        public int $businessId,
        public string $tz,
        public string $from,      // UTC "Y-m-d H:i:s"
        public string $to,        // UTC "Y-m-d H:i:s"
        public ?int $surveyId = null
    ) {}

    /** Build from a range key ("7", "30", "90", "365", "all") ending now. */
    public static function forRange(int $businessId, string $tz, string $range, ?int $surveyId = null): self
    {
        $days = $range === 'all' ? 3650 : max(1, (int)$range);
        return new self($businessId, $tz, days_ago($days), now(), $surveyId ?: null);
    }

    public function days(): int
    {
        return max(1, (int)round((strtotime($this->to) - strtotime($this->from)) / 86400));
    }

    /** Same-length period immediately before this one (for deltas). */
    public function previous(): self
    {
        $len = strtotime($this->to) - strtotime($this->from);
        return new self($this->businessId, $this->tz, gmdate('Y-m-d H:i:s', strtotime($this->from) - $len), $this->from, $this->surveyId);
    }

    /** Raw response rows for the period. */
    public function rows(): array
    {
        if ($this->rows === null) {
            $sql = 'SELECT id, survey_id, created_at, nps, rating, sentiment, sentiment_label, source, channel, meta,
                           consent_contact, status, email, name, quote
                    FROM {responses} WHERE business_id = ? AND created_at >= ? AND created_at <= ?';
            $p = [$this->businessId, $this->from, $this->to];
            if ($this->surveyId) {
                $sql .= ' AND survey_id = ?';
                $p[] = $this->surveyId;
            }
            $this->rows = DB::all($sql . ' ORDER BY created_at LIMIT 50000', $p);
        }
        return $this->rows;
    }

    /** Headline KPIs. */
    public function summary(): array
    {
        return self::summarize($this->rows());
    }

    public static function summarize(array $rows): array
    {
        $n = count($rows);
        $prom = $pass = $det = $rated = $sat = $sentN = $followups = $contacts = $new = 0;
        $ratingSum = $sentSum = 0.0;
        $labels = ['positive' => 0, 'neutral' => 0, 'negative' => 0];
        foreach ($rows as $r) {
            if ($r['nps'] !== null) {
                $v = (int)$r['nps'];
                $v >= 9 ? $prom++ : ($v >= 7 ? $pass++ : $det++);
            }
            if ($r['rating'] !== null) {
                $rated++;
                $ratingSum += (float)$r['rating'];
                if ((float)$r['rating'] >= 4) $sat++;
            }
            if ($r['sentiment'] !== null) {
                $sentN++;
                $sentSum += (float)$r['sentiment'];
            }
            if ($r['sentiment_label'] && isset($labels[$r['sentiment_label']])) $labels[$r['sentiment_label']]++;
            if ($r['consent_contact']) $followups++;
            if ($r['email']) $contacts++;
            if ($r['status'] === 'new') $new++;
        }
        $npsN = $prom + $pass + $det;
        $labelled = array_sum($labels);
        return [
            'responses'  => $n,
            'nps'        => $npsN ? (int)round(($prom - $det) / $npsN * 100) : null,
            'nps_n'      => $npsN,
            'promoters'  => $prom, 'passives' => $pass, 'detractors' => $det,
            'rating'     => $rated ? round($ratingSum / $rated, 2) : null,
            'csat'       => $rated ? (int)round($sat / $rated * 100) : null,
            'sentiment'  => $sentN ? round($sentSum / $sentN, 3) : null,
            'sentiment_index' => $sentN ? (int)round(($sentSum / $sentN + 1) * 50) : null, // 0–100, 50 = neutral
            'labels'     => $labels,
            'positive_pct' => $labelled ? (int)round($labels['positive'] / $labelled * 100) : null,
            'negative_pct' => $labelled ? (int)round($labels['negative'] / $labelled * 100) : null,
            'followups'  => $followups,
            'contact_pct' => $n ? (int)round($contacts / $n * 100) : null,
            'new'        => $new,
        ];
    }

    /** Daily (or weekly for long ranges) series: count, rating, nps, sentiment. */
    public function trend(): array
    {
        $days = $this->days();
        $weekly = $days > 60; // weekly buckets keep long ranges readable
        $tz = new \DateTimeZone($this->tz);
        $buckets = [];
        $cursor = (new \DateTime($this->from, new \DateTimeZone('UTC')))->setTimezone($tz)->setTime(0, 0);
        $end = (new \DateTime($this->to, new \DateTimeZone('UTC')))->setTimezone($tz);
        if ($weekly) $cursor->modify('monday this week');
        while ($cursor <= $end) {
            $buckets[$cursor->format('Y-m-d')] = [];
            $cursor->modify($weekly ? '+1 week' : '+1 day');
        }
        foreach ($this->rows() as $r) {
            $d = (new \DateTime($r['created_at'], new \DateTimeZone('UTC')))->setTimezone($tz);
            if ($weekly) $d->modify('monday this week');
            $k = $d->format('Y-m-d');
            if (isset($buckets[$k])) $buckets[$k][] = $r;
        }
        $out = ['labels' => [], 'count' => [], 'rating' => [], 'nps' => [], 'sentiment' => [], 'positive' => [], 'negative' => []];
        foreach ($buckets as $day => $rows) {
            $s = self::summarize($rows);
            $out['labels'][] = date($weekly ? 'M j' : 'M j', strtotime($day));
            $out['count'][] = $s['responses'];
            $out['rating'][] = $s['rating'];
            $out['nps'][] = $s['nps'];
            $out['sentiment'][] = $s['sentiment_index'];
            $out['positive'][] = $s['labels']['positive'];
            $out['negative'][] = $s['labels']['negative'];
        }
        $out['weekly'] = $weekly;
        return $out;
    }

    /** Feedback by source (?src= tag, else channel). */
    public function sources(int $limit = 8): array
    {
        $groups = [];
        foreach ($this->rows() as $r) {
            $k = $r['source'] ?: strtolower((string)$r['channel']); // untagged → channel name
            $groups[$k][] = $r;
        }
        return $this->rank($groups, $limit);
    }

    /** Breakdowns for every metadata key seen (staff, location, register…). */
    public function metaBreakdowns(int $limit = 8): array
    {
        $byKey = [];
        foreach ($this->rows() as $r) {
            foreach ((json_decode((string)$r['meta'], true) ?: []) as $k => $v) {
                $byKey[$k][$v][] = $r;
            }
        }
        $out = [];
        foreach ($byKey as $k => $groups) {
            $out[$k] = $this->rank($groups, $limit);
        }
        return $out;
    }

    private function rank(array $groups, int $limit): array
    {
        $out = [];
        foreach ($groups as $name => $rows) {
            $s = self::summarize($rows);
            $out[] = ['name' => (string)$name, 'count' => $s['responses'], 'rating' => $s['rating'], 'nps' => $s['nps'],
                'sentiment' => $s['sentiment_index'], 'negative_pct' => $s['negative_pct']];
        }
        usort($out, fn($a, $b) => $b['count'] <=> $a['count']);
        return array_slice($out, 0, $limit);
    }

    /** 7×24 response counts in the business timezone (Mon=0). */
    public function heatmap(): array
    {
        $grid = array_fill(0, 7, array_fill(0, 24, 0));
        $tz = new \DateTimeZone($this->tz);
        foreach ($this->rows() as $r) {
            $d = (new \DateTime($r['created_at'], new \DateTimeZone('UTC')))->setTimezone($tz);
            $grid[(int)$d->format('N') - 1][(int)$d->format('G')]++;
        }
        return $grid;
    }

    /** Free-text per response id for the period (all text answers joined). */
    public function texts(): array
    {
        if ($this->texts === null) {
            $sql = "SELECT a.response_id, a.value_text FROM {answers} a
                    JOIN {questions} q ON q.id = a.question_id
                    JOIN {responses} r ON r.id = a.response_id
                    WHERE r.business_id = ? AND r.created_at >= ? AND r.created_at <= ?
                      AND q.type IN ('long_text', 'short_text') AND a.value_text IS NOT NULL";
            $p = [$this->businessId, $this->from, $this->to];
            if ($this->surveyId) {
                $sql .= ' AND r.survey_id = ?';
                $p[] = $this->surveyId;
            }
            $this->texts = [];
            foreach (DB::all($sql, $p) as $a) {
                $this->texts[(int)$a['response_id']] = trim(($this->texts[(int)$a['response_id']] ?? '') . ' ' . $a['value_text']);
            }
        }
        return $this->texts;
    }

    /**
     * Themes with sentiment and an impact score.
     * impact = negative mentions × (1 + negative share) — "fix this first".
     */
    public function themes(): array
    {
        $byId = [];
        foreach ($this->rows() as $r) $byId[(int)$r['id']] = $r;
        $stats = [];
        foreach ($this->texts() as $id => $text) {
            if (!isset($byId[$id])) continue;
            $label = $byId[$id]['sentiment_label'] ?: 'neutral';
            foreach (Sentiment::themes($text) as $theme) {
                $stats[$theme] ??= ['name' => $theme, 'mentions' => 0, 'positive' => 0, 'neutral' => 0, 'negative' => 0, 'sample' => null, 'sample_neg' => null];
                $stats[$theme]['mentions']++;
                $stats[$theme][$label]++;
                if ($label === 'negative' && !$stats[$theme]['sample_neg']) $stats[$theme]['sample_neg'] = str_limit($text, 140);
                if ($label === 'positive' && !$stats[$theme]['sample']) $stats[$theme]['sample'] = str_limit($text, 140);
            }
        }
        foreach ($stats as &$t) {
            $t['negative_pct'] = (int)round($t['negative'] / max(1, $t['mentions']) * 100);
            $t['positive_pct'] = (int)round($t['positive'] / max(1, $t['mentions']) * 100);
            $t['impact'] = round($t['negative'] * (1 + $t['negative'] / max(1, $t['mentions'])), 1);
            $t['net'] = $t['positive_pct'] - $t['negative_pct'];
        }
        unset($t);
        $list = array_values($stats);
        $fix = array_values(array_filter($list, fn($t) => $t['negative'] > 0));
        usort($fix, fn($a, $b) => $b['impact'] <=> $a['impact']);
        $love = array_values(array_filter($list, fn($t) => $t['positive'] > 0));
        usort($love, fn($a, $b) => $b['positive'] <=> $a['positive']);
        usort($list, fn($a, $b) => $b['mentions'] <=> $a['mentions']);
        return ['all' => $list, 'fix' => array_slice($fix, 0, 5), 'love' => array_slice($love, 0, 5)];
    }

    /** Top words/phrases, split by sentiment. */
    public function keywords(int $limit = 12): array
    {
        $byId = [];
        foreach ($this->rows() as $r) $byId[(int)$r['id']] = $r['sentiment_label'];
        $pos = $neg = [];
        foreach ($this->texts() as $id => $t) {
            if (($byId[$id] ?? '') === 'positive') $pos[] = $t;
            if (($byId[$id] ?? '') === 'negative') $neg[] = $t;
        }
        return ['positive' => Sentiment::keywords($pos, $limit), 'negative' => Sentiment::keywords($neg, $limit)];
    }

    /** Per-question distributions for one survey. */
    public function questionBreakdown(): array
    {
        if (!$this->surveyId) return [];
        $questions = DB::all('SELECT * FROM {questions} WHERE survey_id = ? ORDER BY archived, position, id', [$this->surveyId]);
        $ids = array_map(fn($r) => (int)$r['id'], $this->rows());
        $answers = FeedbackService::answersFor($ids);
        $out = [];
        foreach ($questions as $q) {
            if ($q['type'] === 'statement') continue;
            $qid = (int)$q['id'];
            $vals = [];
            foreach ($answers as $a) if (array_key_exists($qid, $a)) $vals[] = $a[$qid];
            $item = ['label' => $q['label'], 'type' => $q['type'], 'answered' => count($vals), 'archived' => (int)$q['archived']];
            $opts = json_decode((string)$q['options'], true) ?: [];
            if (QuestionTypes::isMetric($q['type'])) {
                $t = QuestionTypes::TYPES[$q['type']];
                $dist = array_fill_keys(range($t['min'], $t['max']), 0);
                foreach ($vals as $v) if (isset($dist[(int)$v])) $dist[(int)$v]++;
                $item['dist'] = $dist;
                $item['avg'] = $vals ? round(array_sum($vals) / count($vals), 2) : null;
            } elseif (in_array($q['type'], ['single', 'multi', 'yes_no'], true)) {
                $choices = $q['type'] === 'yes_no' ? ['Yes', 'No'] : $opts;
                $dist = array_fill_keys($choices, 0);
                foreach ($vals as $v) foreach ((array)$v as $c) if (isset($dist[$c])) $dist[$c]++;
                $item['dist'] = $dist;
            } else {
                $item['samples'] = array_slice(array_reverse(array_filter($vals, 'is_string')), 0, 5);
                $item['keywords'] = Sentiment::keywords(array_filter($vals, 'is_string'), 10);
            }
            $out[] = $item;
        }
        return $out;
    }

    /** Plain-language highlights for the "Smart summary" card. */
    public function highlights(): array
    {
        $s = $this->summary();
        $p = $this->previous()->summary();
        $out = [];
        if ($s['responses'] === 0) {
            return [['tone' => 'neutral', 'text' => 'No feedback in this period yet. Share your survey link or print a QR sign to start listening.']];
        }
        $delta = $s['responses'] - $p['responses'];
        if ($p['responses'] > 0) {
            $pct = (int)round($delta / $p['responses'] * 100);
            $out[] = ['tone' => $pct >= 0 ? 'positive' : 'negative', 'text' => sprintf('%s responses, %s%d%% vs the previous %d days.', number_format($s['responses']), $pct >= 0 ? '+' : '', $pct, $this->days())];
        }
        if ($s['nps'] !== null && $p['nps'] !== null && $s['nps'] !== $p['nps']) {
            $d = $s['nps'] - $p['nps'];
            $out[] = ['tone' => $d > 0 ? 'positive' : 'negative', 'text' => sprintf('NPS %s %d points to %d.', $d > 0 ? 'rose' : 'fell', abs($d), $s['nps'])];
        }
        if ($s['positive_pct'] !== null) {
            $out[] = ['tone' => $s['positive_pct'] >= 60 ? 'positive' : ($s['negative_pct'] >= 30 ? 'negative' : 'neutral'),
                'text' => sprintf('Sentiment is %d%% positive and %d%% negative.', $s['positive_pct'], $s['negative_pct'])];
        }
        $themes = $this->themes();
        if ($themes['fix']) {
            $t = $themes['fix'][0];
            $out[] = ['tone' => 'negative', 'text' => sprintf('Biggest issue: %s — %d negative mention%s (%d%% of its mentions).', $t['name'], $t['negative'], $t['negative'] === 1 ? '' : 's', $t['negative_pct'])];
        }
        if ($themes['love']) {
            $t = $themes['love'][0];
            $out[] = ['tone' => 'positive', 'text' => sprintf('Customers love your %s — %d positive mention%s.', strtolower($t['name']), $t['positive'], $t['positive'] === 1 ? '' : 's')];
        }
        $heat = $this->heatmap();
        $max = 0;
        $at = null;
        foreach ($heat as $d => $hours) foreach ($hours as $h => $c) if ($c > $max) { $max = $c; $at = [$d, $h]; }
        if ($at && $max > 1) {
            $days = ['Mondays', 'Tuesdays', 'Wednesdays', 'Thursdays', 'Fridays', 'Saturdays', 'Sundays'];
            $out[] = ['tone' => 'neutral', 'text' => sprintf('Most feedback arrives on %s around %s.', $days[$at[0]], date('ga', mktime($at[1], 0)))];
        }
        if ($s['followups'] > 0) {
            $out[] = ['tone' => 'neutral', 'text' => sprintf('%d customer%s asked for a follow-up.', $s['followups'], $s['followups'] === 1 ? '' : 's')];
        }
        return $out;
    }

    /** Negative, unresolved feedback with a 24-hour response clock. */
    public static function needsResponse(int $businessId, int $limit = 6): array
    {
        return DB::all("SELECT r.*, s.title AS survey_title FROM {responses} r JOIN {surveys} s ON s.id = r.survey_id
            WHERE r.business_id = ? AND r.status IN ('new', 'progress') AND (r.sentiment_label = 'negative' OR r.consent_contact = 1)
            ORDER BY r.created_at ASC LIMIT " . (int)$limit, [$businessId]);
    }
}

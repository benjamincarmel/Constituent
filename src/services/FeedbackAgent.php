<?php
/**
 * FeedbackAgent — "Ask your feedback" in plain English, fully offline.
 *
 * Understands questions like:
 *   "What are people saying about wait times this week?"
 *   "Why are customers unhappy?"            "How is Alex doing?"
 *   "What do customers love?"               "How did we do last month?"
 *
 * It parses a time range, a sentiment intent, theme/keyword topics and any
 * metadata value (staff, location…), filters responses, and answers with
 * stats, themes and real quotes as evidence.
 *
 * EXTEND: to use an LLM, call it inside answer() with $evidence (the quotes
 * and stats built here) as grounded context — the UI needs no changes.
 */
namespace App;

class FeedbackAgent
{
    private const INTENT_NEG = ['complain', 'complaint', 'complaints', 'unhappy', 'negative', 'bad', 'issue', 'issues', 'problem', 'problems', 'wrong', 'hate', 'angry', 'upset', 'worst', 'fix', 'improve', 'detractor', 'detractors'];
    private const INTENT_POS = ['love', 'like', 'liked', 'positive', 'happy', 'praise', 'best', 'great', 'good', 'promoter', 'promoters', 'compliment', 'compliments', 'enjoy'];
    private const FILLER = ['what', 'are', 'is', 'the', 'people', 'customers', 'customer', 'saying', 'say', 'said', 'about', 'think', 'feel', 'feedback', 'how', 'doing', 'did', 'we', 'do', 'our', 'us', 'week', 'month', 'today', 'yesterday', 'last', 'this', 'days', 'year', 'show', 'me', 'tell', 'any', 'there', 'mention', 'mentions', 'mentioned', 'regarding', 'with', 'for', 'in', 'of', 'on', 'a', 'an', 'and', 'or', 'it', 'they', 'them', 'have', 'has', 'been', 'most', 'top', 'main', 'reason', 'reasons', 'thing', 'things', 'all', 'time', 'times', 'past', 'recent', 'recently', 'lately', 'overall', 'score', 'scores', 'rating', 'ratings', 'nps', 'csat', 'going', 'trend', 'trends', 'summary', 'summarize', 'give', 'can', 'you', 'so', 'far'];

    public static function examples(): array
    {
        return [
            'Why are customers unhappy this month?',
            'What do customers love?',
            'What are people saying about wait times?',
            'How did we do last week?',
            'Any complaints about price?',
        ];
    }

    public static function answer(int $businessId, string $tz, string $question): array
    {
        $q = mb_strtolower(trim($question));
        [$from, $to, $periodLabel] = self::period($q, $tz);
        $words = Sentiment::tokenize($q);

        $intent = null;
        if (array_intersect($words, self::INTENT_NEG)) $intent = 'negative';
        if (array_intersect($words, self::INTENT_POS) && !$intent) $intent = 'positive';

        // Topic words: what's left after removing intent + filler words.
        $topic = array_values(array_diff($words, self::INTENT_NEG, self::INTENT_POS, self::FILLER));
        $topic = array_values(array_filter($topic, fn($w) => strlen($w) > 2 && !ctype_digit($w)));

        // Map topic words to themes ("wait" → Speed & wait).
        $themes = [];
        foreach (Sentiment::THEMES as $name => $stems) {
            foreach ($topic as $w) {
                if (str_contains(mb_strtolower($name), $w)) { $themes[$name] = true; continue 2; }
                foreach ($stems as $stem) if (str_starts_with($w, $stem) || str_starts_with($stem, $w)) { $themes[$name] = true; continue 3; }
            }
        }
        $themes = array_keys($themes);

        $ins = new Insights($businessId, $tz, $from, $to);
        $rows = $ins->rows();
        $texts = $ins->texts();

        // Metadata match ("alex", "downtown").
        $metaHit = null;
        foreach ($rows as $r) {
            foreach ((json_decode((string)$r['meta'], true) ?: []) as $k => $v) {
                if (in_array(mb_strtolower($v), $topic, true)) { $metaHit = [$k, $v]; break 2; }
            }
        }

        $matched = [];
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $text = mb_strtolower($texts[$id] ?? (string)$r['quote']);
            if ($metaHit) {
                $meta = json_decode((string)$r['meta'], true) ?: [];
                if (mb_strtolower($meta[$metaHit[0]] ?? '') !== mb_strtolower($metaHit[1])) continue;
            } elseif ($topic) {
                $hit = false;
                foreach ($topic as $w) if (str_contains($text, $w)) $hit = true;
                if (!$hit && $themes) $hit = (bool)array_intersect($themes, Sentiment::themes($text));
                if (!$hit) continue;
            }
            if ($intent && $r['sentiment_label'] !== $intent) continue;
            $r['text'] = $texts[$id] ?? $r['quote'];
            $matched[] = $r;
        }

        $stats = Insights::summarize($matched);
        $subject = $metaHit ? ucfirst($metaHit[0]) . ' “' . $metaHit[1] . '”' : ($topic ? '“' . implode(' ', array_slice($topic, 0, 4)) . '”' : 'all feedback');

        // Themes within the matched set.
        $themeCounts = [];
        foreach ($matched as $r) foreach (Sentiment::themes((string)$r['text']) as $t) $themeCounts[$t] = ($themeCounts[$t] ?? 0) + 1;
        arsort($themeCounts);

        // Evidence quotes: strongest sentiment first in the asked direction.
        $quotes = array_values(array_filter($matched, fn($r) => trim((string)$r['text']) !== ''));
        usort($quotes, fn($a, $b) => $intent === 'positive' ? ($b['sentiment'] <=> $a['sentiment']) : ($a['sentiment'] <=> $b['sentiment']));
        $quotes = array_slice($quotes, 0, 6);

        // Compose the answer.
        $lines = [];
        if (!$matched) {
            $lines[] = "I couldn’t find feedback matching $subject $periodLabel.";
            if ($rows) $lines[] = 'Try a broader question, or a longer period like “last 90 days”.';
        } else {
            $lines[] = sprintf('%s %s %s %s.', number_format($stats['responses']), $stats['responses'] === 1 ? 'response matches' : 'responses match', $subject, $periodLabel);
            $parts = [];
            if ($stats['positive_pct'] !== null) $parts[] = "{$stats['positive_pct']}% positive, {$stats['negative_pct']}% negative";
            if ($stats['rating'] !== null) $parts[] = 'avg ' . number_format($stats['rating'], 1) . '/5';
            if ($stats['nps'] !== null) $parts[] = 'NPS ' . $stats['nps'];
            if ($parts) $lines[] = 'Sentiment: ' . implode(' · ', $parts) . '.';
            if ($themeCounts) {
                $top = array_slice(array_keys($themeCounts), 0, 3);
                $lines[] = ($intent === 'negative' ? 'Most complaints are about ' : ($intent === 'positive' ? 'Praise centres on ' : 'Most mentioned: ')) . strtolower(implode(', ', $top)) . '.';
            }
            $kw = Sentiment::keywords(array_map(fn($r) => (string)$r['text'], $matched), 5);
            if ($kw) $lines[] = 'Words that come up: ' . implode(', ', array_map(fn($k) => "“$k”", array_keys($kw))) . '.';
            if ($stats['followups']) $lines[] = "{$stats['followups']} of them asked you to follow up.";
        }

        return [
            'question' => $question,
            'answer' => $lines,
            'stats' => $stats,
            'themes' => array_slice($themeCounts, 0, 5, true),
            'quotes' => $quotes,
            'period' => $periodLabel,
            'search' => $metaHit ? $metaHit[1] : implode(' ', array_slice($topic, 0, 3)),
            'sentiment' => $intent,
        ];
    }

    /** Parse a period from the question. Returns [fromUtc, toUtc, label]. */
    private static function period(string $q, string $tz): array
    {
        $zone = new \DateTimeZone($tz);
        $now = new \DateTime('now', $zone);
        $utc = fn(\DateTime $d) => (clone $d)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $start = fn(string $mod) => (new \DateTime('now', $zone))->modify($mod)->setTime(0, 0);

        if (preg_match('/last (\d{1,3}) days?/', $q, $m)) return [days_ago((int)$m[1]), now(), "in the last {$m[1]} days"];
        if (str_contains($q, 'today')) return [$utc($start('today')), now(), 'today'];
        if (str_contains($q, 'yesterday')) return [$utc($start('yesterday')), $utc($start('today')), 'yesterday'];
        if (str_contains($q, 'this week')) return [$utc($start('monday this week')), now(), 'this week'];
        if (str_contains($q, 'last week')) return [$utc($start('monday last week')), $utc($start('monday this week')), 'last week'];
        if (str_contains($q, 'this month')) return [$utc($start('first day of this month')), now(), 'this month'];
        if (str_contains($q, 'last month')) return [$utc($start('first day of last month')), $utc($start('first day of this month')), 'last month'];
        if (str_contains($q, 'this year')) return [$utc($start('first day of january this year')), now(), 'this year'];
        if (preg_match('/all time|ever|always/', $q)) return [days_ago(3650), now(), 'all time'];
        return [days_ago(90), now(), 'in the last 90 days'];
    }
}

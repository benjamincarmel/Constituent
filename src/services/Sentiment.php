<?php
/**
 * Sentiment — fast, offline, explainable sentiment + theme detection.
 *
 * No external AI calls: a weighted lexicon with negation ("not good"),
 * intensifiers ("very slow") and emoji, normalised to -1…1. Every response
 * is scored on submit (App\FeedbackService) and the score/label is stored
 * on the response for instant filtering and trends.
 *
 * Themes are business-friendly topics (Staff, Speed, Price…) detected by
 * keyword stems. Insights ranks them by IMPACT = mentions × negativity so
 * owners see what to fix first.
 *
 * EXTEND: add words to LEXICON (score -3…3) or a theme to THEMES. To plug
 * in an LLM later, wrap analyze() — callers only need ['score','label'].
 */
namespace App;

class Sentiment
{
    /** Word → polarity. Stems are matched by prefix when they end in '*'. */
    private const LEXICON = [
        // strong positive
        'amazing' => 3, 'awesome' => 3, 'excellent' => 3, 'outstanding' => 3, 'fantastic' => 3, 'perfect' => 3,
        'incredible' => 3, 'wonderful' => 3, 'love' => 3, 'loved' => 3, 'best' => 3, 'superb' => 3, 'exceptional' => 3,
        'delicious' => 3, 'phenomenal' => 3, 'brilliant' => 3, 'flawless' => 3, 'impeccable' => 3,
        // positive
        'great' => 2, 'good' => 2, 'nice' => 2, 'friendly' => 2, 'helpful' => 2, 'happy' => 2, 'pleasant' => 2,
        'fast' => 2, 'quick' => 2, 'clean' => 2, 'fresh' => 2, 'tasty' => 2, 'kind' => 2, 'professional' => 2,
        'recommend' => 2, 'enjoyed' => 2, 'enjoy' => 2, 'beautiful' => 2, 'welcoming' => 2, 'attentive' => 2,
        'thank' => 2, 'thanks' => 2, 'easy' => 2, 'efficient' => 2, 'knowledgeable' => 2, 'polite' => 2,
        'reliable' => 2, 'satisfied' => 2, 'comfortable' => 2, 'cozy' => 2, 'courteous' => 2, 'smooth' => 2,
        'fair' => 1, 'fine' => 1, 'ok' => 1, 'okay' => 1, 'decent' => 1, 'reasonable' => 1, 'affordable' => 2,
        'worth' => 2, 'prompt' => 2, 'responsive' => 2, 'organized' => 1, 'convenient' => 2, 'glad' => 2,
        // negative
        'bad' => -2, 'poor' => -2, 'slow' => -2, 'rude' => -3, 'dirty' => -3, 'cold' => -1, 'late' => -2,
        'wait' => -1, 'waited' => -2, 'waiting' => -1, 'expensive' => -2, 'overpriced' => -3, 'wrong' => -2,
        'broken' => -2, 'disappointed' => -3, 'disappointing' => -3, 'unhappy' => -2, 'unfriendly' => -2,
        'confusing' => -2, 'confused' => -2, 'difficult' => -2, 'hard' => -1, 'problem' => -2, 'issue' => -1,
        'issues' => -1, 'mistake' => -2, 'missing' => -2, 'forgot' => -2, 'ignored' => -3, 'noisy' => -1,
        'loud' => -1, 'crowded' => -1, 'stale' => -2, 'bland' => -2, 'burnt' => -2, 'undercooked' => -2,
        'unprofessional' => -3, 'never' => -1, 'worse' => -2, 'messy' => -2, 'smelly' => -2, 'smell' => -1,
        'annoying' => -2, 'frustrating' => -3, 'frustrated' => -3, 'angry' => -3, 'upset' => -2, 'complain' => -2,
        'complaint' => -2, 'refund' => -1, 'cancel' => -1, 'canceled' => -2, 'cancelled' => -2, 'delay' => -2,
        'delayed' => -2, 'lost' => -2, 'unclear' => -2, 'unacceptable' => -3, 'useless' => -3, 'meh' => -1,
        // strong negative
        'terrible' => -3, 'awful' => -3, 'horrible' => -3, 'worst' => -3, 'hate' => -3, 'hated' => -3,
        'disgusting' => -3, 'gross' => -3, 'nasty' => -3, 'scam' => -3, 'never again' => -3,
    ];

    private const EMOJI = ['😍' => 3, '😊' => 2, '🙂' => 1, '👍' => 2, '❤️' => 3, '❤' => 3, '🔥' => 2, '😀' => 2,
        '😐' => 0, '🙁' => -2, '😞' => -2, '😠' => -3, '😡' => -3, '👎' => -2, '🤮' => -3];

    private const NEGATORS = ['not', 'no', "n't", 'never', 'hardly', 'barely', 'without', 'isnt', 'wasnt', 'dont', 'didnt', 'cant', 'wont', 'couldnt'];
    private const BOOSTERS = ['very' => 1.4, 'really' => 1.3, 'so' => 1.3, 'extremely' => 1.6, 'super' => 1.4, 'incredibly' => 1.5, 'too' => 1.3, 'quite' => 1.1, 'absolutely' => 1.5, 'totally' => 1.3];

    /** Business topics → keyword stems. */
    public const THEMES = [
        'Staff & service' => ['staff', 'server', 'waiter', 'waitress', 'employee', 'cashier', 'barista', 'team', 'service', 'rude', 'friendly', 'helpful', 'attentive', 'manager', 'technician', 'stylist'],
        'Speed & wait'    => ['wait', 'slow', 'fast', 'quick', 'line', 'queue', 'long', 'minutes', 'hour', 'late', 'delay', 'took', 'speed', 'prompt', 'time'],
        'Price & value'   => ['price', 'expensive', 'cheap', 'cost', 'value', 'worth', 'overpriced', 'afford', 'pay', 'charge', 'deal', 'money'],
        'Quality'         => ['quality', 'broken', 'fresh', 'stale', 'product', 'work', 'job', 'result', 'defect', 'durable', 'taste', 'tasty', 'delicious', 'bland', 'cold'],
        'Cleanliness'     => ['clean', 'dirty', 'mess', 'messy', 'bathroom', 'restroom', 'smell', 'hygiene', 'sticky', 'trash'],
        'Atmosphere'      => ['atmosphere', 'music', 'loud', 'noisy', 'vibe', 'decor', 'cozy', 'comfortable', 'crowded', 'ambiance', 'ambience', 'seating', 'parking'],
        'Ordering & booking' => ['order', 'online', 'website', 'app', 'booking', 'book', 'appointment', 'schedule', 'reservation', 'checkout', 'payment', 'phone', 'call'],
        'Communication'   => ['communicat', 'explain', 'update', 'respond', 'response', 'email', 'text', 'informed', 'answer', 'unclear', 'confus'],
        'Accuracy'        => ['wrong', 'mistake', 'missing', 'forgot', 'incorrect', 'error', 'accurate'],
    ];

    private const STOPWORDS = ['the','a','an','and','or','but','is','are','was','were','be','been','to','of','in','on','for','with','at','by','it','its','this','that','i','me','my','we','our','you','your','they','them','their','he','she','his','her','so','very','really','just','had','have','has','do','did','does','not','no','as','from','up','out','if','about','would','could','should','will','can','all','there','here','what','when','which','who','also','too','than','then','more','most','some','any','again','get','got','one','us','im','ive','dont','didnt','go','went','came','come','time','place','like','much','even','because','been','being','only','into','over','back','still','well','way','things','thing','lot','bit','made','make','always','seemed','seem','almost','simple','today','pretty','nothing','special','though','felt','every','ever','little','another','next','first'];

    /**
     * Score a piece of text.
     * @return array{score: float, label: string, hits: array}
     */
    public static function analyze(string $text): array
    {
        $text = mb_strtolower($text);
        $score = 0.0;
        $hits = [];

        foreach (self::EMOJI as $emoji => $v) {
            if ($c = substr_count($text, $emoji)) {
                $score += $v * $c;
                $hits[] = $emoji;
            }
        }
        if (str_contains($text, 'never again')) {
            $score -= 3;
            $hits[] = 'never again';
        }

        $words = self::tokenize($text);
        foreach ($words as $i => $w) {
            if (!isset(self::LEXICON[$w])) continue;
            $v = (float)self::LEXICON[$w];
            // Look back up to 3 words for negation / intensity.
            for ($j = max(0, $i - 3); $j < $i; $j++) {
                if (in_array($words[$j], self::NEGATORS, true)) $v *= -0.75;
            }
            if ($i > 0 && isset(self::BOOSTERS[$words[$i - 1]])) $v *= self::BOOSTERS[$words[$i - 1]];
            $score += $v;
            $hits[] = $w;
        }
        // "but" shifts weight to the second clause — a cheap but effective heuristic.
        if (preg_match('/\bbut\b(.+)$/u', $text, $m)) {
            $tail = self::analyzeRaw($m[1]);
            $score += $tail * 0.5;
        }

        $norm = $score / sqrt($score * $score + 12); // squash to -1…1
        return ['score' => round($norm, 3), 'label' => self::label($norm), 'hits' => array_values(array_unique($hits))];
    }

    private static function analyzeRaw(string $text): float
    {
        $s = 0;
        foreach (self::tokenize($text) as $w) $s += self::LEXICON[$w] ?? 0;
        return $s;
    }

    public static function label(float $score): string
    {
        return $score >= 0.2 ? 'positive' : ($score <= -0.2 ? 'negative' : 'neutral');
    }

    /** Fallback when a response has no words: infer from the score answers. */
    public static function fromScore(?int $nps, ?float $rating): ?array
    {
        if ($rating !== null) {
            $s = round(($rating - 3) / 2, 3);
            return ['score' => $s, 'label' => self::label($s)];
        }
        if ($nps !== null) {
            $s = round(($nps - 7) / 3.5, 3);
            return ['score' => max(-1, min(1, $s)), 'label' => self::label($s)];
        }
        return null;
    }

    /** Blend text sentiment with the customer's own score (score weighs 40%). */
    public static function blend(?array $text, ?array $score): ?array
    {
        if (!$text) return $score;
        if (!$score) return $text;
        $s = round($text['score'] * 0.6 + $score['score'] * 0.4, 3);
        return ['score' => $s, 'label' => self::label($s)];
    }

    public static function tokenize(string $text): array
    {
        $text = str_replace(["n't", "’"], [' not', "'"], mb_strtolower($text));
        preg_match_all("/[a-z][a-z']+/u", $text, $m);
        return array_map(fn($w) => str_replace("'", '', $w), $m[0]);
    }

    /** Which themes a text mentions. */
    public static function themes(string $text): array
    {
        $words = self::tokenize($text);
        $found = [];
        foreach (self::THEMES as $theme => $stems) {
            foreach ($words as $w) {
                foreach ($stems as $stem) {
                    if (str_starts_with($w, $stem)) {
                        $found[$theme] = true;
                        continue 3;
                    }
                }
            }
        }
        return array_keys($found);
    }

    /** Top keywords (and two-word phrases) across many texts. */
    public static function keywords(array $texts, int $limit = 20): array
    {
        $counts = [];
        foreach ($texts as $t) {
            $words = array_values(array_filter(self::tokenize($t), fn($w) => strlen($w) > 2 && !in_array($w, self::STOPWORDS, true)));
            $seen = [];
            foreach ($words as $i => $w) {
                $seen[$w] = true;
                if (isset($words[$i + 1])) $seen[$w . ' ' . $words[$i + 1]] = true;
            }
            foreach (array_keys($seen) as $k) $counts[$k] = ($counts[$k] ?? 0) + 1;
        }
        // Keep phrases only when they repeat; drop words fully covered by a phrase.
        $counts = array_filter($counts, fn($c, $k) => !str_contains($k, ' ') || $c >= 2, ARRAY_FILTER_USE_BOTH);
        arsort($counts);
        return array_slice($counts, 0, $limit, true);
    }
}

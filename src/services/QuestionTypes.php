<?php
/**
 * QuestionTypes — the registry of question kinds the builder offers.
 *
 * Each type declares:
 *   label    shown in the builder
 *   icon     App\Icons name
 *   metric   true when the answer is a score (feeds NPS/CSAT/rating insights
 *            and drives conditional "why" follow-ups)
 *   min/max  numeric range for metric types
 *   choices  true when the type uses the options list
 *
 * TO ADD A TYPE: add an entry here, a render branch in
 * src/views/public/_question.php, a builder default in assets/js/builder.js
 * (TYPES map) and, if it is a metric, a normaliser in toRating() below.
 */
namespace App;

class QuestionTypes
{
    public const TYPES = [
        'csat'       => ['label' => 'Satisfaction (emoji 1–5)', 'icon' => 'smile',   'metric' => true,  'min' => 1, 'max' => 5],
        'rating'     => ['label' => 'Star rating (1–5)',        'icon' => 'star',    'metric' => true,  'min' => 1, 'max' => 5],
        'nps'        => ['label' => 'Recommend score (NPS 0–10)', 'icon' => 'chart', 'metric' => true,  'min' => 0, 'max' => 10],
        'ces'        => ['label' => 'Ease of use (CES 1–5)',    'icon' => 'bolt',    'metric' => true,  'min' => 1, 'max' => 5],
        'thumbs'     => ['label' => 'Thumbs up / down',         'icon' => 'check',   'metric' => true,  'min' => 1, 'max' => 2],
        'long_text'  => ['label' => 'Open answer (“why?”)',     'icon' => 'message', 'metric' => false],
        'short_text' => ['label' => 'Short answer',             'icon' => 'edit',    'metric' => false],
        'single'     => ['label' => 'Single choice',            'icon' => 'survey',  'metric' => false, 'choices' => true],
        'multi'      => ['label' => 'Multiple choice',          'icon' => 'check',   'metric' => false, 'choices' => true],
        'yes_no'     => ['label' => 'Yes / No',                 'icon' => 'flag',    'metric' => false],
        'statement'  => ['label' => 'Statement (no answer)',    'icon' => 'quote',   'metric' => false],
    ];

    /** Emoji faces for the csat scale, index 1–5. */
    public const FACES = [1 => '😠', 2 => '🙁', 3 => '😐', 4 => '🙂', 5 => '😍'];
    public const CES_LABELS = [1 => 'Very difficult', 2 => 'Difficult', 3 => 'Neutral', 4 => 'Easy', 5 => 'Very easy'];

    public static function exists(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    public static function isMetric(string $type): bool
    {
        return !empty(self::TYPES[$type]['metric']);
    }

    public static function hasChoices(string $type): bool
    {
        return !empty(self::TYPES[$type]['choices']);
    }

    public static function label(string $type): string
    {
        return self::TYPES[$type]['label'] ?? $type;
    }

    /**
     * Convert a metric answer to a common 1–5 "rating" so different scales
     * can be averaged together (NPS is reported separately as well).
     */
    public static function toRating(string $type, float $value): ?float
    {
        return match ($type) {
            'csat', 'rating', 'ces' => max(1, min(5, $value)),
            'thumbs' => $value >= 2 ? 5.0 : 1.0,
            'nps' => round(1 + ($value / 10) * 4, 2),
            default => null,
        };
    }

    /** Score bands used by "show this follow-up when the score is…" presets. */
    public static function bands(string $type): array
    {
        return match ($type) {
            'nps' => ['happy' => [9, 10], 'unhappy' => [0, 6], 'neutral' => [7, 8]],
            'thumbs' => ['happy' => [2, 2], 'unhappy' => [1, 1]],
            default => ['happy' => [4, 5], 'unhappy' => [1, 3]],
        };
    }
}

<?php
/**
 * Templates — starter micro-surveys.
 *
 * Built on the 2-question formula: one score + one open "why" that changes
 * with the score (show_min/show_max), plus an optional follow-up permission
 * that the form adds automatically. Keep templates at 3 questions or fewer;
 * short forms get far more (and more honest) responses.
 *
 * Add a template by appending to all(). Question keys: type, label, help,
 * required, options[], show_min, show_max.
 */
namespace App;

class Templates
{
    public static function all(): array
    {
        $loveWhy = fn(int $min, int $max) => ['type' => 'long_text', 'label' => 'What did you love most about your experience?', 'show_min' => $min, 'show_max' => $max];
        $fixWhy  = fn(int $min, int $max) => ['type' => 'long_text', 'label' => 'What could we have done better today?', 'show_min' => $min, 'show_max' => $max];

        return [
            'csat' => [
                'name' => 'Visit satisfaction (CSAT)',
                'blurb' => 'Right after a visit, purchase or appointment. One tap + one “why”.',
                'best' => 'Counter QR, receipts',
                'icon' => 'smile',
                'questions' => [
                    ['type' => 'csat', 'label' => 'How satisfied were you with your visit today?', 'required' => true],
                    $loveWhy(4, 5),
                    $fixWhy(1, 3),
                ],
            ],
            'nps' => [
                'name' => 'Loyalty (NPS)',
                'blurb' => 'Track how likely customers are to recommend you, over time.',
                'best' => 'Email, quarterly check-ins',
                'icon' => 'chart',
                'questions' => [
                    ['type' => 'nps', 'label' => 'How likely are you to recommend us to a friend?', 'required' => true],
                    ['type' => 'long_text', 'label' => 'What’s the main reason for your score?', 'show_min' => 9, 'show_max' => 10],
                    ['type' => 'long_text', 'label' => 'What’s one thing we could do to earn a 10?', 'show_min' => 0, 'show_max' => 8],
                ],
            ],
            'ces' => [
                'name' => 'Ease of service (CES)',
                'blurb' => 'Spot friction in ordering, booking or getting help.',
                'best' => 'Post-support email, checkout',
                'icon' => 'bolt',
                'questions' => [
                    ['type' => 'ces', 'label' => 'How easy was it to get what you needed today?', 'required' => true],
                    ['type' => 'long_text', 'label' => 'What made it easy?', 'show_min' => 4, 'show_max' => 5],
                    ['type' => 'long_text', 'label' => 'Where did you get stuck?', 'show_min' => 1, 'show_max' => 3],
                ],
            ],
            'stars' => [
                'name' => 'Star review',
                'blurb' => 'Classic 5-star rating that routes happy customers to public reviews.',
                'best' => 'Local services, salons, trades',
                'icon' => 'star',
                'questions' => [
                    ['type' => 'rating', 'label' => 'How would you rate your experience with us?', 'required' => true],
                    $loveWhy(4, 5),
                    $fixWhy(1, 3),
                ],
            ],
            'thumbs' => [
                'name' => 'Quick pulse',
                'blurb' => 'The fastest possible check-in: thumbs up or down.',
                'best' => 'Kiosk, tables, events',
                'icon' => 'check',
                'questions' => [
                    ['type' => 'thumbs', 'label' => 'Did we get it right today?', 'required' => true],
                    ['type' => 'long_text', 'label' => 'Tell us what went wrong — we’ll fix it.', 'show_min' => 1, 'show_max' => 1],
                ],
            ],
            'blank' => [
                'name' => 'Start from scratch',
                'blurb' => 'An empty form. We’ll nudge you to keep it short.',
                'best' => 'Anything',
                'icon' => 'plus',
                'questions' => [],
            ],
        ];
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}

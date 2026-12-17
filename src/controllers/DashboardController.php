<?php
/**
 * DashboardController — the business owner's "voice of customer" overview:
 * KPIs with deltas, sentiment trend, feedback by source, needs-response
 * queue (24h close-the-loop clock), smart summary and latest feedback.
 */
namespace App;

class DashboardController
{
    public const RANGES = ['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months', 'all' => 'All time'];

    /**
     * Shared filter parsing for dashboard/insights/export pages.
     * @return array{0: string, 1: ?int, 2: array} [range, surveyId, surveys]
     */
    public static function filters(string $defaultRange = '30'): array
    {
        $range = (string)input('range', $defaultRange);
        if (!isset(self::RANGES[$range])) $range = $defaultRange;
        $surveys = DB::all('SELECT id, title, status FROM {surveys} WHERE business_id = ? ORDER BY created_at DESC', [Auth::businessId()]);
        $sid = input_int('survey');
        if (!in_array($sid, array_map(fn($s) => (int)$s['id'], $surveys), true)) $sid = null;
        return [$range, $sid, $surveys];
    }

    public function index(): void
    {
        $b = Auth::business();
        [$range, $sid, $surveys] = self::filters();
        $ins = Insights::forRange((int)$b['id'], $b['timezone'], $range, $sid);
        $summary = $ins->summary();
        $prev = $ins->previous()->summary();

        $latest = DB::all('SELECT r.*, s.title AS survey_title FROM {responses} r JOIN {surveys} s ON s.id = r.survey_id
            WHERE r.business_id = ? ORDER BY r.created_at DESC LIMIT 6', [$b['id']]);
        $shareSurvey = DB::one("SELECT * FROM {surveys} WHERE business_id = ? ORDER BY CASE WHEN status = 'live' THEN 0 ELSE 1 END, response_count DESC, id DESC LIMIT 1", [$b['id']]);

        View::render('app/dashboard', [
            'title' => 'Overview',
            'range' => $range, 'sid' => $sid, 'surveys' => $surveys,
            'summary' => $summary, 'prev' => $prev,
            'trend' => $ins->trend(),
            'sources' => $ins->sources(6),
            'themes' => $ins->themes(),
            'highlights' => $ins->highlights(),
            'needs' => Insights::needsResponse((int)$b['id']),
            'latest' => $latest,
            'shareSurvey' => $shareSurvey,
            'hasSurveys' => (bool)$surveys,
            'totalResponses' => (int)DB::value('SELECT COUNT(*) FROM {responses} WHERE business_id = ?', [$b['id']]),
        ]);
    }
}

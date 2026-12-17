<?php
/**
 * ExportController — downloads (CSV, Excel, JSON, TSV, XML) and a
 * print-ready insights report (use the browser's "Save as PDF").
 */
namespace App;

class ExportController
{
    public function index(): void
    {
        [$range, $sid, $surveys] = DashboardController::filters('30');
        $b = Auth::business();
        View::render('app/export', [
            'title' => 'Export', 'range' => $range, 'sid' => $sid, 'surveys' => $surveys,
            'formats' => Exporter::FORMATS, 'webhook' => $b['webhook_url'],
            'total' => (int)DB::value('SELECT COUNT(*) FROM {responses} WHERE business_id = ?', [$b['id']]),
        ]);
    }

    public function download(): void
    {
        $b = Auth::business();
        [$range, $sid] = DashboardController::filters('30');
        $format = isset(Exporter::FORMATS[input('format')]) ? input('format') : 'csv';
        $sentiment = in_array(input('sentiment'), ['positive', 'neutral', 'negative'], true) ? input('sentiment') : null;
        $from = $range === 'all' ? '1970-01-01 00:00:00' : days_ago((int)$range);
        $rows = Exporter::responses((int)$b['id'], $sid, $from, now(), $sentiment);
        Audit::log('export.' . $format, count($rows) . ' responses');
        $name = slugify($b['name'], 40) . '-feedback-' . date('Y-m-d');
        Exporter::send($format, $name, $rows, $b['timezone']);
    }

    public function report(): void
    {
        $b = Auth::business();
        [$range, $sid, $surveys] = DashboardController::filters('30');
        $ins = Insights::forRange((int)$b['id'], $b['timezone'], $range, $sid);
        $surveyTitle = null;
        foreach ($surveys as $s) if ((int)$s['id'] === $sid) $surveyTitle = $s['title'];
        $quotes = DB::all("SELECT quote, sentiment_label, name, rating, nps, created_at FROM {responses}
            WHERE business_id = ? AND quote IS NOT NULL AND created_at >= ?" . ($sid ? ' AND survey_id = ' . (int)$sid : '') . "
            ORDER BY CASE WHEN sentiment_label = 'negative' THEN 0 ELSE 1 END, created_at DESC LIMIT 8", [$b['id'], $ins->from]);
        View::render('app/report', [
            'title' => 'Feedback report — ' . $b['name'], 'b' => $b, 'range' => $range, 'surveyTitle' => $surveyTitle,
            'summary' => $ins->summary(), 'prev' => $ins->previous()->summary(), 'trend' => $ins->trend(),
            'sources' => $ins->sources(8), 'themes' => $ins->themes(), 'highlights' => $ins->highlights(),
            'keywords' => $ins->keywords(10), 'quotes' => $quotes, 'questions' => $ins->questionBreakdown(),
        ], 'print');
    }
}

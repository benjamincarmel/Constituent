<?php
/**
 * InsightsController — deep-dive analytics, the "Ask your feedback" agent
 * and the Customers view (feedback grouped by customer email).
 */
namespace App;

class InsightsController
{
    public function index(): void
    {
        $b = Auth::business();
        [$range, $sid, $surveys] = DashboardController::filters('30');
        $ins = Insights::forRange((int)$b['id'], $b['timezone'], $range, $sid);
        View::render('app/insights', [
            'title' => 'Insights',
            'range' => $range, 'sid' => $sid, 'surveys' => $surveys,
            'summary' => $ins->summary(),
            'prev' => $ins->previous()->summary(),
            'trend' => $ins->trend(),
            'sources' => $ins->sources(10),
            'meta' => $ins->metaBreakdowns(),
            'heatmap' => $ins->heatmap(),
            'themes' => $ins->themes(),
            'keywords' => $ins->keywords(),
            'questions' => $ins->questionBreakdown(),
            'highlights' => $ins->highlights(),
        ]);
    }

    public function ask(): void
    {
        $b = Auth::business();
        $q = mb_substr(trim((string)input('q', '')), 0, 300);
        $result = $q !== '' ? FeedbackAgent::answer((int)$b['id'], $b['timezone'], $q) : null;
        View::render('app/ask', ['title' => 'Ask your feedback', 'q' => $q, 'result' => $result, 'examples' => FeedbackAgent::examples()]);
    }

    public function customers(): void
    {
        $bid = Auth::businessId();
        $q = (string)input('q', '');
        $sort = in_array(input('sort'), ['recent', 'responses', 'happiest', 'unhappiest'], true) ? input('sort') : 'recent';
        $sql = 'SELECT email, MAX(name) AS name, COUNT(*) AS responses, MAX(created_at) AS last_seen, MIN(created_at) AS first_seen,
                AVG(rating) AS rating, AVG(sentiment) AS sentiment, MAX(nps) AS nps_max, MIN(nps) AS nps_min,
                SUM(consent_contact) AS followups, SUM(CASE WHEN status IN (\'new\', \'progress\') THEN 1 ELSE 0 END) AS open_items
            FROM {responses} WHERE business_id = ? AND email IS NOT NULL AND email <> \'\'';
        $p = [$bid];
        if ($q !== '') {
            $sql .= ' AND (email LIKE ? OR name LIKE ?)';
            array_push($p, "%$q%", "%$q%");
        }
        $order = match ($sort) {
            'responses' => 'responses DESC',
            'happiest' => 'sentiment DESC',
            'unhappiest' => 'sentiment ASC',
            default => 'last_seen DESC',
        };
        $rows = DB::all($sql . " GROUP BY email ORDER BY $order LIMIT 300", $p);
        $known = (int)DB::value("SELECT COUNT(DISTINCT email) FROM {responses} WHERE business_id = ? AND email IS NOT NULL AND email <> ''", [$bid]);
        $repeat = (int)DB::value("SELECT COUNT(*) FROM (SELECT email FROM {responses} WHERE business_id = ? AND email IS NOT NULL AND email <> '' GROUP BY email HAVING COUNT(*) > 1) t", [$bid]);
        View::render('app/customers', ['title' => 'Customers', 'rows' => $rows, 'q' => $q, 'sort' => $sort, 'known' => $known, 'repeat' => $repeat]);
    }
}

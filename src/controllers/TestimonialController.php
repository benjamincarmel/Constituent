<?php
/**
 * TestimonialController — turn happy customers into social proof and close
 * the loop publicly with "You said, we did" updates. Both appear on the
 * business's public wall (/wall/{slug}), which can be embedded anywhere.
 */
namespace App;

class TestimonialController
{
    public function index(): void
    {
        $b = Auth::business();
        $featured = DB::all("SELECT r.*, s.title AS survey_title FROM {responses} r JOIN {surveys} s ON s.id = r.survey_id
            WHERE r.business_id = ? AND r.featured = 1 ORDER BY r.created_at DESC", [$b['id']]);
        $candidates = DB::all("SELECT r.*, s.title AS survey_title FROM {responses} r JOIN {surveys} s ON s.id = r.survey_id
            WHERE r.business_id = ? AND r.featured = 0 AND r.consent_testimonial = 1 AND r.quote IS NOT NULL AND r.sentiment_label = 'positive'
            ORDER BY r.sentiment DESC, r.created_at DESC LIMIT 12", [$b['id']]);
        $updates = DB::all('SELECT * FROM {updates} WHERE business_id = ? ORDER BY created_at DESC', [$b['id']]);
        View::render('app/testimonials', [
            'title' => 'Testimonials & updates', 'b' => $b, 'featured' => $featured, 'candidates' => $candidates, 'updates' => $updates,
            'wallUrl' => url('wall/' . $b['slug']),
        ]);
    }

    public function addUpdate(): void
    {
        $title = mb_substr(trim((string)input('title')), 0, 190);
        if ($title === '') {
            flash('error', 'Give your update a short headline.');
            redirect('app/testimonials');
        }
        DB::insert('updates', ['business_id' => Auth::businessId(), 'title' => $title, 'body' => mb_substr(trim((string)input('body')), 0, 2000) ?: null, 'created_at' => now()]);
        Audit::log('update.create', $title);
        flash('success', 'Published to your public wall.');
        redirect('app/testimonials');
    }

    public function deleteUpdate(int $id): void
    {
        DB::delete('updates', 'id = ? AND business_id = ?', [$id, Auth::businessId()]);
        flash('success', 'Update removed.');
        redirect('app/testimonials');
    }
}

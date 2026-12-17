<?php
/**
 * HomeController — "/" sends signed-in users to their workspace and shows
 * logged-out visitors the marketing landing page (toggle in Admin → Settings).
 */
namespace App;

class HomeController
{
    public function index(): void
    {
        if (Auth::user()) redirect(Auth::home());
        if (setting('landing_enabled', '1') !== '1') redirect('login');
        View::render('public/landing', ['title' => setting('app_name') . ' — ' . setting('tagline')], 'landing');
    }

    /** Social preview image: admin-uploaded override or the bundled default. */
    public function ogImage(): void
    {
        $custom = setting('og_image_path');
        redirect($custom ? upload_url($custom) : base_url() . '/assets/img/og-image.png');
    }
}

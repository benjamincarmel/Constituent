<?php
/**
 * Route table.  $router->add(methods, pattern, [Controller, method], guard, csrf)
 *
 * Guards: guest | auth | admin | business (owner+member) | owner
 * Patterns: {id} = number, {slug}/{token}/{format} = url-safe text.
 * Add new routes here; keep them grouped by area.
 */

use App\{HomeController, AuthController, PublicController, AdminController, DashboardController,
    SurveyController, InboxController, InsightsController, TestimonialController, ExportController,
    SettingsController, AccountController};

/* ---- Public ---- */
$router->add('GET', '', [HomeController::class, 'index']);
$router->add('GET', 'og-image', [HomeController::class, 'ogImage']);
$router->add('GET', 's/{slug}', [PublicController::class, 'survey']);
$router->add('POST', 's/{slug}', [PublicController::class, 'submit'], null, false);       // signed token instead of session CSRF
$router->add('POST', 's/{slug}/vote', [PublicController::class, 'vote'], null, false);    // one-click score capture
$router->add('GET', 'wall/{slug}', [PublicController::class, 'wall']);

/* ---- Auth ---- */
$router->add('GET|POST', 'login', [AuthController::class, 'login'], 'guest');
$router->add('POST', 'logout', [AuthController::class, 'logout'], 'auth');
$router->add('GET|POST', 'register', [AuthController::class, 'register'], 'guest');
$router->add('GET|POST', 'forgot', [AuthController::class, 'forgot'], 'guest');
$router->add('GET|POST', 'reset/{token}', [AuthController::class, 'reset'], 'guest');

/* ---- Account (any signed-in user) ---- */
$router->add('GET|POST', 'account', [AccountController::class, 'index'], 'auth');
$router->add('POST', 'account/return', [AccountController::class, 'stopImpersonating'], 'auth');

/* ---- Instance admin ---- */
$router->add('GET', 'admin', [AdminController::class, 'dashboard'], 'admin');
$router->add('GET', 'admin/businesses', [AdminController::class, 'businesses'], 'admin');
$router->add('GET|POST', 'admin/businesses/new', [AdminController::class, 'businessNew'], 'admin');
$router->add('GET|POST', 'admin/businesses/{id}', [AdminController::class, 'businessEdit'], 'admin');
$router->add('POST', 'admin/businesses/{id}/status', [AdminController::class, 'businessStatus'], 'admin');
$router->add('POST', 'admin/businesses/{id}/delete', [AdminController::class, 'businessDelete'], 'admin');
$router->add('POST', 'admin/businesses/{id}/impersonate', [AdminController::class, 'impersonate'], 'admin');
$router->add('GET', 'admin/users', [AdminController::class, 'users'], 'admin');
$router->add('POST', 'admin/users/new', [AdminController::class, 'userCreate'], 'admin');
$router->add('POST', 'admin/users/{id}/password', [AdminController::class, 'userPassword'], 'admin');
$router->add('POST', 'admin/users/{id}/status', [AdminController::class, 'userStatus'], 'admin');
$router->add('POST', 'admin/users/{id}/delete', [AdminController::class, 'userDelete'], 'admin');
$router->add('GET|POST', 'admin/settings', [AdminController::class, 'settings'], 'admin');
$router->add('GET', 'admin/audit', [AdminController::class, 'audit'], 'admin');

/* ---- Business workspace ---- */
$router->add('GET', 'app', [DashboardController::class, 'index'], 'business');

$router->add('GET', 'app/surveys', [SurveyController::class, 'index'], 'business');
$router->add('GET|POST', 'app/surveys/new', [SurveyController::class, 'create'], 'business');
$router->add('GET|POST', 'app/surveys/{id}/edit', [SurveyController::class, 'edit'], 'business');
$router->add('GET', 'app/surveys/{id}/share', [SurveyController::class, 'share'], 'business');
$router->add('GET', 'app/surveys/{id}/qr.{format}', [SurveyController::class, 'qr'], 'business');
$router->add('GET', 'app/surveys/{id}/sign', [SurveyController::class, 'sign'], 'business');
$router->add('POST', 'app/surveys/{id}/status', [SurveyController::class, 'status'], 'business');
$router->add('POST', 'app/surveys/{id}/duplicate', [SurveyController::class, 'duplicate'], 'business');
$router->add('POST', 'app/surveys/{id}/delete', [SurveyController::class, 'delete'], 'owner');

$router->add('GET', 'app/inbox', [InboxController::class, 'index'], 'business');
$router->add('POST', 'app/inbox/bulk', [InboxController::class, 'bulk'], 'business');
$router->add('GET', 'app/inbox/{id}', [InboxController::class, 'show'], 'business');
$router->add('POST', 'app/inbox/{id}/update', [InboxController::class, 'update'], 'business');
$router->add('POST', 'app/inbox/{id}/note', [InboxController::class, 'note'], 'business');
$router->add('POST', 'app/inbox/{id}/reply', [InboxController::class, 'reply'], 'business');
$router->add('POST', 'app/inbox/{id}/delete', [InboxController::class, 'delete'], 'owner');

$router->add('GET', 'app/insights', [InsightsController::class, 'index'], 'business');
$router->add('GET', 'app/ask', [InsightsController::class, 'ask'], 'business');
$router->add('GET', 'app/customers', [InsightsController::class, 'customers'], 'business');

$router->add('GET', 'app/testimonials', [TestimonialController::class, 'index'], 'business');
$router->add('POST', 'app/updates', [TestimonialController::class, 'addUpdate'], 'business');
$router->add('POST', 'app/updates/{id}/delete', [TestimonialController::class, 'deleteUpdate'], 'business');

$router->add('GET', 'app/export', [ExportController::class, 'index'], 'business');
$router->add('GET', 'app/export/download', [ExportController::class, 'download'], 'business');
$router->add('GET', 'app/report', [ExportController::class, 'report'], 'business');

$router->add('GET|POST', 'app/settings', [SettingsController::class, 'index'], 'owner');
$router->add('POST', 'app/settings/test-alert', [SettingsController::class, 'testAlert'], 'owner');
$router->add('POST', 'app/settings/tags', [SettingsController::class, 'addTag'], 'business');
$router->add('POST', 'app/settings/tags/{id}/delete', [SettingsController::class, 'deleteTag'], 'owner');
$router->add('GET', 'app/team', [SettingsController::class, 'team'], 'owner');
$router->add('POST', 'app/team', [SettingsController::class, 'addMember'], 'owner');
$router->add('POST', 'app/team/{id}/delete', [SettingsController::class, 'removeMember'], 'owner');

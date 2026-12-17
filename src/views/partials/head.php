<?php
/**
 * <head> shared by every layout: meta, favicons, social preview, styles.
 * Variables: $title (page title), optional $metaDescription, $ogImage, $accent.
 */
$appName = setting('app_name', 'Constituent');
$desc = $metaDescription ?? setting('tagline');
$ogImg = $ogImage ?? url('og-image');
$accentColor = safe_color($accent ?? setting('accent_color'));
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e(($title ?? '') ? $title . ' · ' . $appName : $appName) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<meta name="theme-color" content="#ffffff">
<link rel="icon" href="<?= asset('img/favicon.svg') ?>" type="image/svg+xml">
<link rel="icon" href="<?= asset('img/favicon-32.png') ?>" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="<?= asset('img/apple-touch-icon.png') ?>">
<link rel="manifest" href="<?= base_url() ?>/assets/site.webmanifest">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e($appName) ?>">
<meta property="og:title" content="<?= e($title ?? $appName) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:image" content="<?= e($ogImg) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($title ?? $appName) ?>">
<meta name="twitter:description" content="<?= e($desc) ?>">
<meta name="twitter:image" content="<?= e($ogImg) ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<style>:root{--accent:<?= $accentColor ?>}</style>

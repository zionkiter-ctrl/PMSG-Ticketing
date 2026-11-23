<?php
// Saves the Light / Dark / System choice from the profile menu, then goes back to the page.
// With JavaScript on, app.js switches instantly and saves the same cookie itself; this page is the
// no-JavaScript path. POST + CSRF like every other change (RULES.md §4.4).
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}
csrf_check();
// The switch sends "toggle". Before the first switch the device setting is unknown here; light is the usual one.
$choice = (string) ($_POST['theme'] ?? '');
if ($choice === 'toggle') {
    $choice = theme_choice() === 'dark' ? 'light' : 'dark';
}
save_theme_choice($choice);

// Back to the page the menu was on: only an app-relative path, never another site.
$back = (string) ($_POST['back'] ?? '');
$base = base() . '/';
if (str_starts_with($back, $base) && !str_contains($back, '//') && !str_contains($back, '\\')
    && strlen($back) <= 500) {
    redirect(substr($back, strlen($base)));
}
redirect('dashboard.php');

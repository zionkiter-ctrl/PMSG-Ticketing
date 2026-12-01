<?php
// Deletes one of the signed-in person's own saved drafts (My Tickets → Drafts). POST + CSRF only.
// Another person's draft id is simply not found (404), so ids cannot be probed.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('tickets.create');
require_once __DIR__ . '/../lib/tickets.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !drafts_available()) {
    redirect('tickets/mine.php?show=drafts');
}
csrf_check();
if (!delete_own_draft($me, (int) ($_POST['id'] ?? 0))) {
    not_found();
}
flash_set('ok', 'Draft deleted.');
redirect('tickets/mine.php?show=drafts');

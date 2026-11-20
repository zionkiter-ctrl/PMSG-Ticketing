<?php
// Called by assets/app.js when someone clicks "Stay signed in".
// current_user() refreshes the idle timer; nothing else changes.
require __DIR__ . '/includes/bootstrap.php';

http_response_code(current_user() ? 204 : 401);

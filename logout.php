<?php
require __DIR__ . '/includes/bootstrap.php';

// Signing out must be a POST with a valid token, so another site cannot
// sign people out by loading an image or link.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!empty($_SESSION['user_id'])) {
        audit('logout', (int) $_SESSION['user_id']);
    }
    end_session_with_message('You have been securely signed out of your account.', 'ok', 'Signed out successfully');
}
redirect('login.php');

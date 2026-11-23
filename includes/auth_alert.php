<?php
declare(strict_types=1);

// Compact message box for the sign-in pages: icon, optional bold title, message.
// Success and info messages close by themselves after a few seconds (assets/app.js, data-autodismiss);
// errors stay until the person acts. Text is always shown with the icon, so colour is never the only signal.
// Needs includes/icons.php.
function auth_alert(string $type, string $message, ?string $title = null): string
{
    $kinds = [
        'ok'    => ['check-circle', 'status'],
        'info'  => ['info', 'status'],
        'warn'  => ['alert-triangle', 'status'],
        'error' => ['alert-triangle', 'alert'],
    ];
    if (!isset($kinds[$type])) {
        $type = 'info';
    }
    [$iconName, $role] = $kinds[$type];
    $auto = $type === 'ok' ? ' data-autodismiss' : '';

    return '<div class="auth-alert auth-alert-' . e($type) . '" role="' . $role . '"' . $auto . '>'
        . '<span class="auth-alert-icon">' . icon($iconName, 18) . '</span>'
        . '<div class="auth-alert-text">'
        . ($title !== null && $title !== '' ? '<strong>' . e($title) . '</strong>' : '')
        . '<span>' . e($message) . '</span>'
        . '</div>'
        . '<button type="button" class="auth-alert-close" data-dismiss-alert aria-label="Close message" hidden>'
        . icon('x', 15) . '</button>'
        . '</div>';
}

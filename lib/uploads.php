<?php
declare(strict_types=1);

// Secure file uploads (RULES.md §4.6). Plain functions, no HTML.
// Files are checked by their real content, stored outside the web root under a random name,
// and only ever served by tickets/download.php after a permission check.

// Allowed extension => [MIME types finfo may report, MIME type we store and serve].
const UPLOAD_TYPES = [
    'png'  => [['image/png'], 'image/png'],
    'jpg'  => [['image/jpeg'], 'image/jpeg'],
    'jpeg' => [['image/jpeg'], 'image/jpeg'],
    'gif'  => [['image/gif'], 'image/gif'],
    'webp' => [['image/webp'], 'image/webp'],
    'pdf'  => [['application/pdf'], 'application/pdf'],
    'txt'  => [['text/*'], 'text/plain'],
    'log'  => [['text/*'], 'text/plain'],
    'docx' => [['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
               'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'xlsx' => [['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
               'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    'zip'  => [['application/zip', 'application/x-zip-compressed'], 'application/zip'],
];

function upload_max_bytes(): int
{
    return (int) cfg('upload_max_mb') * 1024 * 1024;
}

function upload_accept_attr(): string
{
    return '.' . implode(',.', array_keys(UPLOAD_TYPES));
}

function upload_hint(): string
{
    return 'Up to ' . (int) cfg('upload_max_files') . ' files, ' . (int) cfg('upload_max_mb') . ' MB each: '
         . 'screenshots (PNG, JPG, GIF, WebP), PDF, text or log files, Word, Excel or ZIP.';
}

function format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' MB';
    }
    return $bytes >= 1024 ? round($bytes / 1024) . ' KB' : $bytes . ' bytes';
}

// Display-safe original file name: no path, no control characters, at most 255 characters.
function clean_file_name(string $name): string
{
    $name = str_replace('\\', '/', $name);
    $name = basename($name);
    $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
    $name = trim($name, " .\t");
    if ($name === '') {
        $name = 'file';
    }
    if (mb_strlen($name) > 255) {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $name = mb_substr($name, 0, 250 - mb_strlen($ext)) . '.' . $ext;
    }
    return $name;
}

// Turns $_FILES['field'] (multiple) into a list of single files, skipping empty slots.
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || !isset($f['name'])) {
        return [];
    }
    $out = [];
    foreach ((array) $f['name'] as $i => $name) {
        $error = (int) ((array) $f['error'])[$i];
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = [
            'name'  => (string) $name,
            'tmp'   => (string) ((array) $f['tmp_name'])[$i],
            'size'  => (int) ((array) $f['size'])[$i],
            'error' => $error,
        ];
    }
    return $out;
}

// Checks every file. Returns [list of accepted files, error message or null].
function validate_uploads(array $files): array
{
    $maxFiles = (int) cfg('upload_max_files');
    $maxMb = (int) cfg('upload_max_mb');
    if (count($files) > $maxFiles) {
        return [[], "You can attach up to {$maxFiles} files at a time. Remove some and try again."];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $ok = [];
    foreach ($files as $f) {
        $name = clean_file_name($f['name']);
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || ($f['error'] === UPLOAD_ERR_OK && $f['size'] > upload_max_bytes())) {
            return [[], "\"{$name}\" is larger than {$maxMb} MB. Attach a smaller file, or compress it into a ZIP."];
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp'])) {
            if ($f['error'] !== UPLOAD_ERR_OK) {
                error_log('[ticketing] upload error code ' . $f['error']);
            }
            return [[], "\"{$name}\" did not upload completely. Please choose it again."];
        }
        if ($f['size'] === 0) {
            return [[], "\"{$name}\" is empty. Choose a different file."];
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(UPLOAD_TYPES[$ext])) {
            return [[], "\"{$name}\" is not an allowed file type. " . upload_hint()];
        }
        [$allowed, $storeMime] = UPLOAD_TYPES[$ext];
        $real = (string) $finfo->file($f['tmp']);
        $match = false;
        foreach ($allowed as $a) {
            if ($a === $real || (str_ends_with($a, '/*') && str_starts_with($real, substr($a, 0, -1)))) {
                $match = true;
            }
        }
        if (!$match) {
            return [[], "\"{$name}\" does not look like a real .{$ext} file, so it was not accepted."];
        }
        $ok[] = ['tmp' => $f['tmp'], 'name' => $name, 'size' => $f['size'], 'mime' => $storeMime,
                 'sha256' => (string) hash_file('sha256', $f['tmp'])];
    }
    return [$ok, null];
}

// The storage folder, created on first use. Refuses to work if it is inside the web root.
function storage_dir(): string
{
    $dir = rtrim((string) cfg('storage_path'), '/\\');
    if ($dir === '') {
        throw new RuntimeException('storage_path is not set in config.php');
    }
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create the upload folder ' . $dir);
    }
    $real = (string) realpath($dir);
    $docRoot = (string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($docRoot !== '' && stripos($real . DIRECTORY_SEPARATOR, rtrim($docRoot, '/\\') . DIRECTORY_SEPARATOR) === 0) {
        throw new RuntimeException('storage_path must be outside the web root: ' . $real);
    }
    // Defence in depth, in case the folder is ever moved under a web server.
    if (!is_file($real . '/.htaccess')) {
        file_put_contents($real . '/.htaccess', "Require all denied\n");
    }
    return $real;
}

function attachment_path(string $storedName): ?string
{
    if (!preg_match('/^[a-f0-9]{32}$/', $storedName)) {
        return null;
    }
    $path = storage_dir() . DIRECTORY_SEPARATOR . $storedName;
    return is_file($path) ? $path : null;
}

// Moves validated files into storage and records them. Call inside a transaction;
// every saved path is added to $moved so it can be deleted if the transaction fails.
function store_uploads(array $files, int $ticketId, ?int $commentId, int $uploaderId, array &$moved): void
{
    if (!$files) {
        return;
    }
    $dir = storage_dir();
    $insert = db()->prepare(
        'INSERT INTO ticket_attachments (ticket_id, comment_id, uploader_id, original_name, stored_name, mime, size_bytes, sha256)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($files as $f) {
        $stored = bin2hex(random_bytes(16));
        $target = $dir . DIRECTORY_SEPARATOR . $stored;
        if (!move_uploaded_file($f['tmp'], $target)) {
            throw new RuntimeException('Could not save an uploaded file to the storage folder');
        }
        $moved[] = $target;
        $insert->execute([$ticketId, $commentId, $uploaderId, $f['name'], $stored, $f['mime'], $f['size'], $f['sha256']]);
    }
}

function discard_files(array $paths): void
{
    foreach ($paths as $p) {
        if (is_file($p)) {
            unlink($p);
        }
    }
}

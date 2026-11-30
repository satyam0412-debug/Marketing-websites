<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require_api();

$file = $_FILES['image'] ?? null;
$error = is_array($file) ? (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;

if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
    fail('Photo is too large. Try a smaller one.', 400);
}
if ($error !== UPLOAD_ERR_OK) {
    fail('Upload failed. Try again.', 400);
}
if ($file['size'] > 5 * 1024 * 1024) {
    fail('Photo must be 5 MB or smaller.', 400);
}

$types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);

if (!isset($types[$mime]) || @getimagesize($file['tmp_name']) === false) {
    fail('Use a JPG, PNG or WebP photo.', 400);
}

$gallery = ($_POST['target'] ?? '') === 'gallery';
$dir = ROOT . ($gallery ? '/assets/gallery' : '/assets/menu');
if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
    fail('Could not create the photo folder.', 500);
}

$name = ($gallery ? 'g-' : 'm-') . bin2hex(random_bytes(8)) . '.' . $types[$mime];

if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
    fail('Could not save the photo.', 500);
}
@chmod($dir . '/' . $name, 0644);

json_out(['path' => ($gallery ? 'assets/gallery/' : 'assets/menu/') . $name]);

<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/serializers.php';
allow(['POST']);

$me = require_login();
$file = $_FILES['avatar'] ?? null;
if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
    fail('Please choose an image.', 422, ['avatar' => 'Please choose an image']);
}
if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    fail('Upload failed. Try a smaller image.', 422, ['avatar' => 'Upload failed']);
}
if ($file['size'] > $GLOBALS['config']['max_upload']) {
    fail('Image is too large (max 2 MB).', 422, ['avatar' => 'Photo must be smaller than 2 MB']);
}
// Check the real content type, not the file name sent by the browser.
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
$ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
if (!$ext || @getimagesize($file['tmp_name']) === false) {
    fail('Only JPG, PNG, WEBP or GIF images are allowed.', 422, ['avatar' => 'Photo must be a JPG, PNG, WEBP or GIF image']);
}

$dir = $GLOBALS['config']['upload_dir'];
if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
    throw new RuntimeException('Cannot create upload directory');
}
$name = bin2hex(random_bytes(16)) . '.' . $ext;                 // random name: no user-controlled path
if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
    throw new RuntimeException('Cannot save uploaded file');
}

$old = q('SELECT avatar FROM users WHERE id = ?', [$me['id']])->fetchColumn();
q('UPDATE users SET avatar = ? WHERE id = ?', [$name, $me['id']]);
if ($old && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif)$/', (string) $old)) {
    @unlink($dir . '/' . $old);
}
json_out(['ok' => true, 'avatar' => $name]);

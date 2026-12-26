<?php

ini_set('display_errors', '0');

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_out(['ok' => false, 'msg' => 'Sai phương thức'], 405);
}

if ((string) ($_COOKIE['vbook_user'] ?? '') === '') {
    json_out(['ok' => false, 'msg' => 'Bạn chưa đăng nhập'], 401);
}

if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 12 * 1024 * 1024) {
    json_out(['ok' => false, 'msg' => 'Ảnh tối đa 10MB'], 413);
}

$file = $_FILES['image'] ?? null;

if (!is_array($file)) {
    json_out(['ok' => false, 'msg' => 'Thiếu file'], 400);
}

$error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
    json_out(['ok' => false, 'msg' => 'Ảnh tối đa 10MB'], 413);
}

if ($error !== UPLOAD_ERR_OK) {
    json_out(['ok' => false, 'msg' => 'File không hợp lệ'], 400);
}

$tmp = (string) ($file['tmp_name'] ?? '');
$size = (int) ($file['size'] ?? 0);

if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0) {
    json_out(['ok' => false, 'msg' => 'File không hợp lệ'], 400);
}

if ($size > 10 * 1024 * 1024) {
    json_out(['ok' => false, 'msg' => 'Ảnh tối đa 10MB'], 413);
}

$info = @getimagesize($tmp);

if (!is_array($info)) {
    json_out(['ok' => false, 'msg' => 'Ảnh không hợp lệ'], 415);
}

$ext = match ($info[2] ?? 0) {
    IMAGETYPE_JPEG => 'jpg',
    IMAGETYPE_PNG => 'png',
    IMAGETYPE_GIF => 'gif',
    IMAGETYPE_WEBP => 'webp',
    default => '',
};

if ($ext === '') {
    json_out(['ok' => false, 'msg' => 'Ảnh không hợp lệ'], 415);
}

$dir = __DIR__ . '/upload';

if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
    json_out(['ok' => false, 'msg' => 'Lỗi lưu file'], 500);
}

$base = preg_replace('/[^A-Za-z0-9._-]/', '', basename($tmp));

if ($base === '') {
    $base = bin2hex(random_bytes(8));
}

$name = $base . '.' . $ext;

if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
    json_out(['ok' => false, 'msg' => 'Lỗi lưu file'], 500);
}

@chmod($dir . '/' . $name, 0644);

foreach (glob($dir . '/*') ?: [] as $old) {
    $mtime = is_file($old) ? @filemtime($old) : false;
    if ($mtime !== false && $mtime < time() - 86400) {
        @unlink($old);
    }
}

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['REQUEST_SCHEME'] ?? '') === 'https')
    || (($_SERVER['SERVER_PORT'] ?? '') == 443);

$host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');

if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
    $host = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
}

$path = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/upload.php'))), '/');
$url = ($https ? 'https' : 'http') . '://' . $host . $path . '/upload/' . rawurlencode($name);

json_out([
    'ok' => true,
    'url' => $url,
    'width' => (int) ($info[0] ?? 0),
    'height' => (int) ($info[1] ?? 0),
]);

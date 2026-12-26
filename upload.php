<?php

function upload_image(string &$path): array
{
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 102 * 1024 * 1024) {
        json_out(['ok' => false, 'msg' => 'Ảnh tối đa 100MB'], 413);
    }

    $file = $_FILES['image'] ?? null;

    if (!is_array($file)) {
        json_out(['ok' => false, 'msg' => 'Thiếu file'], 400);
    }

    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        json_out(['ok' => false, 'msg' => 'Ảnh tối đa 100MB'], 413);
    }

    if ($error !== UPLOAD_ERR_OK) {
        json_out(['ok' => false, 'msg' => 'File không hợp lệ'], 400);
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);

    if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0) {
        json_out(['ok' => false, 'msg' => 'File không hợp lệ'], 400);
    }

    if ($size > 100 * 1024 * 1024) {
        json_out(['ok' => false, 'msg' => 'Ảnh tối đa 100MB'], 413);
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

    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $path = $dir . '/' . $name;

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['REQUEST_SCHEME'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);

    $host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');

    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
        $host = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
    }

    $base_path = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/api.php'))), '/');
    $url = ($https ? 'https' : 'http') . '://' . $host . $base_path . '/upload/' . rawurlencode($name);

    if (!move_uploaded_file($tmp, $path)) {
        json_out(['ok' => false, 'msg' => 'Lỗi lưu file'], 500);
    }

    @chmod($path, 0644);

    return [
        'url' => $url,
        'width' => (int) $info[0],
        'height' => (int) $info[1],
    ];
}

function clean_uploads(): void
{
    $dir = __DIR__ . '/upload';
    $marker = $dir . '/.cleanup';
    if (@filemtime($marker) > time() - 3600) {
        return;
    }

    @touch($marker);
    foreach (glob($dir . '/*') ?: [] as $old) {
        $mtime = is_file($old) ? @filemtime($old) : false;
        if ($mtime !== false && $mtime < time() - 86400) {
            @unlink($old);
        }
    }
}

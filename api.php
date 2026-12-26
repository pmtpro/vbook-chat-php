<?php

ini_set('display_errors', '0');

const API = 'https://vbookapp.com/api';
const GOOGLE = 'https://www.googleapis.com/identitytoolkit/v3/relyingparty/verifyPassword';
const FIREBASE_KEY = 'AIzaSyCxYQY55Re7J0K1NfAdUQPwv3ydvh-EUQY';
const DEVICE_ID = 'd69298e9003ed32e';
const DEVICE_NAME = 'Xiaomi 220333QAG';
const FCM_TOKEN = 'cMVphZHwRLq8rkZHBgtwSl:APA91bF_XpeHTHg0Vp5hXQnw6MfsvZCrJGFeqBsmtkN0a6YfGZlBbku0wSxawGmElMHXD4hsUcw_iDZ1e1OKC8G2gbHzEst4Ugezd4iABm24ShT1e4tNhAKCfEFO5g3kzkE1Ro_xwHS4';
const UA = 'Mozilla/5.0 (Linux; Android 10; Pixel 2 XL) AppleWebKit/537.36 (KHTML, like Gecko; compatible; Googlebot/2.1; +http://www.google.com/bot.html) Chrome/104.0.5112.79 Mobile Safari/537.36';

date_default_timezone_set('Asia/Ho_Chi_Minh');

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function http(string $url, ?array $post = null, array $headers = [], bool $json = false): ?array
{
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => UA,
    ];

    if ($post !== null) {
        if ($json) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($post, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $options[CURLOPT_POSTFIELDS] = http_build_query($post);
        }
        $options[CURLOPT_POST] = true;
    }

    $options[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($raw) || $raw === '') {
        return $status > 0 ? ['code' => $status, 'http' => true] : null;
    }

    $data = json_decode($raw, true);

    if (is_array($data)) {
        return $data;
    }

    return $status > 0 ? ['code' => $status, 'http' => true] : null;
}

function cache(string $key, callable $fn, int $ttl): ?array
{
    $dir = __DIR__ . '/cache';
    $file = $dir . '/' . $key . '.json';
    $fail = $file . '.fail';
    $cached = null;

    if (is_file($file)) {
        $cached = json_decode((string) @file_get_contents($file), true);
        $cached = is_array($cached) ? $cached : null;

        if ($cached !== null && time() - (int) @filemtime($file) < $ttl) {
            return $cached;
        }
    }

    if (is_file($fail) && time() - (int) @filemtime($fail) < 5) {
        return $cached;
    }

    $data = $fn();

    if (is_array($data)) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            LOCK_EX
        );
        @unlink($fail);

        return $data;
    }

    @touch($fail);

    return $cached;
}

function content(?string $html): string
{
    $text = (string) $html;
    $text = preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', $text);
    $text = preg_replace('#<script\b[^>]*/?>#is', '', $text);

    $placeholders = [];
    $keep = function (string $value) use (&$placeholders): string {
        $placeholders[] = $value;

        return "\x01" . (count($placeholders) - 1) . "\x01";
    };

    $text = preg_replace_callback('/<emoji\s+src="([^"]+)"[^>]*>(?:[^<]*<\/emoji>)?/i', function (array $m) use ($keep): string {
        $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!preg_match('#^https?://#i', $url)) {
            return '';
        }

        return $keep('<img class="chat-emoji" src="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt="" loading="lazy" referrerpolicy="no-referrer">');
    }, $text);

    $text = preg_replace_callback('/<user\s+name="([^"]*)"\s*>(.*?)<\/user>/is', function (array $m) use ($keep): string {
        $name = htmlspecialchars(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $inner = htmlspecialchars(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return $keep('<b class="chat-user-tag">@' . $name . '</b>' . ($inner !== '' ? ' ' . $inner : ''));
    }, $text);

    $text = preg_replace_callback('/<user\s+name="([^"]*)"\s*\/>/i', function (array $m) use ($keep): string {
        $name = htmlspecialchars(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return $keep('<b class="chat-user-tag">@' . $name . '</b>');
    }, $text);

    $out = '';
    $allowed = [
        'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'del',
        'blockquote', 'code', 'pre', 'ul', 'ol', 'li', 'hr',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
    ];

    foreach (preg_split('/(<[^>]*>)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text] as $part) {
        if ($part === '') {
            continue;
        }

        if ($part[0] === '<' && preg_match('#^<\s*(/?)\s*([a-z0-9]+)(.*)>$#is', $part, $m)) {
            $close = $m[1] === '/';
            $tag = strtolower($m[2]);

            if ($tag === 'br') {
                $out .= '<br>';
                continue;
            }

            if (in_array($tag, $allowed, true)) {
                $out .= '<' . ($close ? '/' : '') . $tag . '>';
                continue;
            }

            if (($tag === 'a' || $tag === 'img') && !$close) {
                $attr = $tag === 'a' ? 'href' : 'src';
                $url = preg_match('/\b' . $attr . '\s*=\s*(["\'])(.*?)\1/is', $m[3], $u)
                    ? html_entity_decode(trim($u[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                    : '';

                if (!preg_match('#^https?://#i', $url)) {
                    continue;
                }

                $url = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $out .= $tag === 'a'
                    ? '<a href="' . $url . '" target="_blank" rel="noopener noreferrer nofollow">'
                    : '<img src="' . $url . '" alt="" loading="lazy" referrerpolicy="no-referrer">';
                continue;
            }

            if (($tag === 'a' || $tag === 'img') && $close) {
                $out .= '</' . $tag . '>';
            }
            continue;
        }

        $out .= str_replace(['<', '>'], ['&lt;', '&gt;'], $part);
    }

    foreach ($placeholders as $i => $value) {
        $out = str_replace("\x01" . $i . "\x01", $value, $out);
    }

    return $out;
}

function token(string $email, string $pass, bool $force = false): string
{
    $email = trim($email);
    if ($email === '') {
        return '';
    }

    $file = __DIR__ . '/cache/accounts.json';
    $db = json_decode((string) @file_get_contents($file), true);
    $db = is_array($db) ? $db : [];

    $key = md5(strtolower($email));
    $account = isset($db[$key]) && is_array($db[$key]) ? $db[$key] : [];
    $access = (string) ($account['token'] ?? '');
    $refresh = (string) ($account['rf'] ?? '');

    if (!$force && $access !== '') {
        return $access;
    }

    $save = function (string $access, string $refresh) use ($key, $file): string {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $db = json_decode((string) @file_get_contents($file), true);
        $db = is_array($db) ? $db : [];
        $db[$key] = ['token' => $access, 'rf' => $refresh];

        @file_put_contents(
            $file,
            json_encode($db, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
        @chmod($file, 0600);

        return $access;
    };

    if ($refresh !== '') {
        $res = http(API . '/user/token', ['refresh_token' => $refresh]);
        $data = is_array($res) && is_array($res['data'] ?? null) ? $res['data'] : [];

        if (($res['code'] ?? 0) == 200 && !empty($data['token'])) {
            return $save((string) $data['token'], $refresh);
        }
    }

    if ($pass === '') {
        return '';
    }

    $google = http(
        GOOGLE . '?key=' . FIREBASE_KEY,
        [
            'email' => $email,
            'password' => $pass,
            'returnSecureToken' => true,
            'clientType' => 'CLIENT_TYPE_ANDROID',
        ],
        [],
        true
    );
    $google_token = is_array($google) ? (string) ($google['idToken'] ?? '') : '';

    if ($google_token === '') {
        return '';
    }

    $login = http(API . '/user/login', [
        'token' => $google_token,
        'device_id' => DEVICE_ID,
        'device_name' => DEVICE_NAME,
        'fcm_token' => FCM_TOKEN,
    ]);
    $data = is_array($login) && is_array($login['data'] ?? null) ? $login['data'] : [];
    $newAccess = (string) ($data['token'] ?? '');
    $newRefresh = (string) ($data['refresh_token'] ?? '');

    if ($newAccess === '' || $newRefresh === '') {
        return '';
    }

    return $save($newAccess, $newRefresh);
}

$action = (string) ($_GET['action'] ?? '');

if ($action === 'feed') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        json_out(['ok' => false, 'msg' => 'Sai phương thức'], 405);
    }

    $page = max(1, min(15000, (int) ($_GET['page'] ?? 1)));
    $raw = cache('feed-' . $page, function () use ($page) {
        $res = http('https://vbookapp.com/api/chat?page=' . $page);

        return is_array($res) && is_array($res['data'] ?? null) ? $res : null;
    }, 10);

    if (!is_array($raw) || !isset($raw['data']) || !is_array($raw['data'])) {
        json_out(['ok' => false, 'msg' => 'Không tải được tin nhắn'], 502);
    }

    $cache_file = __DIR__ . '/cache/feed-' . $page . '.json';
    $stale = is_file($cache_file) && time() - (int) @filemtime($cache_file) >= 10;
    $groups = [];
    $last_user_id = null;

    foreach ($raw['data'] as $item) {
        if (!is_array($item)) {
            continue;
        }

        $user = isset($item['user']) && is_array($item['user']) ? $item['user'] : [];
        $user_id = (string) ($user['id'] ?? '');
        $type = (int) ($item['type'] ?? 0) === 1 ? 1 : 0;
        $time = (int) ($item['updated_at'] ?? $item['created_at'] ?? 0);

        $message = [
            'id' => (string) ($item['id'] ?? ''),
            'type' => $type,
            'time' => $time > 0 ? date('H:i•d/m/y', intdiv($time, 1000)) : '',
        ];

        if ($type === 1) {
            $image = json_decode((string) ($item['content'] ?? ''), true);
            $url = is_array($image) ? (string) ($image['url'] ?? '') : '';

            if (preg_match('#^https?://#i', $url)) {
                $message['url'] = $url;
                $message['width'] = max(0, (int) ($image['width'] ?? 0));
                $message['height'] = max(0, (int) ($image['height'] ?? 0));
            }
        } else {
            $message['html'] = content((string) ($item['content'] ?? ''));
        }

        if (isset($item['quote']) && is_array($item['quote'])) {
            $quote = $item['quote'];
            $quote_user = isset($quote['user']) && is_array($quote['user']) ? $quote['user'] : [];
            $quote_type = (int) ($quote['type'] ?? 0) === 1 ? 1 : 0;
            $quote_data = [
                'name' => (string) ($quote_user['name'] ?? ''),
                'type' => $quote_type,
            ];

            if ($quote_type === 1) {
                $image = json_decode((string) ($quote['content'] ?? ''), true);
                $url = is_array($image) ? (string) ($image['url'] ?? '') : '';
                if (preg_match('#^https?://#i', $url)) {
                    $quote_data['url'] = $url;
                }
            } else {
                $quote_data['html'] = content((string) ($quote['content'] ?? ''));
            }

            $message['quote'] = $quote_data;
        }

        if (!$groups || $last_user_id !== $user_id) {
            $color = '';
            $candidate = is_string($user['color'] ?? null) ? $user['color'] : '';
            $extra = isset($user['extra_color']) && is_array($user['extra_color'])
                ? ($user['extra_color'][0] ?? null)
                : null;

            if (preg_match('/^(#[0-9a-f]{3,8}|[a-z]{3,20})$/i', $candidate)) {
                $color = $candidate;
            } elseif (is_string($extra) && preg_match('/^(#[0-9a-f]{3,8}|[a-z]{3,20})$/i', $extra)) {
                $color = $extra;
            }

            $avatar = is_string($user['avatar'] ?? null) ? $user['avatar'] : '';
            $name = is_scalar($user['name'] ?? null) ? (string) $user['name'] : '';
            $groups[] = [
                'user' => [
                    'id' => $user_id,
                    'name' => $name,
                    'avatar' => preg_match('#^https?://#i', $avatar) ? $avatar : '',
                    'color' => $color !== '' ? $color : '#555',
                ],
                'messages' => [],
            ];
        }

        $groups[count($groups) - 1]['messages'][] = $message;
        $last_user_id = $user_id;
    }

    json_out([
        'ok' => true,
        'page' => $page,
        'stale' => $stale,
        'has_more' => count($raw['data']) >= 24,
        'groups' => $groups,
    ]);
}

if ($action === 'send') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_out(['ok' => false, 'msg' => 'Sai phương thức'], 405);
    }

    $email = (string) ($_COOKIE['vbook_user'] ?? '');
    $pass = (string) ($_COOKIE['vbook_pass'] ?? '');
    $text = trim((string) ($_POST['text'] ?? ''));
    $image_raw = trim((string) ($_POST['image'] ?? ''));
    $quote_id = trim((string) ($_POST['quote_id'] ?? ''));
    $payload = null;

    if ($image_raw !== '') {
        $image = json_decode($image_raw, true);
        $url = is_array($image) ? (string) ($image['url'] ?? '') : '';

        if (!preg_match('#^https?://#i', $url)) {
            json_out(['ok' => false, 'msg' => 'Ảnh không hợp lệ'], 400);
        }

        $payload = [
            'content' => json_encode([
                'url' => $url,
                'width' => max(0, (int) ($image['width'] ?? 0)),
                'height' => max(0, (int) ($image['height'] ?? 0)),
            ], JSON_UNESCAPED_SLASHES),
            'type' => 1,
        ];
    } else {
        if ($text === '') {
            json_out(['ok' => false, 'msg' => 'Nội dung trống'], 400);
        }

        if (mb_strlen($text, 'UTF-8') > 5000) {
            json_out(['ok' => false, 'msg' => 'Nội dung quá dài'], 400);
        }

        $payload = [
            'content' => nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            'type' => 0,
        ];

        if ($quote_id !== '' && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $quote_id)) {
            $payload['quote_id'] = $quote_id;
        }
    }

    $access = token($email, $pass);

    if ($access === '') {
        json_out(['ok' => false, 'msg' => 'Bạn chưa đăng nhập'], 401);
    }

    $res = http(API . '/chat', $payload, ['token: ' . $access]);

    if ($res === null) {
        json_out(['ok' => false, 'msg' => 'Lỗi mạng'], 502);
    }

    if ((int) ($res['code'] ?? 0) !== 200) {
        $access = token($email, $pass, true);

        if ($access !== '') {
            $res = http(API . '/chat', $payload, ['token: ' . $access]);
        }
    }

    if (is_array($res) && empty($res['http']) && (int) ($res['code'] ?? 0) === 200) {
        @unlink(__DIR__ . '/cache/feed-1.json');
        @unlink(__DIR__ . '/cache/feed-1.json.fail');
        json_out(['ok' => true]);
    }

    json_out(['ok' => false, 'msg' => 'Gửi thất bại'], 502);
}

json_out(['ok' => false, 'msg' => 'Không tìm thấy'], 404);

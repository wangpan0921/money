<?php
declare(strict_types=1);

require_once __DIR__ . '/feishu.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '{}', true);
if (!is_array($payload)) $payload = [];

$allowed = [
    // income 子应用
    'calculate', 'export_image', 'save_local',
    // 主页
    'home_view',
    'home_click_income',
    'home_click_ypwd',
    'home_click_kiro-retry',
    'home_click_video-helper',
    'home_click_floating-clock',
    // kiro-retry 子应用
    'kiro-retry_download',
    'kiro-retry_copy',
    // video-helper 子应用
    'video-helper_download',
    // floating-clock 子应用
    'floating-clock_download',
    // ypwd 子应用
    'ypwd_download',
];
$type = $payload['event_type'] ?? '';
if (!in_array($type, $allowed, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid event_type']);
    exit;
}

// 匿名访客 ID：只接受前端生成的格式（UUID 或 base36 兜底），其余一律丢弃
$vid = $payload['visitor_id'] ?? null;
if (!is_string($vid) || !preg_match('/^[0-9a-z-]{8,40}$/', $vid)) $vid = null;

try {
    // 写入飞书「6.1数据库」
    $fields = [
        '时间'   => time() * 1000,
        '事件'   => $type,
        '访客ID' => $vid,
        '国家'   => clip($payload['country'] ?? null, 64),
        '省份'   => clip($payload['region']  ?? null, 64),
        '城市'   => clip($payload['city']    ?? null, 64),
        '浏览器' => simplify_ua($_SERVER['HTTP_USER_AGENT'] ?? null),
        '来源页' => clip($_SERVER['HTTP_REFERER'] ?? null, 512),
    ];
    try {
        feishu_add_record('income_event', $fields);
    } catch (RuntimeException $e) {
        // 表里还没建「访客ID」列时飞书会报 1254045 FieldNameNotFound，去掉该列再写一次，保证埋点不丢
        $msg = $e->getMessage();
        if ($vid === null || (strpos($msg, 'FieldNameNotFound') === false && strpos($msg, '1254045') === false)) throw $e;
        unset($fields['访客ID']);
        feishu_add_record('income_event', $fields);
    }
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    // 不向前端泄漏细节
    http_response_code(500);
    error_log('[track] ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'server error']);
}

/**
 * 把完整 User-Agent 简化成 "浏览器名 主版本号"，去除指纹信息。
 * 例: "Mozilla/5.0 ... Chrome/120.0.0.0 Safari/537.36" → "Chrome 120"
 */
function simplify_ua(?string $ua): ?string {
    if (!$ua) return null;
    // 顺序敏感：Edge / Opera 的 UA 同时包含 Chrome 关键字，必须先匹配
    $patterns = [
        '/Edg\/(\d+)/'                  => 'Edge',
        '/OPR\/(\d+)/'                  => 'Opera',
        '/Firefox\/(\d+)/'              => 'Firefox',
        '/Chrome\/(\d+)/'               => 'Chrome',
        '/Version\/(\d+)[\d.]* Safari/' => 'Safari',
    ];
    foreach ($patterns as $re => $name) {
        if (preg_match($re, $ua, $m)) {
            return $name . ' ' . $m[1];
        }
    }
    return 'Other';
}

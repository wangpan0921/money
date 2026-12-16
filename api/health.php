<?php
declare(strict_types=1);

// 打点后端自检：只返回布尔值和错误类型，不输出任何凭据。
// 用法：curl https://icey.wang/api/health.php
require_once __DIR__ . '/feishu.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$out = [
    'php'               => PHP_VERSION,
    'curl_ext'          => function_exists('curl_init'),
    'openssl_ext'       => extension_loaded('openssl'),
    'env_app_id_set'    => (string) getenv('FEISHU_APP_ID') !== '',
    'env_app_secret_set'=> (string) getenv('FEISHU_APP_SECRET') !== '',
    'tmp_writable'      => is_writable(sys_get_temp_dir()),
    'feishu_token'      => 'skipped',
];

if ($out['env_app_id_set'] && $out['env_app_secret_set']) {
    try {
        feishu_token();
        $out['feishu_token'] = 'ok';
    } catch (Throwable $e) {
        // 只取错误前缀，避免把响应内容整段带出
        $out['feishu_token'] = 'error: ' . mb_substr($e->getMessage(), 0, 120);
    }
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

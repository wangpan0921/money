<?php
declare(strict_types=1);

/**
 * 飞书多维表格存储（替代原 InfinityFree MySQL）。
 *
 * 凭据只从环境变量读取：FEISHU_APP_ID、FEISHU_APP_SECRET。
 * 云函数在「函数配置 → 环境变量」里填写；本地调试可在启动 php 前 set 环境变量。
 * 多维表格的 app_token / table_id 不是密钥，写在下面，也可用环境变量覆盖。
 */

const FEISHU_BASE = 'https://open.feishu.cn/open-apis';

/** 表定义：app_token 是知识库节点解析出的多维表格 obj_token */
function feishu_table(string $name): array {
    $tables = [
        // 6.1数据库：全站打点事件（原 usage_events）
        'income_event' => [
            'app_token' => getenv('FEISHU_INCOME_APP_TOKEN') ?: 'OxfnbI1o5afERmsCZRvc1pIMnUh',
            'table_id'  => getenv('FEISHU_INCOME_TABLE_ID')  ?: 'tbl15mgk4yPYkm9B',
        ],
    ];
    if (!isset($tables[$name])) throw new InvalidArgumentException("unknown table $name");
    return $tables[$name];
}

function feishu_http(string $method, string $path, $body = null, ?string $token = null): array {
    $headers = ['Content-Type: application/json; charset=utf-8'];
    if ($token !== null) $headers[] = 'Authorization: Bearer ' . $token;
    $payload = $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE);

    if (function_exists('curl_init')) {
        $ch = curl_init(FEISHU_BASE . $path);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 6,
        ];
        if ($payload !== null) $opts[CURLOPT_POSTFIELDS] = $payload;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
    } else {
        // 运行环境没加载 curl 扩展时退回 stream（只依赖 openssl）
        $ctx = stream_context_create(['http' => [
            'method'        => $method,
            'header'        => implode("\r\n", $headers),
            'content'       => $payload ?? '',
            'timeout'       => 6,
            'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents(FEISHU_BASE . $path, false, $ctx);
        $err = $raw === false ? (error_get_last()['message'] ?? 'stream error') : '';
    }
    if ($raw === false) throw new RuntimeException('feishu http: ' . $err);
    $res = json_decode((string) $raw, true);
    if (!is_array($res)) throw new RuntimeException('feishu http: bad json');
    return $res;
}

/** tenant_access_token 有效期约 2 小时，缓存到临时目录（云函数里只有 /tmp 可写） */
function feishu_token(): string {
    $cache = sys_get_temp_dir() . '/money_feishu_token.json';
    if (is_file($cache)) {
        $c = json_decode((string) @file_get_contents($cache), true);
        if (is_array($c) && ($c['exp'] ?? 0) > time() + 60) return (string) $c['token'];
    }
    $appId = getenv('FEISHU_APP_ID');
    $secret = getenv('FEISHU_APP_SECRET');
    if (!$appId || !$secret) throw new RuntimeException('FEISHU_APP_ID / FEISHU_APP_SECRET not set');

    $res = feishu_http('POST', '/auth/v3/tenant_access_token/internal', [
        'app_id'     => $appId,
        'app_secret' => $secret,
    ]);
    if (($res['code'] ?? -1) !== 0) throw new RuntimeException('feishu token: ' . ($res['msg'] ?? ''));
    @file_put_contents($cache, json_encode([
        'token' => $res['tenant_access_token'],
        'exp'   => time() + (int) ($res['expire'] ?? 0),
    ]), LOCK_EX);
    return (string) $res['tenant_access_token'];
}

function feishu_records_path(string $table, string $suffix = ''): string {
    $t = feishu_table($table);
    return sprintf('/bitable/v1/apps/%s/tables/%s/records%s', $t['app_token'], $t['table_id'], $suffix);
}

/** 新增一行。$fields 的键是多维表格里的列名；日期列传毫秒时间戳 */
function feishu_add_record(string $table, array $fields): void {
    $fields = array_filter($fields, fn($v) => $v !== null && $v !== '');
    $res = feishu_http('POST', feishu_records_path($table), ['fields' => $fields], feishu_token());
    if (($res['code'] ?? -1) !== 0) throw new RuntimeException('feishu add: ' . ($res['code'] ?? '') . ' ' . ($res['msg'] ?? ''));
}

function clip(?string $value, int $max): ?string {
    if ($value === null) return null;
    return mb_substr($value, 0, $max);
}

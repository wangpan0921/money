<?php
declare(strict_types=1);

/**
 * PHP 内置服务器（php -S）的路由脚本，只在腾讯云函数里由 scf_bootstrap 使用。
 *
 * php -S 不读 .htaccess，这里补上几件事：
 * - 不对外暴露点开头的文件（.htaccess 等）和入口文件自身；
 * - 目录不带结尾斜杠时 301 补上，否则页面里的相对路径会错；
 * - 不存在的路径直接 404（php -S 默认会回落到根目录 index.html）；
 * - .apk 用正确的 Content-Type 作为附件下发；.sh 以纯文本内联显示。
 * 其余请求 return false，交给 php -S 自己处理静态文件和 .php。
 */

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

if (strpos($path, '..') !== false
    || preg_match('#(^|/)\.#', $path)
    || preg_match('#^/(scf_bootstrap|router\.php)$#', $path)) {
    http_response_code(404);
    exit;
}

$file = __DIR__ . $path;

if (is_dir($file)) {
    if (substr($path, -1) !== '/') {
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        header('Location: ' . $path . '/' . ($qs !== '' ? '?' . $qs : ''), true, 301);
        exit;
    }
    return false;
}

if (!is_file($file)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
    exit;
}

if (substr($file, -4) === '.apk') {
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="' . basename($file) . '"');
    header('Content-Length: ' . (string) filesize($file));
    header('Cache-Control: no-cache');
    readfile($file);
    exit;
}

if (substr($file, -3) === '.sh') {
    // kiro-retry 的「查看 raw」需要浏览器内联显示脚本（原来靠 .htaccess）
    header('Content-Type: text/plain; charset=UTF-8');
    header('Content-Disposition: inline');
    header('Cache-Control: public, max-age=0, must-revalidate');
    readfile($file);
    exit;
}

return false;

<?php
/**
 * 轻量级 GitHub Proxy 加速代理 (PHP 流式版)
 * 支持: Raw 文件、Release 资源、Archive 源码包、Gist 等
 * 环境要求: PHP >= 7.2, 开启 curl 扩展
 */

// ================= 配置区 =================
// 允许代理的域名白名单（防止被恶意用作通用 HTTP 代理）
$ALLOWED_HOSTS = [
    'github.com',
    'https://githubusercontent.com',
    'https://githubusercontent.com',
    'https://github.com',
    'https://github.com',
    'https://github.com',
    'https://githubusercontent.com',
    'https://githubusercontent.com',
];

// 自定义 User-Agent
$USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
// ==========================================

// 1. 提取目标 URL
$requestUri = $_SERVER['REQUEST_URI'];
$scriptName = dirname($_SERVER['SCRIPT_NAME']);
// 兼容子目录部署
if ($scriptName !== '/' && strpos($requestUri, $scriptName) === 0) {
    $path = substr($requestUri, strlen($scriptName));
} else {
    $path = $requestUri;
}
$targetUrl = ltrim($path, '/');

// 2. 如果没有传入 URL，渲染简洁的前端交互页面
if (empty($targetUrl) || $targetUrl === 'index.php') {
    renderFrontPage();
    exit;
}

// 兼容部分客户端把 https:// 压缩成 https:/ 的情况
$targetUrl = preg_replace('/^(https?:)\/([^\/])/', '$1//$2', $targetUrl);
// 如果用户省略了协议头，默认补全 https://
if (!preg_match('/^https?:\/\//i', $targetUrl)) {
    $targetUrl = 'https://' . $targetUrl;
}

// 3. 安全校验：检查 URL 合法性与域名白名单
$parsedUrl = parse_url($targetUrl);
if (!$parsedUrl || empty($parsedUrl['host'])) {
    http_response_code(400);
    exit('Invalid Target URL.');
}

$host = strtolower($parsedUrl['host']);
$isAllowed = false;
foreach ($ALLOWED_HOSTS as $allowed) {
    if ($host === $allowed || substr($host, -strlen('.' . $allowed)) === '.' . $allowed) {
        $isAllowed = true;
        break;
    }
}

if (!$isAllowed) {
    http_response_code(403);
    exit('Forbidden: Host not in whitelist.');
}

// 4. 初始化 cURL 进行流式代理转发
set_time_limit(0); // 取消脚本执行超时，支持大文件下载
if (ob_get_level()) {
    ob_end_clean(); // 关闭 PHP 输出缓冲，实现实时流式传输
}

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $targetUrl);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true); // 自动跟随 GitHub 302 跳转至对象存储
curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
curl_setopt($ch, CURLOPT_USERAGENT, $USER_AGENT);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
curl_setopt($ch, CURLOPT_TIMEOUT, 0);

// 透传部分客户端请求头（支持断点续传 Range、认证 Authorization）
$forwardHeaders = [];
if (!empty($_SERVER['HTTP_RANGE'])) {
    $forwardHeaders[] = 'Range: ' . $_SERVER['HTTP_RANGE'];
}
if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
    $forwardHeaders[] = 'Authorization: ' . $_SERVER['HTTP_AUTHORIZATION'];
}
if (!empty($forwardHeaders)) {
    curl_setopt($ch, CURLOPT_HTTPHEADER, $forwardHeaders);
}

// 处理并转发响应头（因为开启了 FOLLOWLOCATION，只保留最后一次跳转的响应头）
$responseHeaders = [];
curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($curl, $header) use (&$responseHeaders) {
    $len = strlen($header);
    $trimmed = trim($header);

    // 遇到新的 HTTP 状态行，清空之前跳转记录的 Header
    if (stripos($trimmed, 'HTTP/') === 0) {
        $responseHeaders = [$trimmed];
        return $len;
    }

    if (!empty($trimmed)) {
        // 过滤掉由服务器自动控制的传输头，防止分块编码冲突
        $lower = strtolower($trimmed);
        if (
            strpos($lower, 'transfer-encoding:') !== 0 &&
            strpos($lower, 'content-encoding:') !== 0 &&
            strpos($lower, 'connection:') !== 0
        ) {
            $responseHeaders[] = $trimmed;
        }
    }
    return $len;
});

// 流式输出响应体（每收到一块数据直接吐给客户端，不占内存）
$headersSent = false;
curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($curl, $data) use (&$responseHeaders, &$headersSent) {
    if (!$headersSent) {
        foreach ($responseHeaders as $hdr) {
            header($hdr, false);
        }
        // 允许跨域调用
        header('Access-Control-Allow-Origin: *');
        $headersSent = true;
    }
    echo $data;
    flush();
    return strlen($data);
});

curl_exec($ch);

if (curl_errno($ch)) {
    if (!$headersSent) {
        http_response_code(502);
        echo 'Proxy Error: ' . curl_error($ch);
    }
}

curl_close($ch);

// ================= 前端页面模板 =================
function renderFrontPage() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $baseUrl = $protocol . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
    ?>
    <!DOCTYPE html>
    <html lang="zh-CN">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>GitHub Proxy 文件加速</title>
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f4f6f9; color: #333; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
            .card { background: #fff; padding: 2rem; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); width: 90%; max-width: 560px; }
            h2 { margin-top: 0; color: #1f2328; font-size: 1.4rem; }
            .input-group { display: flex; gap: 8px; margin: 1.2rem 0; }
            input { flex: 1; padding: 10px 14px; border: 1px solid #d0d7de; border-radius: 6px; font-size: 14px; outline: none; }
            input:focus { border-color: #0969da; }
            button { background: #2da44e; color: #fff; border: none; padding: 10px 18px; border-radius: 6px; font-weight: 600; cursor: pointer; }
            button:hover { background: #2c974b; }
            .tips { font-size: 13px; color: #656d76; line-height: 1.6; background: #f6f8fa; padding: 12px; border-radius: 6px; }
            code { background: #eaeef2; padding: 2px 5px; border-radius: 4px; font-family: monospace; word-break: break-all; }
        </style>
    </head>
    <body>
        <div class="card">
            <h2>🚀 GitHub 文件下载加速</h2>
            <div class="input-group">
                <input type="text" id="ghUrl" placeholder="粘贴 GitHub 文件 / Release / Raw 链接..." required>
                <button onclick="goProxy()">下载</button>
            </div>
            <div class="tips">
                <strong>命令行直接拼接使用：</strong><br>
                • Raw 文件：<code>wget <?php echo $baseUrl; ?>https://githubusercontent.com...</code><br>
                • Release 源码/安装包：<code>curl -LO <?php echo $baseUrl; ?>https://github.com...</code>
            </div>
        </div>
        <script>
            function goProxy() {
                const url = document.getElementById('ghUrl').value.trim();
                if (!url) return alert('请输入 GitHub 链接');
                window.open('<?php echo $baseUrl; ?>' + url, '_blank');
            }
            document.getElementById('ghUrl').addEventListener('keypress', e => {
                if (e.key === 'Enter') goProxy();
            });
        </script>
    </body>
    </html>
    <?php
}

# github-proxy-php
Github下载加速器PHP版
# 🚀 PHP GitHub Proxy

![PHP Version](https://shields.io)
![License](https://shields.io)
![Lightweight](https://shields.io)

一个轻量级、单文件、支持流式传输的 **GitHub 文件下载加速代理（PHP 版）**。专为国内网络环境优化 GitHub Releases、Raw 文件及源码压缩包的下载体验而设计。完全支持断点续传和Releases 发行版附件（如 .exe、.zip、.dmg、.tar.gz）下载软件多线程。

## ✨ 核心特性

- **极简单文件**：仅需一个 `index.php`，零第三方 Composer 依赖，上传即用。
- **低内存流式转发**：基于 `cURL` 实时回调输出（Streaming），边下边传，下载数 GB 大文件也不会耗尽服务器内存。
- **支持断点续传**：完整透传 `Range` 请求头，支持 IDM、Aria2、迅雷等多线程下载器分片加速。
- **自动跟随跳转**：自动处理 GitHub Releases 的 `302` 重定向（如 `https://githubusercontent.com`）。
- **内置防滥用白名单**：默认仅允许代理 GitHub 官方相关域名，防止服务器沦为开放代理。
- **开箱即用的前端**：直接访问域名提供简洁的链接转换与下载界面。

## 📋 环境要求

- **PHP** >= 7.2
- 开启 **cURL** 扩展（绝大多数 PHP 环境默认开启）
- Web 服务器支持伪静态重写（Nginx / Apache / Caddy）

## 🛠️ 快速部署

### 1. 上传代码
将本仓库的 `index.php` 下载并上传至你的海外服务器网站根目录（如 `/www/wwwroot/ghproxy/`）。

### 2. 配置伪静态（必选）

#### Nginx 配置（推荐）
在站点的 `server` 配置块中添加以下规则：

```nginx
location / {
    # 防止 Nginx 自动将路径中的 https:// 合并为 https:/
    merge_slashes off;
    try_files \$uri uri/ /index.php?query_string;
}

# 强烈建议关闭 FastCGI 缓冲，防止下载大文件时占用服务器磁盘缓存
location ~ \.php\$ {
    fastcgi_buffering off;
    fastcgi_pass unix:/run/php/php-fpm.sock; # 请根据实际 PHP 版本修改路径
    fastcgi_param SCRIPT_FILENAME \(document_root\)fastcgi_script_name;
    include fastcgi_params;
}
```

#### Apache 配置
在 `index.php` 同级目录下新建 `.htaccess` 文件并写入：

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^(.*)\$ index.php [QSA,L]
</IfModule>
```

## 📖 使用方法

假设你的加速域名为 `https://example.com`。

### 方式一：浏览器直接访问
打开 `https://example.com`，在输入框中粘贴 GitHub 链接并点击下载。

### 方式二：URL 直接拼接（推荐用于终端/脚本）
直接在原始 GitHub 链接前加上你的加速域名即可：

```bash
# 1. 加速下载 GitHub Raw 文件
wget https://example.com

# 2. 加速下载 GitHub Release 资产包
curl -LO https://example.com

# 3. 加速下载仓库源码压缩包
wget https://example.com
```

## 🔒 安全配置

打开 `index.php`，你可以根据需要修改顶部的 `$ALLOWED_HOSTS` 白名单数组：

```php
\$ALLOWED_HOSTS = [
    'github.com',
    'githubusercontent.com',
    'https://githubusercontent.com',
    'https://githubusercontent.com',
    'https://github.com',
    'https://githubusercontent.com',
    'https://githubusercontent.com',
];
```

> **提示**：如仅限个人或特定组织使用，建议在代码校验逻辑中进一步限制具体的 `username/repo` 路径，避免公共带宽被恶意刷取。

## ⚠️ 注意事项

- 本项目基于 PHP-FPM 运行，非常适合 **文件下载（Releases / Raw / Archive）** 场景。
- 如需完整的 **`git clone` / `git push`（Git Smart HTTP 协议）** 加速支持，建议直接使用 Nginx `proxy_pass` 反向代理或 Go 语言版本的代理服务。

## 📄 开源协议

本项目基于 [MIT License](LICENSE) 开源。

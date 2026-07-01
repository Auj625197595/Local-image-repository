# Local Image Repository

一个面向个人和小团队的分级存储图床方案。

它的核心思路不是“把所有文件永久堆在服务器上”，而是把服务器当作热存储，把本地 Windows 电脑当作冷备份节点：图片先上传到服务端对外访问，达到清理条件后由桌面客户端完成备份，随后服务端释放空间；当历史文件需要恢复时，又可以从本地一键回传到服务器。

## 项目目的

这个项目主要解决几个很实际的问题：

- 服务器磁盘有限，但图片还会持续增长
- 需要保留原始文件，不希望完全依赖第三方对象存储
- 希望图片链接可以长期稳定使用，同时具备一定的“防直接查看”能力
- 想要一个自己可控、可迁移、低成本的图床系统

所以它最终形成了现在这套方案：

- 服务端负责上传、访问、压缩、去重、访问记录、清理调度
- Electron 客户端负责把待备份文件同步到本地硬盘，并在需要时回传
- CDN 负责对外分发和缓存
- 邮件通知负责提醒哪些文件已经到达备份或清理节点

## 核心特性

- 文件类型白名单控制上传
- 自动压缩图片，限制最大宽度为 `1080px`
- 压缩后仍大于 `5MB` 的文件直接拒绝上传
- 基于内容哈希去重，避免重复存储
- 通过“文件头插入 1 字节”破坏魔数，阻止直接打开链接查看原图
- 访问图片时记录 `last_access_at` 和 `access_count`
- 服务端热存储 + Windows 本地冷备份的分级存储设计
- 定时邮件提醒未备份文件
- 已备份文件可按策略自动清理服务端副本
- 支持从本地备份一键回传并刷新 CDN 缓存

## 架构说明

仓库当前分为两个主要部分：

- `thinkphp6/`：服务端，基于 ThinkPHP 6
- `electron/`：Windows 桌面备份客户端

整体链路如下：

1. 用户上传图片到服务端
2. 服务端执行类型校验、压缩、去重、文件头混淆、数据库入库
3. 图片通过 Nginx + CDN 对外提供访问
4. 网页端通过 JS SDK 拉取二进制数据，并去掉前缀字节后再显示
5. 定时任务扫描未备份或已满足清理条件的文件
6. Electron 客户端拉取待备份文件到本地硬盘，保持与服务端完全一致的相对路径
7. 服务端确认备份完成后，可按策略删除热存储文件
8. 需要恢复时，Electron 客户端将本地文件重新回传到服务端

## 仓库结构

```text
.
├─ thinkphp6/              服务端
│  ├─ app/                 控制器、命令、服务层
│  ├─ config/              数据库、图床、邮件、CDN 等配置
│  ├─ deploy/              Nginx 与 crontab 示例
│  ├─ public/              Web 入口与静态资源
│  ├─ sql/                 数据表初始化脚本
│  └─ SETUP.md             服务端补充部署说明
├─ electron/               Windows 备份客户端
├─ plan.md                 项目设计说明
└─ readme.md               仓库首页说明
```

## 技术选型

- 服务端：PHP 8.1+、ThinkPHP 6
- Web 服务：Nginx
- 数据库：MySQL
- 图片处理：Imagick 优先，未安装时可降级 GD
- 邮件发送：PHPMailer + SMTP
- 桌面客户端：Electron
- 缓存分发：CDN

## 部署说明

下面是一套适合开源使用者快速上手的最小部署流程。

### 1. 准备运行环境

服务端建议使用以下环境：

- PHP `8.1+`
- MySQL `5.7+` 或 `8.x`
- Nginx
- Composer
- PHP 扩展：`pdo_mysql`、`mbstring`、`fileinfo`
- 可选但推荐：`imagick`

### 2. 部署服务端

进入服务端目录并安装依赖：

```bash
cd thinkphp6
composer install
```

然后准备数据库，并导入表结构：

```bash
mysql -u root -p imagebed < sql/files.sql
```

### 3. 配置数据库

项目使用 ThinkPHP 的 `.env` 方式读取数据库配置。可以在 `thinkphp6/` 下创建或修改 `.env`：

```ini
[DATABASE]
TYPE     = mysql
HOSTNAME = 127.0.0.1
DATABASE = imagebed
USERNAME = root
PASSWORD = your-password
HOSTPORT = 3306
CHARSET  = utf8mb4
PREFIX   = t_
```

### 4. 配置图床核心参数

核心配置文件位于 [config/imagebed.php](/E:/code/Local-image-repository/thinkphp6/config/imagebed.php:1)。

至少需要确认以下参数：

- `api_token`：备份客户端与回传接口使用的鉴权令牌
- `storage_root`：实际存储目录，默认是 `thinkphp6/storage`
- `cdn_base_url`：CDN 域名或外部访问前缀
- `use_cdn`：是否返回 CDN 地址
- `pending_days`：多久后开始提醒“尚未备份”
- `delete_after_days`：备份完成后，服务端副本多久可以清理
- `cleanup_basis`：按创建时间还是最后访问时间判断

这些配置支持通过环境变量覆盖，适合生产环境部署。

### 5. 配置 Nginx

下面是一份可直接改域名和 PHP-FPM 路径后使用的示例配置：

```nginx
server {
    listen       80;
    server_name  img.example.com;
    root         /var/www/imagebed/public;
    index        index.php;

    client_max_body_size 12m;

    location /static/ {
        add_header Access-Control-Allow-Origin *;
        expires 7d;
        try_files $uri =404;
    }

    location ~ ^/(favicon\.ico|robots\.txt)$ {
        try_files $uri =404;
    }

    location / {
        add_header Access-Control-Allow-Origin * always;
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass   unix:/var/run/php/php8.1-fpm.sock;
        fastcgi_index  index.php;
        fastcgi_param  SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include        fastcgi_params;
        fastcgi_read_timeout 60s;
    }

    location ~ /\.(ht|git|env) {
        deny all;
    }
}
```

使用时重点确认：

- `root` 指向 `thinkphp6/public`
- 所有图片访问最终走 `index.php`，以便记录访问时间
- 需要开启 CORS，保证网页端 JS SDK 能够读取图片二进制数据
- 需要把上传体积上限调大一些，例如 `12m`
- `fastcgi_pass` 要替换成你自己服务器上的 PHP-FPM 地址

### 6. 配置定时任务

当前内置了两类核心任务：

- `imagebed:notify-unbacked`：提醒达到阈值但尚未备份的文件
- `imagebed:cleanup`：清理已备份并超过宽限期的服务端文件

推荐直接配置为：

```bash
# 每天 03:00 提醒到达阈值但尚未备份的文件
0  3 * * * cd /var/www/imagebed && php think imagebed:notify-unbacked >> runtime/log/cron.log 2>&1

# 每天 04:00 清理已备份且超过宽限期的服务端文件
0  4 * * * cd /var/www/imagebed && php think imagebed:cleanup >> runtime/log/cron.log 2>&1

# 可选：每小时回填 CDN 访问日志
# 7 * * * * cd /var/www/imagebed && php think imagebed:cdn-backfill --log=runtime/cdn-$(date +\%Y\%m\%d).log >> runtime/log/cron.log 2>&1
```

### 7. 运行 Electron 客户端

客户端用于本地冷备份与一键回传：

```bash
cd electron
npm install
npm start
```

客户端首次使用时，需要填写：

- API 地址
- API Token
- 本地备份根目录

之后它会按服务端返回的 `rel_path` 原样落盘，保证服务端和本地路径一致。

## 发件邮箱如何配置

邮件发送底层通过 `PHPMailer` 使用标准 SMTP 发信，服务端支持直接在图床配置里开启。

需要配置的字段有：

- `mail.enabled`：是否启用邮件发送
- `mail.host`：SMTP 服务器地址
- `mail.port`：SMTP 端口
- `mail.encryption`：加密方式，支持 `ssl`、`tls` 或空字符串
- `mail.username`：SMTP 登录账号
- `mail.password`：SMTP 登录密码或授权码
- `mail.from`：发件人邮箱
- `mail.from_name`：发件人名称
- `mail.to`：收件人邮箱，多个地址用英文逗号分隔
- `mail.timeout`：连接超时时间

如果你倾向于直接改 PHP 配置文件，可以在 `thinkphp6/config/imagebed.php` 中把 `mail` 段改成类似这样：

```php
'mail' => [
    'enabled'    => true,
    'host'       => 'smtp.qq.com',
    'port'       => 465,
    'encryption' => 'ssl',
    'username'   => 'your-account@qq.com',
    'password'   => 'your-smtp-auth-code',
    'from'       => 'your-account@qq.com',
    'from_name'  => 'Local Image Repository',
    'to'         => 'your-account@qq.com,ops@example.com',
    'timeout'    => 15,
],
```

更推荐的方式是通过环境变量配置，例如：

```ini
[IMAGEBED]
mail_enabled = true
mail_host = smtp.qq.com
mail_port = 465
mail_encryption = ssl
mail_username = your-account@qq.com
mail_password = your-smtp-auth-code
mail_from = your-account@qq.com
mail_from_name = Local Image Repository
mail_to = your-account@qq.com,ops@example.com
mail_timeout = 15
```

如果你使用的是 QQ 邮箱、163 邮箱、企业邮箱或 Google Workspace，通常都需要开启 SMTP，并使用授权码而不是登录密码。

当邮件未启用或发送失败时，程序会降级写入日志，不会阻塞清理流程。

## 访问与显示机制

这个项目有一个比较特别的设计：服务端保存图片时，会在文件开头插入一个前缀字节，破坏原始文件头。这样图片链接即使被直接打开，浏览器也无法正常识别格式。

前端如果要正常显示图片，需要使用 JS SDK 或自行执行等价逻辑：

1. `fetch` 获取图片二进制内容
2. 去掉前缀字节
3. 重新构造成 `Blob`
4. 用 `URL.createObjectURL()` 提供给 `<img>` 显示

这不是加密，而是一种轻量级混淆方案，目标是阻止“直接贴链接就能看图”的使用方式。

## 适用场景

- 自用图床
- 小团队内容仓库
- 需要低成本长期保留图片的站点
- 不希望完全依赖云对象存储的个人项目

## 补充文档

- 服务端说明：[thinkphp6/SETUP.md](/E:/code/Local-image-repository/thinkphp6/SETUP.md:1)
- 服务端部署示例：[thinkphp6/deploy/nginx.conf](/E:/code/Local-image-repository/thinkphp6/deploy/nginx.conf:1)
- 定时任务示例：[thinkphp6/deploy/crontab.txt](/E:/code/Local-image-repository/thinkphp6/deploy/crontab.txt:1)
- 客户端说明：[electron/README.md](/E:/code/Local-image-repository/electron/README.md:1)
- 设计草案：[plan.md](/E:/code/Local-image-repository/plan.md:1)

## 开源说明

这个项目更偏向“可自托管、可扩展、围绕个人工作流设计”的图床方案，而不是通用 SaaS 产品。开源它的目的，是把这套思路和可运行实现沉淀下来，方便继续迭代，也方便有类似需求的人直接复用。

# 图床 · 服务端（ThinkPHP6）

本地化分级存储图床的服务端。服务器做热存储，Windows 硬盘（Electron 客户端）做冷备份，
网页通过 JS SDK 加载图片。

## 功能

- 上传：类型白名单 + 自动压缩（宽 ≤ 1080，压缩后 > 5MB 拒绝）+ **MD5 去重**
- **反直链**：保存时在开头塞 1 字节破坏魔数，直接打开链接 = 裂图；JS SDK `slice(1)` 还原
- 访问：伪静态路由 `GET /<rel_path>`，回源时更新 `last_access_at` / `access_count`
- 文件状态：`active`（可用）/ `deleted`（已从服务器删除，可回传复活）；是否已备份看 `backup_at` 字段
- 定时清理 + 清理前邮件通知
- 备份/回传 API（Token 鉴权）

## 部署步骤

1. **依赖**
   ```bash
   composer install
   ```
   - 建议安装 PHP 的 `imagick` 扩展（压缩质量优于 GD）；无则自动降级 GD。
   - 邮件依赖 `phpmailer/phpmailer`（已加入 composer.json），未安装时邮件降级为日志。

2. **配置** `.env`（复制 `.example.env` 改）
   ```ini
   [DATABASE]
   TYPE     = mysql
   HOSTNAME = 127.0.0.1
   DATABASE = imagebed
   USERNAME = root
   PASSWORD = yourpass
   HOSTPORT = 3306
   CHARSET  = utf8mb4
   PREFIX   = t_
   ```

3. **图床专属配置** `config/imagebed.php` 也可用环境变量覆盖（见文件内注释），关键项：
   - `api_token`：备份/回传接口的 Token（务必改）
   - `cdn_base_url` + `use_cdn`：对外访问的 CDN 域名
   - `pending_days` / `delete_after_days` / `cleanup_basis`：清理策略
   - `mail.*`：清理通知邮件
   - `purge.*`：回传后刷新 CDN

4. **建表**
   ```bash
   mysql -u root -p imagebed < sql/files.sql
   ```

5. **Nginx** 参考 `deploy/nginx.conf`：
   - root 指向 `public/`
   - 伪静态 `try_files $uri $uri/ /index.php?$query_string;`
   - 图片文件存在 `public` 之外的 `storage/`，**强制走 PHP** 以记录访问时间

6. **存储目录**：默认 `thinkphp6/storage/`（见 `config/imagebed.php` 的 `storage_root`），确保 PHP 进程可读写。

## 接口

| 方法 路径 | 鉴权 | 说明 |
|---|---|---|
| `POST /api/upload`（字段 `file`） | 公开 | 上传，返回 CDN 链接（命中去重返回旧链接） |
| `GET /<rel_path>` | 公开 | 访问图片（破坏魔数后），回源更新访问统计 |
| `GET /api/backup/list` | Token | 拉取待备份列表（`status=active` 且 `backup_at` 为空） |
| `POST /api/backup/done` | Token | 上报已备份（带 hash 校验） |
| `POST /api/restore`（字段 `file` + `rel_path`） | Token | 一键回传 + purge CDN |

Token 通过请求头 `X-Api-Token` 传递。

## 定时任务

见 `deploy/crontab.txt`：
```bash
php think imagebed:notify-unbacked  # 提醒尚未备份且到期的文件（发邮件，不改状态）
php think imagebed:cleanup           # 清理已备份且超期 + purge CDN
php think imagebed:cdn-backfill --log=xxx.log  # 可选：CDN 日志回填
```

## JS SDK

网页引入 `public/static/imagebed-sdk.js`：
```html
<script src="/static/imagebed-sdk.js"></script>
<script>
  const url = await ImageBed.loadImage('https://cdn.example.com/2026/07/01/xxxx.jpg', {type:'image/jpeg'});
  document.querySelector('img').src = url;
  // 不用时：ImageBed.release(url);
</script>
```

> 服务端 + CDN 必须返回 `Access-Control-Allow-Origin`，否则跨域读不到 blob。

## 关于"记录访问时间"与 CDN 缓存的矛盾

CDN 缓存 3 天，期间命中边缘节点不回源，DB 访问时间不会更新。
本实现采用「回源时才更新」的近似（plan.md 4.2 方案二），对"30 天没动就清理"的判断误差可接受。
若需精确统计，用 `imagebed:cdn-backfill` 解析 CDN 日志回填（需按厂商格式适配 `parseLine`）。

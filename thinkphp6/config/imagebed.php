<?php
// +----------------------------------------------------------------------
// | 图床配置
// +----------------------------------------------------------------------

return [

    // ===== 鉴权 =====
    // 备份 / 回传 / 清理统计等敏感接口必须带这个 Token（请求头 X-Api-Token）
    'api_token'        => env('imagebed.api_token', 'please-change-this-token'),

    // ===== 上传规则 =====
    // 允许的扩展名白名单（小写）
    'allowed_exts'     => ['jpg', 'jpeg', 'png', 'gif', 'webp'],

    // 对应的 MIME（用于响应头 / blob 还原）
    'ext_mime'         => [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ],

    // 压缩后宽度上限（px），超过会等比缩放
    'max_width'        => 1080,

    // 压缩后仍超过该体积则拒绝上传（字节），默认 5MB
    'max_size'         => 5 * 1024 * 1024,

    // ===== 反直链：开头塞字节破坏魔数 =====
    // 破坏策略版本号，方便以后升级（JS SDK 需读取对齐）
    'obfuscate_version' => 1,
    // 开头塞的字节数（JS SDK 切掉等量字节）
    'prefix_bytes'      => 1,
    // 塞的具体字节
    'prefix_byte'       => "\x00",

    // ===== 存储 =====
    // 文件物理根目录（放到 public 之外，强制走 PHP 路由以记录访问时间）
    'storage_root'     => app()->getRootPath() . 'storage',

    // ===== CDN =====
    // 对外访问的 URL 前缀（拼接 rel_path），上传成功后返回用它拼的链接
    'cdn_base_url'     => env('imagebed.cdn_base_url', ''),
    // 是否用 CDN 域名拼返回链接；为 false 时用当前站点域名
    'use_cdn'          => env('imagebed.use_cdn', false),

    // ===== 清理 / 备份 =====
    // 创建满 N 天且仍未备份 → 发提醒邮件（notify-unbacked）
    'pending_days'     => (int) env('imagebed.pending_days', 30),
    // 已备份满 N 天后清理服务器文件（cleanup，状态置 deleted）
    'delete_after_days'=> (int) env('imagebed.delete_after_days', 7),
    // 提醒判定依据：created = 按创建时间；accessed = 按最后访问时间
    'cleanup_basis'    => env('imagebed.cleanup_basis', 'created'),

    // ===== 通知（清理前提醒）— 标准 SMTP 邮件 =====
    'mail' => [
        'enabled'    => env('imagebed.mail_enabled', false),
        // SMTP 服务器
        'host'       => env('imagebed.mail_host', 'smtp.example.com'),
        'port'       => (int) env('imagebed.mail_port', 465),
        // 加密方式：ssl / tls / ''（不加密）
        'encryption' => strtolower((string) env('imagebed.mail_encryption', 'ssl')),
        // 认证账号
        'username'   => env('imagebed.mail_username', ''),
        'password'   => env('imagebed.mail_password', ''),
        // 发件人
        'from'       => env('imagebed.mail_from', ''),
        'from_name'  => env('imagebed.mail_from_name', '图床通知'),
        // 收件人（多个用英文逗号分隔）
        'to'         => env('imagebed.mail_to', ''),
        'timeout'    => (int) env('imagebed.mail_timeout', 15),
    ],

    // ===== CDN purge（回传后刷新缓存）=====
    // purge 接口需按所选 CDN 服务商实现，这里只给占位
    'purge' => [
        'enabled' => env('imagebed.purge_enabled', false),
        'url'     => env('imagebed.purge_url', ''),
        'token'   => env('imagebed.purge_token', ''),
    ],
];

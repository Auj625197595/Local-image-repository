<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Config;

/**
 * CDN 相关：拼接访问链接、purge 缓存。
 *
 * 具体 purge 接口取决于 CDN 服务商（待定），这里给一个通用实现：
 * POST 到配置的 purge_url，带上 token 与待刷新的 URL 列表。
 * 接入实际厂商时改写 purgeUrls() 内部即可。
 */
class Cdn
{
    private array $cfg;

    public function __construct()
    {
        $this->cfg = Config::get('imagebed', []);
    }

    /**
     * 拼接对外访问链接
     */
    public function urlOf(string $relPath): string
    {
        $relPath = ltrim($relPath, '/');
        if (!empty($this->cfg['use_cdn']) && !empty($this->cfg['cdn_base_url'])) {
            return rtrim((string) $this->cfg['cdn_base_url'], '/') . '/' . $relPath;
        }
        // 退化用当前站点域名
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . '/' . $relPath;
    }

    /**
     * 回传 / 删除后刷新 CDN 缓存
     * @param string[] $urls
     */
    public function purgeUrls(array $urls): bool
    {
        $purge = $this->cfg['purge'] ?? [];
        if (empty($purge['enabled']) || empty($purge['url']) || !$urls) {
            return false;
        }

        try {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => (string) $purge['url'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_POST           => true,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'X-Purge-Token: ' . (string) ($purge['token'] ?? ''),
                ],
                CURLOPT_POSTFIELDS     => json_encode(['urls' => array_values($urls)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ]);
            curl_exec($ch);
            $err = curl_error($ch);
            curl_close($ch);
            if ($err) {
                \think\facade\Log::warning('[Cdn] purge 失败：' . $err);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            \think\facade\Log::warning('[Cdn] purge 异常：' . $e->getMessage());
            return false;
        }
    }

    /**
     * 按 rel_path 批量 purge
     */
    public function purgeRelPaths(array $relPaths): bool
    {
        $urls = array_map(fn ($p) => $this->urlOf($p), $relPaths);
        return $this->purgeUrls($urls);
    }
}

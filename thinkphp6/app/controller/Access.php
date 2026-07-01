<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;
use app\model\File as FileModel;
use app\service\Storage;
use think\facade\Db;

/**
 * 伪静态访问：GET /<rel_path>
 * 回源时更新 last_access_at / access_count，然后吐出「破坏魔数后」的字节。
 *
 * 直接在浏览器打开链接 → 魔数错误 → 裂图（反直链）。
 * JS SDK 拿到 blob 后 slice 切掉首字节还原显示。
 */
class Access extends BaseController
{
    public function show($relPath = '')
    {
        $relPath = ltrim((string) $relPath, '/');

        // 只允许看上去像图片路径的请求
        if ($relPath === '' || !preg_match('#\.(jpg|jpeg|png|gif|webp)$#i', $relPath)) {
            return json_err('Not Found', 1, 404);
        }

        $file = FileModel::where('rel_path', $relPath)
            ->where('status', FileModel::STATUS_ACTIVE)
            ->find();

        $storage = new Storage();
        if (!$file || !$storage->exists($relPath)) {
            return json_err('Not Found', 1, 404);
        }

        // 回源时更新访问统计（CDN 命中边缘节点时不会到这里，属近似）
        Db::name('files')->where('id', $file->id)->update([
            'last_access_at' => date('Y-m-d H:i:s'),
            'access_count'   => Db::raw('access_count + 1'),
        ]);

        // 吐出破坏魔数后的字节
        $data = $storage->readRaw($relPath);
        $mime = $file->mime_type ?: 'application/octet-stream';

        return response($data, 200, [
            'Content-Type'                 => $mime,
            'Content-Length'               => (string) strlen($data),
            'Cache-Control'                => 'public, max-age=259200', // 3 天
            'Access-Control-Allow-Origin'  => '*',
            'Access-Control-Expose-Headers'=> 'X-ImageBed-Obfuscate',
            'X-ImageBed-Obfuscate'         => (string) (config('imagebed.prefix_bytes') ?? 1),
        ]);
    }
}

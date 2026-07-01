<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;
use app\model\File as FileModel;
use app\service\Cdn;
use app\service\ImageProcessor;
use app\service\Storage;

/**
 * 一键回传：从硬盘把文件上传回服务器
 *
 * 协议：客户端直传「原样字节」（本地即按破坏魔数后的版本存储，上传/下载都不做加解密）。
 * 服务端仅在内存里切掉首字节算 hash 做校验，落盘时直接写回原样字节（writeRaw）。
 * 路由层用 ApiToken 中间件强制鉴权。
 */
class Restore extends BaseController
{
    public function index()
    {
        $file    = $this->request->file('file');
        $relPath = ltrim((string) $this->request->param('rel_path', ''), '/');

        if (!$file) {
            return json_err('未收到回传文件（字段名应为 file）');
        }
        if ($relPath === '') {
            return json_err('缺少 rel_path');
        }

        $row = FileModel::findByRelPath($relPath);
        if (!$row) {
            return json_err('数据库中无该路径记录，无法回传', 1, 404);
        }

        // 客户端送来的是「原样字节」（已破坏魔数）；仅切首字节用于 hash 校验
        $obf   = (string) file_get_contents($file->getPathname());
        $clean = (new ImageProcessor())->deobfuscate($obf);
        $hash  = md5($clean);
        if (strcasecmp($hash, $row->hash) !== 0) {
            return json_err('回传内容 hash 与数据库不一致，已拒绝', 2);
        }

        // 字节已是破坏后版本，直接落盘（不再二次处理）
        (new Storage())->writeRaw($relPath, $obf);

        // 复活：状态回到 active、清掉删除标记
        $row->save([
            'status'     => FileModel::STATUS_ACTIVE,
            'deleted_at' => null,
            'notified'   => 0,
        ]);

        // 回传后 purge CDN（避免缓存着旧的 404 / 旧内容）
        $cdn = new Cdn();
        $cdn->purgeRelPaths([$relPath]);

        return json_ok([
            'id'       => $row->id,
            'rel_path' => $relPath,
            'url'      => $cdn->urlOf($relPath),
            'status'   => FileModel::STATUS_ACTIVE,
        ], '回传成功');
    }
}

<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;
use app\model\File as FileModel;

/**
 * 备份相关：待备份列表、上报已备份
 * 路由层用 ApiToken 中间件强制鉴权。
 */
class Backup extends BaseController
{
    /**
     * GET /api/backup/list
     * 客户端拉取待备份文件列表：status=active 且尚未备份（backup_at 为空）
     */
    public function list()
    {
        $limit = (int) $this->request->param('limit', 500);
        $limit = max(1, min($limit, 2000));

        $rows = FileModel::where('status', FileModel::STATUS_ACTIVE)
            ->whereNull('backup_at')
            ->order('created_at', 'asc')
            ->limit($limit)
            ->field('id,rel_path,original_name,hash,mime_type,size,width,height,created_at')
            ->select();

        return json_ok([
            'count' => $rows->count(),
            'items' => $rows->toArray(),
        ]);
    }

    /**
     * POST /api/backup/done
     * 客户端下载完成 + 校验 hash 后上报。写入 backup_at 即代表备份成功。
     */
    public function done()
    {
        $relPath = (string) $this->request->param('rel_path', '');
        $hash    = (string) $this->request->param('hash', '');
        $drive   = (string) $this->request->param('backup_drive', '');
        $bpath   = (string) $this->request->param('backup_path', '');

        if ($relPath === '') {
            return json_err('缺少 rel_path');
        }

        $file = FileModel::findByRelPath($relPath);
        if (!$file) {
            return json_err('文件不存在', 1, 404);
        }

        // hash 校验（客户端对干净内容算的 MD5）
        if ($hash !== '' && strcasecmp($hash, $file->hash) !== 0) {
            return json_err('hash 校验失败，备份内容不一致', 2);
        }

        if ($file->status === FileModel::STATUS_DELETED) {
            return json_err('服务器已删除该文件，无法标记', 3);
        }

        $file->save([
            'backup_at'    => date('Y-m-d H:i:s'),
            'backup_drive' => $drive,
            'backup_path'  => $bpath,
        ]);

        return json_ok(['id' => $file->id, 'rel_path' => $file->rel_path, 'backup_at' => $file->backup_at], '已标记备份');
    }
}

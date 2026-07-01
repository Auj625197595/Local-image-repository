<?php
declare(strict_types=1);

namespace app\command;

use app\model\File as FileModel;
use app\service\Cdn;
use app\service\Storage;
use think\console\Command;
use think\console\Input;
use think\console\Output;

/**
 * 每天跑：删除已备份且超宽限期的文件 → 状态置 deleted + purge CDN
 * 判定：status=active 且 backup_at 非空且早于宽限期。
 *
 *   php think imagebed:cleanup
 */
class CleanupBackedUp extends Command
{
    protected function configure()
    {
        $this->setName('imagebed:cleanup')
            ->setDescription('清理已备份且超宽限期的文件，从服务器删除并刷新 CDN');
    }

    protected function execute(Input $input, Output $output)
    {
        $cfg      = config('imagebed');
        $grace    = (int) ($cfg['delete_after_days'] ?? 7);
        $cutoff   = date('Y-m-d H:i:s', strtotime("-{$grace} days"));
        $storage  = new Storage();

        $rows = FileModel::where('status', FileModel::STATUS_ACTIVE)
            ->whereNotNull('backup_at')
            ->where('backup_at', '<', $cutoff)
            ->field('id,rel_path')
            ->select()
            ->toArray();

        if (!$rows) {
            $output->writeln('<info>[cleanup] 暂无可清理的文件。</info>');
            return;
        }

        $deleted  = 0;
        $purgeList = [];
        foreach ($rows as $r) {
            if ($storage->delete($r['rel_path'])) {
                $deleted++;
                $purgeList[] = $r['rel_path'];
            }
        }

        $ids = array_column($rows, 'id');
        FileModel::whereIn('id', $ids)->update([
            'status'     => FileModel::STATUS_DELETED,
            'deleted_at' => date('Y-m-d H:i:s'),
        ]);

        // 删除后 purge CDN（CDN 可能缓存着旧内容）
        if ($purgeList) {
            (new Cdn())->purgeRelPaths($purgeList);
        }

        $output->writeln(sprintf('<info>[cleanup] 已清理 %d 个文件，状态置 deleted。</info>', $deleted));
    }
}

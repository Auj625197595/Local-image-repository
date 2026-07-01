<?php
declare(strict_types=1);

namespace app\command;

use app\model\File as FileModel;
use app\service\Mailer;
use think\console\Command;
use think\console\Input;
use think\console\Output;

/**
 * 每天跑：扫描「到达阈值但尚未备份」的文件，发邮件提醒尽快用客户端备份。
 * 只发通知、不改状态（是否备份只看 backup_at）。
 *
 *   php think imagebed:notify-unbacked
 */
class NotifyUnbacked extends Command
{
    protected function configure()
    {
        $this->setName('imagebed:notify-unbacked')
            ->setDescription('提醒尚未备份且到达阈值的文件，发送邮件通知');
    }

    protected function execute(Input $input, Output $output)
    {
        $cfg     = config('imagebed');
        $days    = (int) ($cfg['pending_days'] ?? 30);
        $basis   = ($cfg['cleanup_basis'] ?? 'created') === 'accessed' ? 'last_access_at' : 'created_at';
        $cutoff  = date('Y-m-d H:i:s', strtotime("-{$days} days"));

        // active、尚未备份（backup_at 为空）、到达阈值、且还没通知过
        $rows = FileModel::where('status', FileModel::STATUS_ACTIVE)
            ->whereNull('backup_at')
            ->where('notified', 0)
            ->where($basis, '<', $cutoff)
            ->whereNotNull($basis)
            ->field('id,rel_path,original_name,created_at,last_access_at')
            ->select()
            ->toArray();

        if (!$rows) {
            $output->writeln('<info>[notify-unbacked] 暂无需要提醒的未备份文件。</info>');
            return;
        }

        // 发邮件（失败不影响后续），发送成功才置 notified，避免天天重复提醒
        $mail = new Mailer();
        if ($mail->enabled()) {
            $ok = $mail->sendUnbackedNotice($rows);
            if ($ok) {
                FileModel::whereIn('id', array_column($rows, 'id'))->update(['notified' => 1]);
            }
            $output->writeln($ok ? '<info>已发送未备份提醒邮件。</info>' : '<comment>邮件发送失败/降级，见日志。</comment>');
        } else {
            $output->writeln('<comment>邮件未启用，跳过通知。</comment>');
        }

        $output->writeln(sprintf('<info>[notify-unbacked] 命中 %d 个未备份文件（依据 %s，阈值 %d 天）。</info>', count($rows), $basis, $days));
    }
}

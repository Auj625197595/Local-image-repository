<?php
// +----------------------------------------------------------------------
// | 命令行注册
// +----------------------------------------------------------------------
return [
    'imagebed:notify-unbacked' => \app\command\NotifyUnbacked::class,
    'imagebed:cleanup'         => \app\command\CleanupBackedUp::class,
    'imagebed:cdn-backfill'    => \app\command\CdnLogBackfill::class,
];

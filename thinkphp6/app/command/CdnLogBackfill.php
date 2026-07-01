<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

/**
 * 可选：解析 CDN 访问日志，批量回填 last_access_at / access_count。
 *
 *   php think imagebed:cdn-backfill --log=/path/to/cdn.log
 *
 * 由于 CDN 服务商未定，日志格式各异，这里实现一个通用解析：
 * 每行用空白分隔，期望至少包含 [时间, 路径] 两个字段，第三列（可选）= 命中次数。
 * 接入实际厂商时，改写 parseLine() 即可。
 */
class CdnLogBackfill extends Command
{
    protected function configure()
    {
        $this->setName('imagebed:cdn-backfill')
            ->addOption('log', null, Option::VALUE_REQUIRED, 'CDN 日志文件路径')
            ->setDescription('解析 CDN 日志回填访问时间/次数（需按厂商格式调整 parseLine）');
    }

    protected function execute(Input $input, Output $output)
    {
        $log = (string) $input->getOption('log');
        if ($log === '' || !is_file($log)) {
            $output->writeln('<error>请通过 --log 指定有效的 CDN 日志文件。</error>');
            return;
        }

        // path => [max_ts => ..., hits => n]
        $agg = [];
        $fh  = @fopen($log, 'r');
        if (!$fh) {
            $output->writeln('<error>无法打开日志文件。</error>');
            return;
        }

        $valid = 0;
        while (($line = fgets($fh)) !== false) {
            $parsed = $this->parseLine((string) $line);
            if (!$parsed) {
                continue;
            }
            [$ts, $path, $hits] = $parsed;
            if (!isset($agg[$path])) {
                $agg[$path] = ['ts' => $ts, 'hits' => 0];
            }
            if ($ts > $agg[$path]['ts']) {
                $agg[$path]['ts'] = $ts;
            }
            $agg[$path]['hits'] += $hits;
            $valid++;
        }
        fclose($fh);

        if (!$agg) {
            $output->writeln('<info>[cdn-backfill] 日志中未解析到有效记录。</info>');
            return;
        }

        $updated = 0;
        foreach ($agg as $path => $info) {
            $rel = $this->toRelPath($path);
            $ok = Db::name('files')->where('rel_path', $rel)->update([
                'last_access_at' => date('Y-m-d H:i:s', (int) $info['ts']),
                'access_count'   => Db::raw('access_count + ' . (int) $info['hits']),
            ]);
            if ($ok) {
                $updated++;
            }
        }

        $output->writeln(sprintf('<info>[cdn-backfill] 解析 %d 行，回填 %d 个文件。</info>', $valid, $updated));
    }

    /**
     * 解析一行：返回 [timestamp, path, hits] 或 null。
     * 默认按空白分隔，期望 [time(或可解析日期), path, hits?]。
     * 接入实际 CDN 时改写本方法以适配厂商日志格式。
     */
    protected function parseLine(string $line): ?array
    {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            return null;
        }
        $parts = preg_split('/\s+/', $line);
        if (count($parts) < 2) {
            return null;
        }

        // 时间字段：优先当 unix 时间戳，否则 strtotime
        $timeField = $parts[0];
        if (ctype_digit($timeField)) {
            $ts = (int) $timeField;
        } else {
            $ts = strtotime($timeField);
            if ($ts === false) {
                return null;
            }
        }
        $path = $parts[1];
        $hits = isset($parts[2]) && ctype_digit($parts[2]) ? (int) $parts[2] : 1;
        return [$ts, $path, $hits];
    }

    /**
     * URL/路径 → rel_path：去掉域名前缀与开头的 /
     */
    protected function toRelPath(string $url): string
    {
        if (strpos($url, '://') !== false) {
            $url = parse_url($url, PHP_URL_PATH) ?: $url;
        }
        return ltrim((string) $url, '/');
    }
}

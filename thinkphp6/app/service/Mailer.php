<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Config;
use think\facade\Log;

/**
 * 清理通知邮件
 * 通过 SMTP 发送通知，不抛异常——清理流程不应被通知故障阻断。
 * 使用 PHP 内置的 socket 直接与 SMTP 服务器通信，无需第三方依赖。
 */
class Mailer
{
    private array $cfg;

    public function __construct()
    {
        $this->cfg = Config::get('imagebed.mail', []);
    }

    public function enabled(): bool
    {
        return !empty($this->cfg['enabled'])
            && !empty($this->cfg['host'])
            && !empty($this->cfg['username'])
            && !empty($this->cfg['to']);
    }

    /**
     * 发送「尚未备份」提醒
     * @param array $rows [['rel_path'=>..., 'original_name'=>..., 'created_at'=>...], ...]
     */
    public function sendUnbackedNotice(array $rows): bool
    {
        if (!$this->enabled()) {
            return false;
        }

        $count = count($rows);
        $list  = '';
        foreach (array_slice($rows, 0, 200) as $r) {
            $list .= sprintf("- %s  （%s）\n", $r['rel_path'] ?? '', $r['original_name'] ?? '');
        }
        if ($count > 200) {
            $list .= "...（其余 " . ($count - 200) . " 条略）\n";
        }

        $subject = sprintf('【图床备份提醒】%d 个文件尚未备份，请尽快用客户端拉取', $count);
        $body    = sprintf(
            "以下文件已到达阈值但尚未备份。\n请用客户端尽快拉取备份，已备份的文件超过清理宽限期后会从服务器删除。\n\n%s\n\n—— 图床自动通知",
            $list
        );

        return $this->send($subject, $body);
    }

    /**
     * 通过 SMTP 发送通知邮件。
     */
    public function send(string $subject, string $body): bool
    {
        if (!$this->enabled()) {
            return false;
        }

        $mail = new PHPMailer(true);
        try {
            $host       = (string) $this->cfg['host'];
            $port       = (int) ($this->cfg['port'] ?? 465);
            $encryption = strtolower((string) ($this->cfg['encryption'] ?? 'ssl'));
            $username   = (string) $this->cfg['username'];
            $password   = (string) ($this->cfg['password'] ?? '');
            $from       = (string) ($this->cfg['from'] ?: $username);
            $fromName   = (string) ($this->cfg['from_name'] ?? '图床通知');
            $timeout    = max(1, (int) ($this->cfg['timeout'] ?? 15));

            $mail->isSMTP();
            $mail->CharSet    = PHPMailer::CHARSET_UTF8;
            $mail->Host       = $host;
            $mail->Port       = $port;
            $mail->Timeout    = $timeout;
            $mail->SMTPAuth   = true;
            $mail->Username   = $username;
            $mail->Password   = $password;

            if ($encryption === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($encryption === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            }

            $mail->setFrom($from, $fromName);

            // 收件人：逗号分隔，支持多个
            $recipients = array_filter(array_map('trim', explode(',', (string) $this->cfg['to'])));
            foreach ($recipients as $addr) {
                $mail->addAddress($addr);
            }
            if (empty($recipients)) {
                Log::error('[Mailer] 未配置有效收件人');
                return false;
            }

            $mail->Subject = $subject;
            $mail->Body    = $body;
            $mail->isHTML(false);

            $mail->send();
            return true;
        } catch (PHPMailerException $e) {
            Log::error('[Mailer] 发送失败：' . $mail->ErrorInfo);
            return false;
        } catch (\Throwable $e) {
            Log::error('[Mailer] 发送失败：' . $e->getMessage());
            return false;
        }
    }
}

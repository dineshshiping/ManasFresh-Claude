<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\Database;
use ManasFresh\Core\Logger;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;
use ManasFresh\Core\Url;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Transactional outbox (section 15). Events are queued in the same DB transaction that changes state;
 * dedupe_key = SHA-256(event + id) so an email is never created twice. bin/cron.php sends them.
 */
final class Email
{
    public const MAX_ATTEMPTS = 5;

    public static function dedupeKey(string $event, string|int $id): string
    {
        return hash('sha256', $event . ':' . $id);
    }

    /** Queue an email for a customer (skipped when the address is empty). */
    public static function queue(string $event, string|int $id, ?string $toEmail, ?string $toName, string $template, array $vars = [], ?string $relatedType = null, string|int|null $relatedId = null): void
    {
        $toEmail = trim((string) $toEmail);
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $r = self::render($template, $vars + ['to_name' => $toName]);
        Database::execute(
            'INSERT IGNORE INTO email_outbox (dedupe_key, to_email, to_name, template, subject, body_html, body_text, related_type, related_id, status, send_after)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'queued\', UTC_TIMESTAMP())',
            [
                self::dedupeKey($event, $id), $toEmail, $toName !== null ? mb_substr($toName, 0, 150) : null, $template,
                mb_substr($r['subject'], 0, 255), $r['html'], $r['text'], $relatedType, $relatedId === null ? null : (string) $relatedId,
            ]
        );
    }

    /** Queue to admin_notification_email (no-op when not configured). */
    public static function notifyAdmin(string $event, string|int $id, string $template, array $vars = [], ?string $relatedType = null, string|int|null $relatedId = null): void
    {
        $to = Settings::str('admin_notification_email');
        if ($to !== '') {
            self::queue('admin.' . $event, $id, $to, 'Store admin', $template, $vars, $relatedType, $relatedId);
        }
    }

    /** Queue an order email to the order's customer. */
    public static function forOrder(string $event, array $order, string $template, array $vars = [], ?string $dedupeSuffix = null): void
    {
        $u = Database::fetch('SELECT name, email FROM users WHERE id = ?', [(int) $order['user_id']]);
        if (!$u || !$u['email']) {
            return;
        }
        self::queue(
            $event,
            $order['id'] . ($dedupeSuffix !== null ? ':' . $dedupeSuffix : ''),
            $u['email'],
            $u['name'],
            $template,
            $vars + ['order' => $order, 'order_url' => Url::absolute('user/order.php', ['id' => $order['id']])],
            'order',
            $order['id']
        );
    }

    /** @return array{subject:string,html:string,text:string} */
    public static function render(string $template, array $vars): array
    {
        $templates = require MF_ROOT . '/includes/views/emails/templates.php';
        $site = Settings::str('site_name', 'ManasFresh');
        $def = $templates[$template] ?? $templates['generic'];
        /** @var array{subject:string,lines:list<string>,action?:array{0:string,1:string}} $c */
        $c = $def($vars + ['site' => $site]);
        $html = (static function (string $site, array $c, ?string $toName): string {
            ob_start();
            require MF_ROOT . '/includes/views/emails/layout.php';
            return (string) ob_get_clean();
        })($site, $c, $vars['to_name'] ?? null);
        $text = ($vars['to_name'] ?? null ? 'Hello ' . $vars['to_name'] . ",\n\n" : "Hello,\n\n")
            . implode("\n\n", array_map(static fn($l) => html_entity_decode(strip_tags($l), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $c['lines']))
            . (isset($c['action']) ? "\n\n" . $c['action'][0] . ': ' . $c['action'][1] : '')
            . "\n\n— " . $site . "\n";
        return ['subject' => $c['subject'], 'html' => $html, 'text' => $text];
    }

    /**
     * Send queued emails (cron). Exponential backoff, max 5 attempts, then failed.
     * When smtp_enabled = 0 everything stays queued.
     */
    public static function sendQueued(int $limit = 50): array
    {
        $stats = ['sent' => 0, 'failed' => 0, 'retry' => 0, 'skipped' => false];
        if (!Settings::bool('smtp_enabled')) {
            $stats['skipped'] = true;
            return $stats;
        }
        $rows = Database::fetchAll("SELECT * FROM email_outbox WHERE status = 'queued' AND send_after <= UTC_TIMESTAMP() ORDER BY id LIMIT " . max(1, min(500, $limit)));
        foreach ($rows as $r) {
            // claim (another cron run may be racing)
            $claimed = Database::execute("UPDATE email_outbox SET attempts = attempts + 1, send_after = ? WHERE id = ? AND status = 'queued' AND attempts = ?", [Time::dbPlusSeconds(600), (int) $r['id'], (int) $r['attempts']]);
            if ($claimed !== 1) {
                continue;
            }
            $attempt = (int) $r['attempts'] + 1;
            try {
                self::sendOne($r);
                Database::execute("UPDATE email_outbox SET status = 'sent', sent_at = UTC_TIMESTAMP(), last_error = NULL WHERE id = ?", [(int) $r['id']]);
                $stats['sent']++;
            } catch (\Throwable $e) {
                $err = mb_substr($e->getMessage(), 0, 500);
                if ($attempt >= self::MAX_ATTEMPTS) {
                    Database::execute("UPDATE email_outbox SET status = 'failed', last_error = ? WHERE id = ?", [$err, (int) $r['id']]);
                    $stats['failed']++;
                } else {
                    $delay = 60 * (2 ** $attempt); // 2, 4, 8, 16 minutes
                    Database::execute('UPDATE email_outbox SET last_error = ?, send_after = ? WHERE id = ?', [$err, Time::dbPlusSeconds($delay), (int) $r['id']]);
                    $stats['retry']++;
                }
                Logger::warning('email send failed', ['id' => $r['id'], 'attempt' => $attempt]);
            }
        }
        return $stats;
    }

    private static function sendOne(array $r): void
    {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host = Settings::str('smtp_host');
        $m->Port = Settings::int('smtp_port', 587);
        $user = Settings::str('smtp_username');
        if ($user !== '') {
            $m->SMTPAuth = true;
            $m->Username = $user;
            $m->Password = Settings::str('smtp_password');
        }
        $enc = Settings::str('smtp_encryption', 'tls');
        $m->SMTPSecure = $enc === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : ($enc === 'none' ? '' : PHPMailer::ENCRYPTION_STARTTLS);
        if ($enc === 'none') {
            $m->SMTPAutoTLS = false;
        }
        $m->Timeout = 15;
        $m->CharSet = 'UTF-8';
        $m->setFrom(Settings::str('smtp_from_email'), Settings::str('smtp_from_name', 'ManasFresh'));
        $m->addAddress($r['to_email'], (string) $r['to_name']);
        $m->Subject = $r['subject'];
        $m->isHTML(true);
        $m->Body = $r['body_html'];
        $m->AltBody = $r['body_text'];
        $m->send();
    }

    public static function retry(int $id): bool
    {
        return Database::execute("UPDATE email_outbox SET status = 'queued', attempts = 0, send_after = UTC_TIMESTAMP(), last_error = NULL WHERE id = ? AND status = 'failed'", [$id]) === 1;
    }
}

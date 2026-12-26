<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\Config;
use ManasFresh\Core\Database;
use ManasFresh\Core\RateLimiter;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;

/**
 * Daily retention clean-up (bin/cleanup.php). Orders, items, payments, the wallet ledger and status
 * logs are never deleted.
 */
final class Cleanup
{
    public static function run(): array
    {
        $r = [];
        $days = static fn(string $k, int $d) => max(1, Settings::int($k, $d));

        // Expired OTP rows older than retention_otp_days (default 30).
        $r['otp'] = Database::execute('DELETE FROM otp_attempts WHERE expires_at < ?', [Time::dbPlusSeconds(-86400 * $days('retention_otp_days', 30))]);

        // Expired idempotency keys.
        $r['idempotency'] = Database::execute('DELETE FROM idempotency_keys WHERE expires_at < UTC_TIMESTAMP()');

        // Temp uploads older than retention_temp_upload_hours (default 24).
        $r['tmp_files'] = 0;
        $tmpCut = time() - 3600 * $days('retention_temp_upload_hours', 24);
        foreach (glob(Config::privateDir() . '/tmp/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < $tmpCut && @unlink($f)) {
                $r['tmp_files']++;
            }
        }

        // Order payment proofs: 2190 days (6 years) after the order became terminal.
        $proofDays = max(2190, Settings::int('retention_proof_days', 2190));
        $cut = Time::dbPlusSeconds(-86400 * $proofDays);
        $rows = Database::fetchAll(
            "SELECT p.id, p.proof_file FROM order_payments p JOIN orders o ON o.id = p.order_id
             WHERE p.proof_file IS NOT NULL AND o.order_status IN ('delivered','returned','cancelled')
               AND COALESCE(o.delivered_at, o.returned_at, o.cancelled_at, o.updated_at) < ? LIMIT 1000",
            [$cut]
        );
        foreach ($rows as $p) {
            Upload::deletePrivate($p['proof_file']);
            Database::execute('UPDATE order_payments SET proof_file = NULL WHERE id = ?', [(int) $p['id']]);
        }
        $r['order_proofs'] = count($rows);

        // Top-up screenshots: cancelled 30 days, rejected 180 days, approved retention_proof_days.
        $r['topup_proofs'] = 0;
        foreach ([
            ['cancelled', 'cancelled_at', 30],
            ['rejected', 'rejected_at', 180],
            ['approved', 'approved_at', $proofDays],
        ] as [$status, $col, $d]) {
            $rows = Database::fetchAll("SELECT id, payment_proof FROM wallet_requests WHERE status = ? AND payment_proof IS NOT NULL AND {$col} < ? LIMIT 1000", [$status, Time::dbPlusSeconds(-86400 * $d)]);
            foreach ($rows as $w) {
                Upload::deletePrivate($w['payment_proof']);
                Database::execute('UPDATE wallet_requests SET payment_proof = NULL WHERE id = ?', [(int) $w['id']]);
                $r['topup_proofs']++;
            }
        }

        // Payout details of approved withdrawals after retention_payout_details_days (default 180).
        $r['payout_details'] = Database::execute(
            "UPDATE wallet_requests SET payout_details = NULL WHERE payout_details IS NOT NULL AND (status IN ('cancelled','rejected') OR (status = 'approved' AND approved_at < ?))",
            [Time::dbPlusSeconds(-86400 * $days('retention_payout_details_days', 180))]
        );

        // Emails: queued > 30 days -> failed; sent older than retention -> delete; failed > 90 days -> delete.
        $r['emails_stale'] = Database::execute("UPDATE email_outbox SET status = 'failed', last_error = 'Expired in queue' WHERE status = 'queued' AND created_at < ?", [Time::dbPlusSeconds(-86400 * 30)]);
        $r['emails_sent'] = Database::execute("DELETE FROM email_outbox WHERE status = 'sent' AND sent_at < ?", [Time::dbPlusSeconds(-86400 * $days('retention_email_days', 90))]);
        $r['emails_failed'] = Database::execute("DELETE FROM email_outbox WHERE status = 'failed' AND created_at < ?", [Time::dbPlusSeconds(-86400 * 90)]);

        // Audit logs older than retention_audit_days (default 365).
        $r['audit'] = Database::execute('DELETE FROM admin_audit_logs WHERE created_at < ?', [Time::dbPlusSeconds(-86400 * $days('retention_audit_days', 365))]);

        // Rate limiter files older than 2 hours, expired Firebase cert cache.
        $r['ratelimit_files'] = RateLimiter::purge(7200);
        $cache = Firebase::cacheFile();
        $r['firebase_cache'] = 0;
        if (is_file($cache)) {
            $c = json_decode((string) file_get_contents($cache), true);
            if (!is_array($c) || ($c['expires'] ?? 0) < time()) {
                @unlink($cache);
                $r['firebase_cache'] = 1;
            }
        }
        return $r;
    }
}

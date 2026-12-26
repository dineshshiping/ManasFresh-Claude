<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Wallet;

AdminPage::start();
$totals = Database::fetch("SELECT COALESCE(SUM(CASE WHEN type='credit' THEN amount ELSE 0 END),0) AS credits, COALESCE(SUM(CASE WHEN type='debit' THEN amount ELSE 0 END),0) AS debits FROM wallet_transactions");
$balances = Database::fetchValue('SELECT COALESCE(SUM(wallet_balance),0) FROM users');
$held = Database::fetchValue("SELECT COALESCE(SUM(amount),0) FROM wallet_requests WHERE request_type = 'withdrawal' AND status = 'pending'");
AdminPage::render('wallet-reconciliation', ['rows' => Wallet::reconciliation(), 'totals' => $totals, 'balances' => $balances, 'held' => $held], ['title' => 'Wallet reconciliation', 'active' => 'wallet']);

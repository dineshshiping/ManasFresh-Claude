<?php
declare(strict_types=1);

/**
 * Email templates: template name => fn(array $vars): array{subject, lines (safe HTML), action?}.
 * Every dynamic value is escaped with e().
 */

use ManasFresh\Core\Url;

$o = static fn(array $v): string => e($v['order']['order_number'] ?? '');
$amt = static fn($x): string => e(money((string) $x));

return [
    'generic' => static fn(array $v) => [
        'subject' => (string) ($v['subject'] ?? $v['site']),
        'lines' => array_map('e', (array) ($v['lines'] ?? [])),
    ],

    'order_placed' => static fn(array $v) => [
        'subject' => 'Order ' . $v['order']['order_number'] . ' received',
        'lines' => array_filter([
            'Thank you for your order <strong>' . $o($v) . '</strong> of ' . $amt($v['order']['final_amount']) . '.',
            ($v['order']['order_status'] ?? '') === 'pending'
                ? 'Please complete the payment and upload the proof from your order page. Unpaid orders are cancelled automatically.'
                : 'Your order is confirmed. We will let you know when it ships.',
        ]),
        'action' => ['View order', $v['order_url']],
    ],

    'order_confirmed' => static fn(array $v) => [
        'subject' => 'Order ' . $v['order']['order_number'] . ' confirmed',
        'lines' => ['Your order <strong>' . $o($v) . '</strong> is confirmed and will be packed soon.'],
        'action' => ['View order', $v['order_url']],
    ],

    'payment_verified' => static fn(array $v) => [
        'subject' => 'Payment received for ' . $v['order']['order_number'],
        'lines' => array_filter([
            'We have verified your payment of ' . $amt($v['amount']) . ' for order <strong>' . $o($v) . '</strong>.',
            !empty($v['receipt_number']) ? 'Payment receipt: ' . e($v['receipt_number']) . '.' : null,
        ]),
        'action' => !empty($v['receipt_url']) ? ['Download receipt', $v['receipt_url']] : ['View order', $v['order_url']],
    ],

    'payment_rejected' => static fn(array $v) => [
        'subject' => 'Payment proof rejected for ' . $v['order']['order_number'],
        'lines' => [
            'We could not verify the payment proof for order <strong>' . $o($v) . '</strong>.',
            'Reason: ' . e($v['reason'] ?? ''),
            'Please upload a correct proof from your order page.',
        ],
        'action' => ['Upload proof again', $v['order_url']],
    ],

    'order_shipped' => static fn(array $v) => [
        'subject' => 'Order ' . $v['order']['order_number'] . ' shipped',
        'lines' => array_filter([
            'Your order <strong>' . $o($v) . '</strong> has been shipped with ' . e($v['order']['courier_name'] ?? '') . '.',
            'Tracking number: <strong>' . e($v['order']['tracking_number'] ?? '') . '</strong>',
            !empty($v['cod_due']) ? 'Please keep ' . $amt($v['cod_due']) . ' ready to pay on delivery.' : null,
        ]),
        'action' => ['View invoice', Url::absolute('user/invoice.php', ['order_id' => $v['order']['id']])],
    ],

    'order_delivered' => static fn(array $v) => [
        'subject' => 'Order ' . $v['order']['order_number'] . ' delivered',
        'lines' => ['Your order <strong>' . $o($v) . '</strong> has been delivered. Thank you for shopping with us.'],
        'action' => ['View order', $v['order_url']],
    ],

    'order_cancelled' => static fn(array $v) => [
        'subject' => 'Order ' . $v['order']['order_number'] . ' cancelled',
        'lines' => array_filter([
            'Your order <strong>' . $o($v) . '</strong> has been cancelled.',
            !empty($v['reason']) ? 'Reason: ' . e($v['reason']) : null,
            !empty($v['refund']) && $v['refund'] !== '0.00' ? $amt($v['refund']) . ' has been refunded to your wallet.' : null,
        ]),
        'action' => ['View order', $v['order_url']],
    ],

    'order_returned' => static fn(array $v) => [
        'subject' => 'Order ' . $v['order']['order_number'] . ' returned',
        'lines' => array_filter([
            'Your order <strong>' . $o($v) . '</strong> was returned to us.',
            !empty($v['deduction']) && $v['deduction'] !== '0.00' ? 'RTO charge retained: ' . $amt($v['deduction']) . '.' : null,
            !empty($v['refund']) && $v['refund'] !== '0.00' ? $amt($v['refund']) . ' has been refunded to your wallet.' : null,
        ]),
        'action' => ['View order', $v['order_url']],
    ],

    'balance_reminder' => static fn(array $v) => [
        'subject' => 'Balance due for order ' . $v['order']['order_number'],
        'lines' => [
            'The balance of ' . $amt($v['amount']) . ' for order <strong>' . $o($v) . '</strong> is due by ' . e($v['due']) . '.',
            'Your order will be dispatched after the balance is paid.',
        ],
        'action' => ['Pay balance', $v['order_url']],
    ],

    'wallet_request_processed' => static fn(array $v) => [
        'subject' => 'Your wallet ' . ($v['type'] === 'withdrawal' ? 'withdrawal' : 'top-up') . ' request was ' . $v['status'],
        'lines' => array_filter([
            'Your wallet ' . ($v['type'] === 'withdrawal' ? 'withdrawal' : 'top-up') . ' request of ' . $amt($v['amount']) . ' was <strong>' . e($v['status']) . '</strong>.',
            !empty($v['reason']) ? 'Note: ' . e($v['reason']) : null,
            !empty($v['utr']) ? 'Payout reference (UTR): ' . e($v['utr']) : null,
        ]),
        'action' => ['Open wallet', Url::absolute('user/wallet.php')],
    ],

    'admin_new_order' => static fn(array $v) => [
        'subject' => '[Admin] New order ' . $v['order']['order_number'],
        'lines' => ['New order <strong>' . $o($v) . '</strong> for ' . $amt($v['order']['final_amount']) . ' (' . e(label_status($v['order']['payment_plan'])) . ', ' . e(label_status($v['order']['payment_method'])) . ').'],
        'action' => ['Open in admin', Url::absolute('admin/order.php', ['id' => $v['order']['id']])],
    ],

    'admin_new_proof' => static fn(array $v) => [
        'subject' => '[Admin] Payment proof to verify: ' . $v['order']['order_number'],
        'lines' => ['A payment proof of ' . $amt($v['amount']) . ' (' . e($v['purpose']) . ') was uploaded for order <strong>' . $o($v) . '</strong>.'],
        'action' => ['Verify now', Url::absolute('admin/order.php', ['id' => $v['order']['id']])],
    ],

    'admin_new_wallet_request' => static fn(array $v) => [
        'subject' => '[Admin] New wallet ' . $v['type'] . ' request',
        'lines' => ['A wallet ' . e($v['type']) . ' request of ' . $amt($v['amount']) . ' is waiting for review.'],
        'action' => ['Review', Url::absolute('admin/wallet-requests.php')],
    ],
];

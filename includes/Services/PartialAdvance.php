<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Money;
use ManasFresh\Core\Settings;

/**
 * Partial Advance (section 11): advance arithmetic and the payment options a customer may choose.
 */
final class PartialAdvance
{
    public const PREPAID_METHODS = ['wallet', 'upi', 'bank_transfer'];

    public static function config(): array
    {
        $modes = Settings::str('partial_advance_balance_modes', 'cod');
        return [
            'enabled' => Settings::bool('partial_advance_enabled'),
            'type' => Settings::str('partial_advance_type', 'percent') === 'fixed' ? 'fixed' : 'percent',
            'value' => Settings::str('partial_advance_value', '20'),
            'min_amount' => Settings::paise('partial_advance_min_amount'),
            'min_order_value' => Settings::paise('partial_advance_min_order_value'),
            'balance_modes' => match ($modes) {
                'both' => ['cod', 'online'],
                'online' => ['online'],
                default => ['cod'],
            },
            'required_for_cod' => Settings::bool('partial_advance_required_for_cod'),
            'rto_deduction' => Settings::str('partial_advance_rto_deduction', 'shipping_cost') === 'none' ? 'none' : 'shipping_cost',
            'balance_due_days' => max(1, Settings::int('partial_balance_due_days', 7)),
        ];
    }

    /**
     * Section 11.3. Returns ['advance' => paise, 'balance' => paise] or null when partial advance is not
     * possible for this total (advance >= total).
     *
     * @param array{type:string,value:string|int,min_amount:int} $cfg min_amount in paise
     */
    public static function compute(int $total, array $cfg): ?array
    {
        if ($total <= 0) {
            return null;
        }
        if ($cfg['type'] === 'fixed') {
            $advance = Money::toPaise((string) $cfg['value']);
        } else {
            $pct = (int) $cfg['value'];
            // ceil_to_rupee(total * pct / 100) using integers: ceil(total*pct / 10000) rupees
            $advance = Money::ceilDiv($total * $pct, 10000) * 100;
        }
        $advance = max($advance, (int) $cfg['min_amount']);
        if ($advance >= $total) {
            return null;
        }
        return ['advance' => $advance, 'balance' => $total - $advance];
    }

    public static function enabledPrepaidMethods(): array
    {
        $m = [];
        if (Settings::bool('wallet_enabled')) {
            $m[] = 'wallet';
        }
        if (Settings::bool('upi_enabled')) {
            $m[] = 'upi';
        }
        if (Settings::bool('bank_enabled')) {
            $m[] = 'bank_transfer';
        }
        return $m;
    }

    /** COD policy as the customer sees it for a pincode (api/init/pincode.php). */
    public static function customerCodPolicy(string $effective): string
    {
        if (!Settings::bool('cod_enabled')) {
            return 'none';
        }
        $cfg = self::config();
        if ($effective === 'full' && $cfg['required_for_cod']) {
            $effective = 'advance_only';
        }
        if ($effective === 'advance_only' && (!$cfg['enabled'] || !in_array('cod', $cfg['balance_modes'], true))) {
            return 'none';
        }
        return $effective;
    }

    /**
     * Build the payment options for a quote.
     *
     * @param array $ctx {
     *   cod_policy: string, prepaid: bool, wallet_balance: int,
     *   final: array{prepaid:int,cod:int}, shipping: array{prepaid:int,cod:int},
     *   selected_balance_mode?: ?string
     * }
     */
    public static function options(array $ctx): array
    {
        $cfg = self::config();
        $prepaidMethods = self::enabledPrepaidMethods();
        $codEnabled = Settings::bool('cod_enabled');
        $codMax = Settings::paise('cod_max_order_amount');
        $policy = $ctx['cod_policy'];
        $effPrepaid = (bool) $ctx['prepaid'];
        $wallet = (int) $ctx['wallet_balance'];
        $fP = (int) $ctx['final']['prepaid'];
        $fC = (int) $ctx['final']['cod'];
        $reasons = [];

        // ---- full payment
        $full = [];
        foreach ($prepaidMethods as $m) {
            $reason = null;
            if (!$effPrepaid) {
                $reason = 'Prepaid payment is not available for this pincode.';
            } elseif ($m === 'wallet' && $wallet < $fP) {
                $reason = 'Insufficient wallet balance.';
            }
            $full[] = [
                'method' => $m, 'available' => $reason === null, 'reason' => $reason,
                'shipping_cost' => Money::toDecimal($ctx['shipping']['prepaid']), 'final_amount' => Money::toDecimal($fP),
            ];
            if ($reason) {
                $reasons[] = $reason;
            }
        }
        if ($codEnabled) {
            $reason = null;
            if ($policy === 'none') {
                $reason = 'Cash on delivery is not available for this pincode.';
            } elseif ($policy === 'advance_only') {
                $reason = 'Cash on delivery is available only with a partial advance for this pincode.';
            } elseif ($cfg['required_for_cod']) {
                $reason = 'Cash on delivery is available only with a partial advance.';
            } elseif ($codMax > 0 && $fC > $codMax) {
                $reason = 'Cash on delivery is available only for orders up to ' . Money::format($codMax) . '.';
            }
            $full[] = [
                'method' => 'cod', 'available' => $reason === null, 'reason' => $reason,
                'shipping_cost' => Money::toDecimal($ctx['shipping']['cod']), 'final_amount' => Money::toDecimal($fC),
            ];
            if ($reason) {
                $reasons[] = $reason;
            }
        }

        // ---- partial advance
        $partial = ['available' => false, 'reason' => null, 'modes' => [], 'advance_methods' => [], 'policy_text' => Settings::str('partial_advance_policy_text')];
        if (!$cfg['enabled']) {
            $partial['reason'] = 'Partial advance is not offered.';
        } else {
            foreach ($cfg['balance_modes'] as $mode) {
                $total = $mode === 'cod' ? $fC : $fP;
                $ship = $mode === 'cod' ? $ctx['shipping']['cod'] : $ctx['shipping']['prepaid'];
                $calc = self::compute($total, $cfg);
                $reason = null;
                if ($total < $cfg['min_order_value']) {
                    $reason = 'Partial advance is available on orders of ' . Money::format($cfg['min_order_value']) . ' or more.';
                } elseif ($calc === null) {
                    $reason = 'Partial advance is not available for this order amount.';
                } elseif ($mode === 'cod') {
                    if (!$codEnabled || $policy === 'none') {
                        $reason = 'Cash on delivery is not available for this pincode.';
                    } elseif ($codMax > 0 && $calc['balance'] > $codMax) {
                        $reason = 'The balance is above the cash-on-delivery limit of ' . Money::format($codMax) . '.';
                    }
                } elseif (!$effPrepaid) {
                    $reason = 'Online payment of the balance is not available for this pincode.';
                } elseif ($prepaidMethods === []) {
                    $reason = 'No online payment method is enabled.';
                }
                $advMethods = [];
                foreach ($prepaidMethods as $m) {
                    $r = null;
                    if ($calc !== null && $m === 'wallet' && $wallet < $calc['advance']) {
                        $r = 'Insufficient wallet balance.';
                    }
                    $advMethods[] = ['method' => $m, 'available' => $calc !== null && $r === null, 'reason' => $r];
                }
                if ($reason === null && !array_filter($advMethods, static fn($a) => $a['available'])) {
                    $reason = $prepaidMethods === [] ? 'No method is available to pay the advance.' : 'Insufficient wallet balance for the advance.';
                }
                $entry = [
                    'balance_mode' => $mode,
                    'available' => $reason === null,
                    'reason' => $reason,
                    'shipping_cost' => Money::toDecimal($ship),
                    'final_amount' => Money::toDecimal($total),
                    'advance_amount' => $calc ? Money::toDecimal($calc['advance']) : null,
                    'balance_amount' => $calc ? Money::toDecimal($calc['balance']) : null,
                    'balance_due' => $mode === 'cod' ? 'on_delivery' : 'before_dispatch',
                    'balance_due_days' => $mode === 'online' ? $cfg['balance_due_days'] : null,
                    'advance_methods' => $advMethods,
                ];
                $partial['modes'][] = $entry;
                if ($reason) {
                    $reasons[] = $reason;
                }
            }
            $avail = array_values(array_filter($partial['modes'], static fn($m) => $m['available']));
            $partial['available'] = $avail !== [];
            if (!$partial['available']) {
                $partial['reason'] = $partial['modes'][0]['reason'] ?? 'Partial advance is not available.';
            }
            $sel = $ctx['selected_balance_mode'] ?? null;
            $pick = null;
            foreach ($partial['modes'] as $m) {
                if ($m['balance_mode'] === $sel) {
                    $pick = $m;
                }
            }
            $pick ??= $avail[0] ?? ($partial['modes'][0] ?? null);
            $partial['advance_methods'] = $pick['advance_methods'] ?? [];
        }

        $any = (bool) array_filter($full, static fn($f) => $f['available']) || $partial['available'];
        return [
            'full' => $full,
            'partial_advance' => $partial,
            'any_available' => $any,
            'reasons' => array_values(array_unique($reasons)),
        ];
    }

    public static function assertAnyAvailable(array $options): void
    {
        if (!$options['any_available']) {
            $why = $options['reasons'] ? implode(' ', $options['reasons']) : 'No payment method is enabled.';
            throw ApiException::unprocessable('NO_PAYMENT_METHOD', 'No payment method is available for this order. ' . $why);
        }
    }

    /**
     * Validate the customer's choice against the options. Returns the chosen mode entry (partial) or
     * full entry.
     */
    public static function assertChoice(array $options, string $plan, string $method, ?string $balanceMode, bool $accepted): array
    {
        if ($plan === 'full') {
            foreach ($options['full'] as $f) {
                if ($f['method'] === $method) {
                    if (!$f['available']) {
                        throw ApiException::unprocessable('PAYMENT_OPTION_UNAVAILABLE', $f['reason'] ?? 'This payment method is not available.', ['payment_method' => $f['reason']]);
                    }
                    return $f;
                }
            }
            throw ApiException::validation(['payment_method' => 'This payment method is not available.']);
        }
        if ($method === 'cod') {
            throw ApiException::validation(['payment_method' => 'The advance cannot be paid in cash on delivery.']);
        }
        $p = $options['partial_advance'];
        if (!$p['available']) {
            throw ApiException::unprocessable('PAYMENT_OPTION_UNAVAILABLE', $p['reason'] ?? 'Partial advance is not available.', ['payment_plan' => $p['reason']]);
        }
        if ($balanceMode === null) {
            throw ApiException::validation(['balance_mode' => 'Choose how you will pay the balance.']);
        }
        foreach ($p['modes'] as $m) {
            if ($m['balance_mode'] !== $balanceMode) {
                continue;
            }
            if (!$m['available']) {
                throw ApiException::unprocessable('PAYMENT_OPTION_UNAVAILABLE', $m['reason'] ?? 'This balance option is not available.', ['balance_mode' => $m['reason']]);
            }
            foreach ($m['advance_methods'] as $am) {
                if ($am['method'] === $method) {
                    if (!$am['available']) {
                        throw ApiException::unprocessable('PAYMENT_OPTION_UNAVAILABLE', $am['reason'] ?? 'This method is not available for the advance.', ['payment_method' => $am['reason']]);
                    }
                    if (!$accepted) {
                        throw ApiException::validation(['accept_advance_policy' => 'Please accept the partial advance terms.']);
                    }
                    return $m;
                }
            }
            throw ApiException::validation(['payment_method' => 'This method is not available for the advance.']);
        }
        throw ApiException::validation(['balance_mode' => 'This balance option is not offered.']);
    }
}

<?php declare(strict_types=1);

namespace Blokbay\Tickets\Split;

/**
 * Plans as stored with each payment, the "split" field of the API and the summary per event. Pure logic, no Shopware calls:
 * same rules as the Blokbay Crypto Tickets plugin for WooCommerce.
 */
final class Plan
{
    /** Decimals of the currencies accepted by Blokbay (JPY has none). */
    public const DECIMALS = ['USD' => 2, 'EUR' => 2, 'GBP' => 2, 'CHF' => 2, 'JPY' => 0, 'CAD' => 2, 'AUD' => 2, 'SGD' => 2, 'HKD' => 2, 'AED' => 2];

    /** Errors of the API after which the order is still paid in full (not split) instead of failing. */
    public const TOLERATED = ['split_unavailable', 'amount', 'min', 'rest', 'too_many', 'blocked', 'others', 'wallet_reserved', 'wallet_token'];

    public static function decimals(string $currency): int
    {
        return self::DECIMALS[strtoupper($currency)] ?? 2;
    }

    /**
     * Recipients of a split plan in the format of the API "split" field: the principal with "rest", the others with a fixed amount.
     *
     * @param array<string, mixed> $plan Plan of Shares::plan() in mode "split".
     * @return list<array<string, mixed>>
     */
    public static function apiSplit(array $plan, int $dec): array
    {
        $out = [];
        foreach ($plan['recipients'] as $r) {
            $row = ['wallet' => $r['wallet']];
            if ($r['name'] !== '') {
                $row['name'] = $r['name'];
            }
            if ($r['rest']) {
                $row['rest'] = true;
            } else {
                $row['role'] = 'other';
                $row['amount'] = Shares::minor_str($r['net'], $dec);
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Plan as stored with the payment: wallets are public addresses, names are those typed by the organizer; no buyer data.
     *
     * @param array<string, mixed> $plan
     * @return array<string, mixed>
     */
    public static function stored(array $plan, int $dec, bool $split, string $reason, string $main): array
    {
        $recipients = [];
        foreach ($plan['recipients'] as $r) {
            if (!$split && (Shares::same($r['wallet'], $main) || $r['wallet'] === Shares::MAIN)) {
                continue; // Not split: the main wallet part is the payment itself.
            }
            $recipients[] = [
                'wallet' => $r['wallet'],
                'name' => $r['name'],
                'rest' => $split && $r['rest'],
                'amount' => $split && $r['rest'] ? null : Shares::minor_str($r['net'], $dec),
            ];
        }
        $events = [];
        foreach ($plan['events'] as $key => $e) {
            $parts = [];
            foreach ($e['parts'] as $p) {
                $parts[] = ['wallet' => $p['wallet'] === Shares::MAIN ? '' : $p['wallet'], 'name' => $p['name'], 'net' => (int) $p['net']];
            }
            $events[(string) $key] = ['name' => $e['name'], 'qty' => (int) $e['qty'], 'gross' => (int) $e['gross'], 'ticket' => !empty($e['ticket']), 'parts' => $parts];
        }

        return ['mode' => $split ? 'split' : 'single', 'reason' => $reason, 'recipients' => $recipients, 'events' => $events, 'decimals' => $dec];
    }

    /**
     * Recipients of a Blokbay payment (field "split" of the API and of webhooks): lowercase wallet => amount ('' for the rest).
     *
     * @param mixed $raw
     * @return array<string, string>|null null when the payment is not a split payment
     */
    public static function paymentRecipients(mixed $raw): ?array
    {
        if (!\is_array($raw) || ($raw['kind'] ?? null) !== 'split' || !\is_array($raw['split'] ?? null)) {
            return null;
        }
        $out = [];
        foreach ($raw['split'] as $r) {
            $w = \is_array($r) ? Wallet::normalize($r['wallet'] ?? '') : '';
            if ($w === '') {
                return null;
            }
            $out[strtolower($w)] = !empty($r['rest']) ? '' : (isset($r['amount']) && \is_scalar($r['amount']) ? (string) $r['amount'] : 'x');
        }
        ksort($out);

        return $out;
    }

    /**
     * Recipients of a stored split plan or of a sent "split" field, in the same form as paymentRecipients().
     *
     * @param list<array<string, mixed>> $list
     * @return array<string, string>
     */
    public static function recipients(array $list): array
    {
        $out = [];
        foreach ($list as $r) {
            $out[strtolower((string) $r['wallet'])] = !empty($r['rest']) ? '' : (string) $r['amount'];
        }
        ksort($out);

        return $out;
    }

    /**
     * Adds a paid order to the summary per currency and event (same rules as the WooCommerce report).
     *
     * @param array<string, array<array-key, array<string, mixed>>> $sum
     * @param-out array<string, array<array-key, array<string, mixed>>> $sum
     * @param array<string, mixed> $stored
     */
    public static function summaryAdd(array &$sum, array $stored, string $currency, string $main): void
    {
        $split = ($stored['mode'] ?? '') === 'split';
        foreach (\is_array($stored['events'] ?? null) ? $stored['events'] : [] as $key => $e) {
            if (empty($e['ticket'])) {
                continue;
            }
            if (!isset($sum[$currency][$key])) {
                $sum[$currency][$key] = ['name' => (string) $e['name'], 'qty' => 0, 'gross' => 0, 'orders' => 0, 'parts' => []];
            }
            $row = &$sum[$currency][$key];
            $row['qty'] += (int) $e['qty'];
            $row['gross'] += (int) $e['gross'];
            ++$row['orders'];
            foreach (\is_array($e['parts'] ?? null) ? $e['parts'] : [] as $p) {
                $isMain = (string) $p['wallet'] === '' || Shares::same($p['wallet'], $main);
                $wk = $isMain ? '' : strtolower((string) $p['wallet']);
                if (!isset($row['parts'][$wk])) {
                    $row['parts'][$wk] = ['wallet' => $isMain ? '' : (string) $p['wallet'], 'name' => (string) $p['name'], 'auto' => 0, 'manual' => 0];
                }
                if ($split || $isMain) {
                    $row['parts'][$wk]['auto'] += (int) $p['net'];
                } else {
                    $row['parts'][$wk]['manual'] += (int) $p['net'];
                }
            }
            unset($row);
        }
    }
}

<?php declare(strict_types=1);

namespace Blokbay\Tickets\Split;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Shares of the ticket products (table blokbay_ticket_share), plan of an order at the moment the Blokbay payment is created,
 * payments created for each order (table blokbay_ticket_payment) and the summary per event.
 */
class SplitPlanner
{
    public const CONFIG = 'BlokbayTickets.config.';
    /** Unix time until which split payments are not tried (the account answered split_unavailable). */
    public const OFF_KEY = 'BlokbayTickets.state.splitOffUntil';
    public const STATE_KEY = 'BlokbayTickets.state.split';
    public const SUMMARY_LIMIT = 2000;

    public function __construct(
        private readonly Connection $connection,
        private readonly SystemConfigService $config,
    ) {
    }

    public function setting(string $key, ?string $salesChannelId): string
    {
        $v = $this->config->get(self::CONFIG . $key, $salesChannelId);

        return \is_scalar($v) ? trim((string) $v) : '';
    }

    public function mainWallet(?string $salesChannelId): string
    {
        return Wallet::normalize($this->setting('mainWallet', $salesChannelId));
    }

    public function splitOff(): bool
    {
        return (int) $this->config->get(self::OFF_KEY) > time();
    }

    /** 'on' after a split payment was accepted, 'off' after split_unavailable, '' before the first split order. */
    public function splitState(): string
    {
        $v = $this->config->get(self::STATE_KEY);

        return \is_string($v) ? $v : '';
    }

    public function markSplit(bool $on): void
    {
        $this->config->set(self::STATE_KEY, $on ? 'on' : 'off');
        $this->config->set(self::OFF_KEY, $on ? 0 : time() + 3600);
    }

    /**
     * Saved shares of a product.
     *
     * @return array{config: array<string, mixed>, event: string}|null
     */
    public function shares(string $productId): ?array
    {
        if (!Uuid::isValid($productId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative('SELECT event_name, config FROM blokbay_ticket_share WHERE product_id = :id', ['id' => Uuid::fromHexToBytes($productId)]);
        if ($row === false) {
            return null;
        }
        $cfg = json_decode((string) $row['config'], true);

        return ['config' => \is_array($cfg) ? $cfg : [], 'event' => (string) $row['event_name']];
    }

    /** @param array<string, mixed> $config normalized by Shares::normalize() */
    public function saveShares(string $productId, string $event, array $config): void
    {
        $this->connection->executeStatement(
            'INSERT INTO blokbay_ticket_share (product_id, event_name, config, created_at) VALUES (:id, :ev, :cfg, :now)
             ON DUPLICATE KEY UPDATE event_name = VALUES(event_name), config = VALUES(config), updated_at = VALUES(created_at)',
            ['id' => Uuid::fromHexToBytes($productId), 'ev' => mb_substr(Shares::clean_name($event), 0, 120), 'cfg' => (string) json_encode($config), 'now' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT)]
        );
    }

    public function deleteShares(string $productId): void
    {
        $this->connection->executeStatement('DELETE FROM blokbay_ticket_share WHERE product_id = :id', ['id' => Uuid::fromHexToBytes($productId)]);
    }

    public function parentId(string $productId): ?string
    {
        $p = $this->connection->fetchOne('SELECT LOWER(HEX(parent_id)) FROM product WHERE id = :id AND version_id = :v', ['id' => Uuid::fromHexToBytes($productId), 'v' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]);

        return \is_string($p) && $p !== '' ? $p : null;
    }

    public function productName(string $productId): string
    {
        $n = $this->connection->fetchOne(
            'SELECT COALESCE(t.name, pt.name) FROM product p
             LEFT JOIN product_translation t ON t.product_id = p.id AND t.product_version_id = p.version_id AND t.language_id = :lang
             LEFT JOIN product_translation pt ON pt.product_id = p.parent_id AND pt.product_version_id = p.version_id AND pt.language_id = :lang
             WHERE p.id = :id AND p.version_id = :v',
            ['id' => Uuid::fromHexToBytes($productId), 'v' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'lang' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)]
        );

        return \is_string($n) ? $n : '';
    }

    /**
     * Plan of the order of an order transaction, or null when no line of the order is a ticket (no shares, no event name):
     * then the payment is created exactly as the gateway plugin does.
     *
     * @return array{plan: array<string, mixed>, currency: string, dec: int, orderId: string, orderVersionId: string, salesChannelId: string, total: int, main: string}|null
     */
    public function prepare(string $transactionId, string $amount): ?array
    {
        $o = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(o.id)) AS id, LOWER(HEX(o.version_id)) AS version_id, LOWER(HEX(o.sales_channel_id)) AS sales_channel_id, c.iso_code
             FROM order_transaction ot
             JOIN `order` o ON o.id = ot.order_id AND o.version_id = ot.order_version_id
             JOIN currency c ON c.id = o.currency_id
             WHERE ot.id = :id AND ot.version_id = :v',
            ['id' => Uuid::fromHexToBytes($transactionId), 'v' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($o === false) {
            return null;
        }
        $currency = strtoupper((string) $o['iso_code']);
        $dec = Plan::decimals($currency);
        $items = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(product_id)) AS product_id, label, quantity, total_price FROM order_line_item
             WHERE order_id = :o AND order_version_id = :v AND type = :t AND parent_id IS NULL ORDER BY position',
            ['o' => Uuid::fromHexToBytes($o['id']), 'v' => Uuid::fromHexToBytes($o['version_id']), 't' => 'product']
        );
        $ids = [];
        foreach ($items as $it) {
            if (\is_string($it['product_id']) && $it['product_id'] !== '') {
                $ids[$it['product_id']] = true;
                $parent = $this->parentId($it['product_id']);
                if ($parent !== null) {
                    $ids[$parent] = true;
                }
            }
        }
        $rows = [];
        if ($ids !== []) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(product_id)) AS product_id, event_name, config FROM blokbay_ticket_share WHERE product_id IN (:ids)',
                ['ids' => array_map(Uuid::fromHexToBytes(...), array_keys($ids))],
                ['ids' => ArrayParameterType::BINARY]
            ) as $r) {
                $rows[$r['product_id']] = $r;
            }
        }
        $lines = [];
        $tickets = false;
        foreach ($items as $it) {
            $pid = (string) $it['product_id'];
            $row = $rows[$pid] ?? (($p = ($pid !== '' ? $this->parentId($pid) : null)) !== null ? ($rows[$p] ?? null) : null);
            $cfg = null;
            $key = 'p:' . $pid;
            $name = (string) $it['label'];
            if ($row !== null) {
                $tickets = true;
                $decoded = json_decode((string) $row['config'], true);
                $cfg = \is_array($decoded) ? $decoded : [];
                $key = $row['product_id'];
                $name = $row['event_name'] !== '' ? (string) $row['event_name'] : ($this->productName($row['product_id']) ?: $name);
            }
            $lines[] = ['event' => $key, 'event_name' => $name, 'ticket' => $row !== null, 'qty' => (int) $it['quantity'], 'gross' => Shares::to_minor((float) $it['total_price'], $dec), 'config' => $cfg];
        }
        if (!$tickets) {
            return null;
        }
        $main = $this->mainWallet($o['sales_channel_id']);
        $total = Shares::to_minor($amount, $dec);
        $plan = Shares::plan(['total' => $total, 'currency' => $currency, 'main_wallet' => $main, 'main_name' => $this->setting('mainName', $o['sales_channel_id']), 'lines' => $lines]);

        return ['plan' => $plan, 'currency' => $currency, 'dec' => $dec, 'orderId' => $o['id'], 'orderVersionId' => $o['version_id'], 'salesChannelId' => $o['sales_channel_id'], 'total' => $total, 'main' => $main];
    }

    /** @param array<string, mixed> $stored */
    public function recordPayment(string $paymentId, string $transactionId, string $orderId, string $currency, int $total, array $stored): void
    {
        $this->connection->executeStatement(
            'INSERT INTO blokbay_ticket_payment (payment_id, order_id, order_transaction_id, mode, reason, currency, total_minor, plan, created_at)
             VALUES (:p, :o, :t, :m, :r, :c, :tot, :plan, :now)
             ON DUPLICATE KEY UPDATE mode = VALUES(mode), reason = VALUES(reason), plan = VALUES(plan)',
            [
                'p' => $paymentId, 'o' => Uuid::fromHexToBytes($orderId), 't' => Uuid::fromHexToBytes($transactionId), 'm' => (string) $stored['mode'],
                'r' => (string) $stored['reason'], 'c' => $currency, 'tot' => $total, 'plan' => (string) json_encode($stored),
                'now' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ]
        );
    }

    /** @return array{mode: string, plan: array<string, mixed>}|null */
    public function payment(string $paymentId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT mode, plan FROM blokbay_ticket_payment WHERE payment_id = :p', ['p' => $paymentId]);
        if ($row === false) {
            return null;
        }
        $plan = json_decode((string) $row['plan'], true);

        return ['mode' => (string) $row['mode'], 'plan' => \is_array($plan) ? $plan : []];
    }

    public function markPaid(string $paymentId): void
    {
        $this->connection->executeStatement(
            'UPDATE blokbay_ticket_payment SET paid_at = :now WHERE payment_id = :p AND paid_at IS NULL',
            ['p' => $paymentId, 'now' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT)]
        );
    }

    /**
     * Summary per currency and event of the paid ticket payments (latest SUMMARY_LIMIT).
     *
     * @return array{currencies: array<string, list<array<string, mixed>>>, reasons: array<string, int>, limited: bool, main: string, mainName: string}
     */
    public function summary(int $days): array
    {
        $sql = 'SELECT currency, plan FROM blokbay_ticket_payment WHERE paid_at IS NOT NULL';
        $params = [];
        if ($days > 0) {
            $sql .= ' AND paid_at >= :since';
            $params['since'] = (new \DateTimeImmutable('-' . $days . ' days'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        }
        $rows = $this->connection->fetchAllAssociative($sql . ' ORDER BY paid_at DESC LIMIT ' . self::SUMMARY_LIMIT, $params);
        $main = $this->mainWallet(null);
        $sum = [];
        $reasons = [];
        foreach ($rows as $r) {
            $stored = json_decode((string) $r['plan'], true);
            if (!\is_array($stored)) {
                continue;
            }
            Plan::summaryAdd($sum, $stored, (string) $r['currency'], $main);
            if (($stored['mode'] ?? '') !== 'split' && ($stored['reason'] ?? '') !== '') {
                $reasons[(string) $stored['reason']] = ($reasons[(string) $stored['reason']] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($sum as $currency => $events) {
            $dec = Plan::decimals($currency);
            foreach ($events as $key => $e) {
                $parts = [];
                foreach ($e['parts'] as $p) {
                    $parts[] = ['wallet' => $p['wallet'], 'name' => $p['name'], 'auto' => Shares::minor_str($p['auto'], $dec), 'manual' => Shares::minor_str($p['manual'], $dec), 'hasAuto' => $p['auto'] !== 0, 'hasManual' => $p['manual'] !== 0];
                }
                $out[$currency][] = ['key' => (string) $key, 'name' => $e['name'], 'qty' => $e['qty'], 'orders' => $e['orders'], 'gross' => Shares::minor_str($e['gross'], $dec), 'parts' => $parts];
            }
        }

        return ['currencies' => $out, 'reasons' => $reasons, 'limited' => \count($rows) >= self::SUMMARY_LIMIT, 'main' => $main, 'mainName' => $this->setting('mainName', null)];
    }
}

<?php declare(strict_types=1);

namespace Blokbay\Tickets\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1764633600TicketTables extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1764633600;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS `blokbay_ticket_share` (
            `product_id` BINARY(16) NOT NULL,
            `event_name` VARCHAR(120) NOT NULL DEFAULT \'\',
            `config` JSON NOT NULL,
            `created_at` DATETIME(3) NOT NULL,
            `updated_at` DATETIME(3) NULL,
            PRIMARY KEY (`product_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS `blokbay_ticket_payment` (
            `payment_id` VARCHAR(64) NOT NULL,
            `order_id` BINARY(16) NOT NULL,
            `order_transaction_id` BINARY(16) NOT NULL,
            `mode` VARCHAR(16) NOT NULL,
            `reason` VARCHAR(64) NOT NULL DEFAULT \'\',
            `currency` CHAR(3) NOT NULL,
            `total_minor` BIGINT NOT NULL,
            `plan` JSON NOT NULL,
            `created_at` DATETIME(3) NOT NULL,
            `paid_at` DATETIME(3) NULL,
            PRIMARY KEY (`payment_id`),
            KEY `idx.blokbay_ticket_payment.order` (`order_id`),
            KEY `idx.blokbay_ticket_payment.paid` (`paid_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}

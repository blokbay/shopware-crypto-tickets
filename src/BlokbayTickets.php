<?php declare(strict_types=1);

namespace Blokbay\Tickets;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Blokbay Crypto Tickets: revenue split of ticket sales between organizer, venue and partners (up to 7 wallets), on top of the
 * Blokbay crypto payment method (plugin BlokbayPayment, same keys and webhook URL).
 */
class BlokbayTickets extends Plugin
{
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);
        if ($uninstallContext->keepUserData()) {
            return;
        }
        $connection = $this->container?->get(Connection::class);
        if ($connection instanceof Connection) {
            $connection->executeStatement('DROP TABLE IF EXISTS `blokbay_ticket_share`');
            $connection->executeStatement('DROP TABLE IF EXISTS `blokbay_ticket_payment`');
            $connection->executeStatement("DELETE FROM system_config WHERE configuration_key LIKE 'BlokbayTickets.state.%'");
        }
    }
}

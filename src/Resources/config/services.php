<?php declare(strict_types=1);

use Blokbay\Payment\Service\PaymentUpdater;
use Blokbay\Tickets\Controller\TicketsAdminController;
use Blokbay\Tickets\Split\SplitPaymentUpdater;
use Blokbay\Tickets\Split\SplitPlanner;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();

    $services->set(SplitPlanner::class)
        ->args([
            service('Doctrine\DBAL\Connection'),
            service('Shopware\Core\System\SystemConfig\SystemConfigService'),
        ]);

    // Same service as the gateway plugin (handler and webhook keep working as before), with the split added.
    $services->set(SplitPaymentUpdater::class)
        ->decorate(PaymentUpdater::class, null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
        ->args([
            service('order_transaction.repository'),
            service('Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler'),
            service('Shopware\Core\System\SystemConfig\SystemConfigService'),
            service(SplitPlanner::class),
            service('logger'),
        ]);

    $services->set(TicketsAdminController::class)
        ->public()
        ->args([service(SplitPlanner::class)]);
};

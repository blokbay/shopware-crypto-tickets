<?php declare(strict_types=1);

namespace Blokbay\Tickets\Split;

use Blokbay\Payment\Service\BlokbayApi;
use Blokbay\Payment\Service\PaymentUpdater;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Replaces the PaymentUpdater service of the gateway plugin (same webhook URL, same keys, same order handling) with two additions:
 * the API client adds the revenue split to orders with tickets, and a paid split payment must have exactly the wallets and amounts
 * sent for the order before the order is marked as paid.
 */
class SplitPaymentUpdater extends PaymentUpdater
{
    /**
     * @param EntityRepository<OrderTransactionCollection> $transactionRepository
     */
    public function __construct(
        EntityRepository $transactionRepository,
        OrderTransactionStateHandler $stateHandler,
        SystemConfigService $config,
        private readonly SplitPlanner $planner,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct($transactionRepository, $stateHandler, $config);
    }

    public function api(?string $salesChannelId): BlokbayApi
    {
        $base = $this->config('apiBase', $salesChannelId);

        return new SplitApi($this->config('secretKey', $salesChannelId), $base !== '' ? $base : BlokbayApi::DEFAULT_BASE, $this->planner, $this->logger);
    }

    /** @param array<string, mixed> $p */
    public function apply(array $p, Context $context): string
    {
        $id = \is_string($p['id'] ?? null) ? $p['id'] : '';
        $known = $id !== '' ? $this->planner->payment($id) : null;
        if (($p['status'] ?? '') === 'paid' && $known !== null) {
            $got = Plan::paymentRecipients($p);
            $ok = $known['mode'] === 'split'
                ? $got !== null && $got === Plan::recipients(\is_array($known['plan']['recipients'] ?? null) ? $known['plan']['recipients'] : [])
                : $got === null;
            if (!$ok) {
                $this->logger->warning('Blokbay Crypto Tickets: the payment does not match the order (amount or wallets); the order was not changed.');

                return 'split mismatch';
            }
        }
        $res = parent::apply($p, $context);
        if ($known !== null && ($res === 'paid' || $res === 'already paid')) {
            $this->planner->markPaid($id);
        }

        return $res;
    }
}

<?php declare(strict_types=1);

namespace Blokbay\Tickets\Split;

use Blokbay\Payment\Service\BlokbayApi;
use Psr\Log\LoggerInterface;

/**
 * Blokbay API client of the gateway plugin with the revenue split added: when an order contains tickets with shares, the payment is
 * created with the "split" field (each wallet is paid in the same transaction). When the order cannot be split (below 10 USD, a share
 * below 1 USD, more than 7 wallets, split not active on the account), it is paid in full to the wallet of the Blokbay account and the
 * parts to pay by hand are recorded for the summary. Everything else is the client of the gateway, unchanged.
 */
class SplitApi extends BlokbayApi
{
    public function __construct(
        string $secretKey,
        string $base,
        private readonly SplitPlanner $planner,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct($secretKey, $base);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createPayment(array $data, string $idempotencyKey = ''): array
    {
        // Payments of the gateway plugin (and of the renewal links of Blokbay Crypto Subscriptions) use "sw-<transaction id>-...".
        if (!preg_match('/^sw-([0-9a-f]{32})-/', $idempotencyKey, $m) || !\is_string($data['amount'] ?? null)) {
            return parent::createPayment($data, $idempotencyKey);
        }
        $txId = $m[1];
        $prep = $this->planner->prepare($txId, $data['amount']);
        if ($prep === null) {
            return parent::createPayment($data, $idempotencyKey);
        }
        $plan = $prep['plan'];
        $reason = $plan['mode'] === 'manual' ? (string) $plan['error'] : '';
        if ($plan['mode'] === 'split' && $this->planner->splitOff()) {
            $reason = 'split_unavailable';
        }
        if ($plan['mode'] === 'split' && $reason === '') {
            $split = Plan::apiSplit($plan, $prep['dec']);
            $res = parent::createPayment($data + ['split' => $split], $idempotencyKey . '-s' . substr(md5((string) json_encode($split)), 0, 10));
            if (\is_string($res['id'] ?? null) && Plan::paymentRecipients($res) === Plan::recipients($split)) {
                $this->planner->markSplit(true);
                $this->planner->recordPayment($res['id'], $txId, $prep['orderId'], $prep['currency'], $prep['total'], Plan::stored($plan, $prep['dec'], true, '', $prep['main']));

                return $res;
            }
            $reason = \is_string($res['error'] ?? null) ? $res['error'] : 'mismatch';
            if ($reason === 'split_unavailable') {
                $this->planner->markSplit(false);
            }
            $this->logger->warning('Blokbay Crypto Tickets: order not split (' . $reason . ')');
            if (!\in_array($reason, Plan::TOLERATED, true)) {
                return \is_string($res['error'] ?? null) ? $res : ['error' => 'split_mismatch', '_code' => 502];
            }
        }
        if ($reason !== '' && $this->planner->setting('fallback', $prep['salesChannelId']) === 'refuse') {
            $this->logger->warning('Blokbay Crypto Tickets: crypto payment refused for an order that cannot be split (' . $reason . ')');

            return ['error' => 'split_refused_' . $reason, '_code' => 400];
        }
        $res = parent::createPayment($data, $idempotencyKey);
        if (\is_string($res['id'] ?? null)) {
            $this->planner->recordPayment($res['id'], $txId, $prep['orderId'], $prep['currency'], $prep['total'], Plan::stored($plan, $prep['dec'], false, $reason, $prep['main']));
        }

        return $res;
    }
}

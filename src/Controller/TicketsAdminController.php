<?php declare(strict_types=1);

namespace Blokbay\Tickets\Controller;

use Blokbay\Tickets\Split\Shares;
use Blokbay\Tickets\Split\SplitPlanner;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Administration API of the "Crypto ticket split" tab of the product and of the summary per event.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class TicketsAdminController
{
    public function __construct(private readonly SplitPlanner $planner)
    {
    }

    #[Route(path: '/api/_action/blokbay-tickets/shares/{productId}', name: 'api.action.blokbay_tickets.shares.get', defaults: ['_acl' => ['product:read']], methods: ['GET'])]
    public function get(string $productId): JsonResponse
    {
        if (!Uuid::isValid($productId)) {
            return new JsonResponse(['errors' => [['row' => 0, 'code' => 'other']]], 400);
        }
        $own = $this->planner->shares($productId);
        $parent = $this->planner->parentId($productId);
        $inherited = $parent !== null ? $this->planner->shares($parent) : null;

        return new JsonResponse([
            'own' => $own !== null ? self::view($own) : null,
            'inherited' => $inherited !== null ? self::view($inherited) + ['product' => $this->planner->productName($parent)] : null,
            'splitState' => $this->planner->splitState(),
            'mainWallet' => $this->planner->mainWallet(null),
        ]);
    }

    #[Route(path: '/api/_action/blokbay-tickets/shares/{productId}', name: 'api.action.blokbay_tickets.shares.save', defaults: ['_acl' => ['product:update']], methods: ['POST'])]
    public function save(string $productId, Request $request): JsonResponse
    {
        if (!Uuid::isValid($productId) || $this->planner->productName($productId) === '' && $this->planner->parentId($productId) === null) {
            return new JsonResponse(['errors' => [['row' => 0, 'code' => 'other']]], 400);
        }
        $body = json_decode((string) $request->getContent(), true);
        $body = \is_array($body) ? $body : [];
        $partners = [];
        foreach (\is_array($body['partners'] ?? null) ? $body['partners'] : [] as $p) {
            if (\is_array($p)) {
                $partners[] = ['name' => self::str($p['name'] ?? ''), 'wallet' => self::str($p['wallet'] ?? ''), 'share' => self::str($p['share'] ?? '')];
            }
        }
        $res = Shares::normalize(['organizer_name' => self::str($body['organizerName'] ?? ''), 'organizer_wallet' => self::str($body['organizerWallet'] ?? ''), 'partners' => $partners]);
        if ($res['config'] === null) {
            return new JsonResponse(['errors' => $res['errors']], 400);
        }
        $event = self::str($body['event'] ?? '');
        $cfg = $res['config'];
        if ($event === '' && $cfg['partners'] === [] && $cfg['organizer_wallet'] === '' && $cfg['organizer_name'] === '') {
            $this->planner->deleteShares($productId);

            return new JsonResponse(['own' => null]);
        }
        $this->planner->saveShares($productId, $event, $cfg);

        return new JsonResponse(['own' => self::view(['config' => $cfg, 'event' => Shares::clean_name($event)])]);
    }

    #[Route(path: '/api/_action/blokbay-tickets/shares/{productId}', name: 'api.action.blokbay_tickets.shares.delete', defaults: ['_acl' => ['product:update']], methods: ['DELETE'])]
    public function delete(string $productId): JsonResponse
    {
        if (Uuid::isValid($productId)) {
            $this->planner->deleteShares($productId);
        }

        return new JsonResponse(['own' => null]);
    }

    #[Route(path: '/api/_action/blokbay-tickets/summary', name: 'api.action.blokbay_tickets.summary', defaults: ['_acl' => ['order:read']], methods: ['GET'])]
    public function summary(Request $request): JsonResponse
    {
        $days = (int) $request->query->get('days', '90');

        return new JsonResponse($this->planner->summary(\in_array($days, [30, 90, 365, 0], true) ? $days : 90) + ['splitState' => $this->planner->splitState()]);
    }

    /**
     * @param array{config: array<string, mixed>, event: string} $s
     * @return array<string, mixed>
     */
    private static function view(array $s): array
    {
        $c = $s['config'];
        $partners = [];
        $sum = 0;
        foreach (\is_array($c['partners'] ?? null) ? $c['partners'] : [] as $p) {
            $sum += (int) $p['bps'];
            $partners[] = ['name' => (string) $p['name'], 'wallet' => (string) $p['wallet'], 'share' => Shares::pct((int) $p['bps'])];
        }

        return ['event' => $s['event'], 'organizerName' => (string) ($c['organizer_name'] ?? ''), 'organizerWallet' => (string) ($c['organizer_wallet'] ?? ''), 'partners' => $partners, 'rest' => Shares::pct(10000 - $sum)];
    }

    private static function str(mixed $v): string
    {
        return \is_scalar($v) ? trim((string) $v) : '';
    }
}

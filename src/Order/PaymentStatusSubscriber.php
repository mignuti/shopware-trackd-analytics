<?php

declare(strict_types=1);

namespace Mignuti\TrackdAnalytics\Order;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Mignuti\TrackdAnalytics\Support\Settings;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Payment status sync (only with an API key, only for orders whose purchase was reported): when the payment
 * transaction of an order changes to paid / cancelled / failed / chargeback / refunded / refunded_partially, PATCH
 * <server>/api/v1/websites/<id>/orders/<order number> with { status } or { status, refunded_amount }.
 *
 * Only the LATEST transaction of an order counts (same rule as Purchase::transactionState): when a customer
 * switches the payment method, the old transaction stays behind, and a late webhook for it (e.g. "cancelled")
 * must not overwrite the status of the new, paid one.
 *
 * Partial refunds: Shopware keeps refunds as order_transaction_capture_refund entities below the captures of a
 * transaction. refunded_amount = sum of the refunds in state "completed" (absolute value, so sending it again is
 * harmless). The transaction may switch to refunded_partially before the refund itself is completed, so the sum is
 * also re-sent when a refund of the latest transaction changes to "completed". Payment extensions that set
 * refunded_partially without refund entities have no amount → nothing is sent (the status stays "paid").
 *
 * Short timeout, no redirects (the API key never goes to another host), errors are only logged — the
 * state change in Shopware is never blocked.
 */
final class PaymentStatusSubscriber implements EventSubscriberInterface
{
    private const REFUND_ENTITY = 'order_transaction_capture_refund';

    private ?ClientInterface $client;

    public function __construct(
        private readonly Settings $settings,
        private readonly EntityRepository $transactionRepository,
        private readonly LoggerInterface $logger,
        ?ClientInterface $client = null,
    ) {
        $this->client = $client;
    }

    public static function getSubscribedEvents(): array
    {
        return [StateMachineTransitionEvent::class => 'onTransition'];
    }

    /**
     * @param float|null $refunded sum of the completed refunds (only used for refunded_partially)
     * @return array<string, mixed>|null body for the API, null = nothing to report
     */
    public static function bodyFor(string $toState, float $total, ?float $refunded = null): ?array
    {
        return match ($toState) {
            'paid', 'paid_partially' => ['status' => 'paid'],
            'cancelled', 'failed', 'chargeback' => ['status' => 'cancelled'],
            'refunded'                => ['status' => 'paid', 'refunded_amount' => \round($total, 2)],
            'refunded_partially'      => $refunded !== null && $refunded > 0
                ? ['status' => 'paid', 'refunded_amount' => \round(\min($refunded, $total), 2)]
                : null,
            default                   => null,
        };
    }

    public function onTransition(StateMachineTransitionEvent $event): void
    {
        $entity = $event->getEntityName();
        if ($entity !== 'order_transaction' && $entity !== self::REFUND_ENTITY) {
            return;
        }
        $toState = $event->getToPlace()->getTechnicalName();
        if ($entity === self::REFUND_ENTITY && $toState !== 'completed') {
            return;
        }
        try {
            $transaction = $this->loadTransaction($entity, $event->getEntityId(), $event->getContext());
            if (!$transaction instanceof OrderTransactionEntity || ($order = $transaction->getOrder()) === null) {
                return;
            }
            if (empty(($order->getCustomFields() ?? [])[Purchase::FLAG])) {
                return; // purchase never reported (test order, revenue off, before installing the plugin)
            }
            $latest = Purchase::latestTransaction($order);
            if ($latest === null || $latest->getId() !== $transaction->getId()) {
                return; // an older, abandoned transaction of this order (customer switched the payment method)
            }
            $s = $this->settings->forSalesChannel($order->getSalesChannelId());
            if ($s === null || !$s['revenue'] || $s['apiKey'] === '') {
                return;
            }
            if ($entity === self::REFUND_ENTITY) {
                // a refund was completed: report the new sum, unless the transaction is fully refunded anyway
                $state   = (string) $transaction->getStateMachineState()?->getTechnicalName();
                $toState = $state === 'refunded' ? 'refunded' : 'refunded_partially';
            }
            $body = self::bodyFor($toState, $order->getAmountTotal(), self::refundedSum($transaction, $entity === self::REFUND_ENTITY ? $event->getEntityId() : null));
            if ($body === null) {
                return;
            }
            $url = $s['server'] . '/api/v1/websites/' . \rawurlencode($s['websiteId']) . '/orders/' . \rawurlencode((string) $order->getOrderNumber());
            $response = $this->client()->request('PATCH', $url, [
                'headers'         => ['Authorization' => 'Bearer ' . $s['apiKey'], 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
                'body'            => \json_encode($body, \JSON_THROW_ON_ERROR),
                'timeout'         => 3,
                'connect_timeout' => 2,
                'allow_redirects' => false,
                'http_errors'     => false,
            ]);
            if ($response->getStatusCode() >= 300) {
                $this->logger->warning('trackd.one: payment status sync answered {code}', ['code' => $response->getStatusCode(), 'order' => $order->getOrderNumber()]);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('trackd.one: payment status sync failed: {message}', ['message' => $e->getMessage()]);
        }
    }

    /** The transaction (with its order, all transactions of the order and its refunds) the event belongs to. */
    private function loadTransaction(string $entity, string $id, Context $context): ?OrderTransactionEntity
    {
        $criteria = $entity === self::REFUND_ENTITY
            ? (new Criteria())->addFilter(new EqualsFilter('captures.refunds.id', $id))->setLimit(1)
            : new Criteria([$id]);
        $criteria->addAssociation('stateMachineState');
        $criteria->addAssociation('order');
        $criteria->getAssociation('order.transactions')->addSorting(new FieldSorting('createdAt', FieldSorting::ASCENDING));
        $criteria->addAssociation('captures.refunds.stateMachineState');
        $transaction = $this->transactionRepository->search($criteria, $context)->first();

        return $transaction instanceof OrderTransactionEntity ? $transaction : null;
    }

    /**
     * Sum of the completed refunds of all captures of the transaction, null = no completed refund.
     * $completing = the refund that is changing to "completed" right now (its new state may not be loaded yet).
     */
    private static function refundedSum(OrderTransactionEntity $transaction, ?string $completing): ?float
    {
        $sum   = 0.0;
        $found = false;
        foreach ($transaction->getCaptures() ?? [] as $capture) {
            foreach ($capture->getRefunds() ?? [] as $refund) {
                if ($refund->getId() === $completing || $refund->getStateMachineState()?->getTechnicalName() === 'completed') {
                    $sum  += $refund->getAmount()->getTotalPrice();
                    $found = true;
                }
            }
        }

        return $found ? $sum : null;
    }

    private function client(): ClientInterface
    {
        return $this->client ??= new Client();
    }
}

<?php

declare(strict_types=1);

namespace Mignuti\TrackdAnalytics\Order;

use Mignuti\TrackdAnalytics\Storefront\StorefrontSubscriber;
use Mignuti\TrackdAnalytics\Support\Settings;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * The purchase for the order confirmation page — once per order: { amount, currency, order_id, status, items }.
 * No customer data (no name, address, e-mail, customer number). After handing it out, the order gets
 * customFields.trackd_reported = true, so a reload of the confirmation page does not send it again
 * (trackd.one also counts every order number only once).
 */
final class Purchase
{
    public const FLAG      = 'trackd_reported';
    private const MAX_ITEMS = 50; // trackd.one stores up to 50 order lines

    public function __construct(private readonly EntityRepository $orderRepository)
    {
    }

    /**
     * @param list<string> $ignore e-mail addresses / @domains of test orders
     * @return array{amount: float, currency: string, order_id: string, status: string, items: list<array<string, mixed>>}|null
     */
    public function once(OrderEntity $order, SalesChannelContext $context, array $ignore): ?array
    {
        $custom = $order->getCustomFields() ?? [];
        if (!empty($custom[self::FLAG])) {
            return null;
        }
        $customer = $order->getOrderCustomer();
        if ($customer !== null && Settings::isIgnoredEmail((string) $customer->getEmail(), $ignore)) {
            return null;
        }
        $state = self::transactionState($order);
        if (\in_array($state, ['cancelled', 'failed'], true)) {
            return null; // not a purchase
        }
        $amount = \round($order->getAmountTotal(), 2);
        if ($amount <= 0) {
            return null;
        }

        $payload = [
            'amount'   => $amount,
            'currency' => $order->getCurrency()?->getIsoCode() ?? $context->getCurrency()->getIsoCode(),
            'order_id' => (string) $order->getOrderNumber(),
            'status'   => self::status($state),
            'items'    => self::items($order),
        ];

        $context->getContext()->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($order, $custom): void {
            $this->orderRepository->update([[
                'id'           => $order->getId(),
                'customFields' => [self::FLAG => true] + $custom,
            ]], $system);
        });

        return $payload;
    }

    /**
     * The latest payment transaction of the order (by createdAt) or null. When a customer switches the payment
     * method, Shopware adds a new transaction; only the newest one describes the payment.
     */
    public static function latestTransaction(OrderEntity $order): ?OrderTransactionEntity
    {
        $latest = null;
        foreach ($order->getTransactions() ?? [] as $t) {
            if ($latest === null || $t->getCreatedAt() > $latest->getCreatedAt()) {
                $latest = $t;
            }
        }

        return $latest instanceof OrderTransactionEntity ? $latest : null;
    }

    /** Technical name of the latest payment transaction state ('open', 'paid', …) or ''. */
    public static function transactionState(OrderEntity $order): string
    {
        return (string) self::latestTransaction($order)?->getStateMachineState()?->getTechnicalName();
    }

    /**
     * 'paid' only when the latest transaction is paid, partially paid or authorized. Every other state (open,
     * in_progress, unconfirmed, reminded …) is 'pending' — prepayment and invoice, but also PayPal, SEPA, Klarna or
     * cash on delivery that are not confirmed yet. The payment status sync reports "paid" once the money arrives.
     */
    public static function status(string $state): string
    {
        return \in_array($state, ['paid', 'paid_partially', 'authorized'], true) ? 'paid' : 'pending';
    }

    /**
     * Product lines only. Prices are gross like the order total (amountTotal): for customer groups that see net
     * prices (B2B, taxStatus "net") the unit price is net, so the calculated taxes of the line are added.
     *
     * @return list<array{id: string, name: string, price: float, quantity: int}>
     */
    private static function items(OrderEntity $order): array
    {
        $net   = $order->getPrice()->getTaxStatus() === CartPrice::TAX_STATE_NET;
        $items = [];
        foreach ($order->getLineItems() ?? [] as $line) {
            if ($line->getType() !== LineItem::PRODUCT_LINE_ITEM_TYPE || \count($items) >= self::MAX_ITEMS) {
                continue;
            }
            $payload  = $line->getPayload() ?? [];
            $number   = \is_string($payload['productNumber'] ?? null) ? $payload['productNumber'] : (string) $line->getReferencedId();
            $quantity = \max(1, $line->getQuantity());
            $price    = $line->getUnitPrice();
            $calc     = $line->getPrice();
            if ($net && $calc !== null) {
                $price = ($calc->getTotalPrice() + $calc->getCalculatedTaxes()->getAmount()) / $quantity;
            }
            $items[] = [
                'id'       => \mb_substr($number, 0, 100),
                'name'     => StorefrontSubscriber::clean((string) $line->getLabel()),
                'price'    => \round($price, 2),
                'quantity' => $quantity,
            ];
        }

        return $items;
    }
}

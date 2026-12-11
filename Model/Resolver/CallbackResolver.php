<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Resolver;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;
use Superpayments\SuperPayment\Gateway\Config\Config;
use Superpayments\SuperPayment\Gateway\Service\SearchPaymentService;
use Superpayments\SuperPayment\Model\PaymentUpdate;
use Throwable;

/**
 * Handles the shopper returning to a headless storefront from the Super Payments page.
 *
 * The order number alone does not let a caller change an order. A FAILURE or CANCEL
 * callback is acted on only when the caller owns the order (a customer token for the
 * order's customer, or the masked ID of the cart the order was placed from), or when
 * Super Payments itself reports that every payment for the order was unsuccessful.
 * The second route serves storefronts that send only the order number.
 *
 * Every refusal returns the same `success: false`, so the response does not reveal
 * which order numbers exist or which belong to Super Payments.
 */
class CallbackResolver implements ResolverInterface
{
    private const STATUS_SUCCESS = 'SUCCESS';
    private const STATUS_FAILURE = 'FAILURE';
    private const STATUS_CANCEL = 'CANCEL';

    private const UNSUCCESSFUL_PAYMENT_STATUSES = [
        PaymentUpdate::STATUS_CANCELED,
        PaymentUpdate::STATUS_FAILED,
        PaymentUpdate::STATUS_ABANDONED,
    ];

    /** @var OrderRepositoryInterface $orderRepository */
    private $orderRepository;

    /** @var CartRepositoryInterface */
    private $quoteRepository;

    /** @var Config $config */
    private $config;

    /** @var LoggerInterface */
    private $logger;

    /** @var ManagerInterface */
    private $eventManager;

    /** @var SearchCriteriaBuilder $searchCriteriaBuilder */
    private $searchCriteriaBuilder;

    /** @var QuoteIdToMaskedQuoteIdInterface */
    private $quoteIdToMaskedQuoteId;

    /** @var SearchPaymentService */
    private $searchPaymentService;

    public function __construct(
        OrderRepositoryInterface $orderRepository,
        CartRepositoryInterface $quoteRepository,
        ManagerInterface $eventManager,
        Config $config,
        LoggerInterface $logger,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        QuoteIdToMaskedQuoteIdInterface $quoteIdToMaskedQuoteId,
        SearchPaymentService $searchPaymentService
    ) {
        $this->orderRepository = $orderRepository;
        $this->quoteRepository = $quoteRepository;
        $this->eventManager = $eventManager;
        $this->config = $config;
        $this->logger = $logger;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
        $this->quoteIdToMaskedQuoteId = $quoteIdToMaskedQuoteId;
        $this->searchPaymentService = $searchPaymentService;
    }

    /**
     * @inheritdoc
     */
    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ) {
        if (empty($args['input']['order_number'])) {
            throw new GraphQlInputException(__('"Order Number" value should be specified'));
        }

        if (empty($args['input']['callback_status'])) {
            throw new GraphQlInputException(__('"Callback Status" value should be specified'));
        }

        $orderIncrementId = (string) $args['input']['order_number'];
        $callbackStatus = (string) $args['input']['callback_status'];
        $maskedCartId = isset($args['input']['cart_id']) ? (string) $args['input']['cart_id'] : null;

        $storeId = (int) $context->getExtensionAttributes()->getStore()->getId();
        $this->config->setStoreId($storeId);
        if (!$this->config->isActive()) {
            return ['success' => false];
        }

        $order = $this->getOrder($orderIncrementId, $storeId);
        if ($order === null || $order->getPayment()->getMethod() !== Config::PAYMENT_CODE) {
            return ['success' => false];
        }

        $isOwner = $this->isOrderOwner($order, $context, $maskedCartId);

        switch ($callbackStatus) {
            case self::STATUS_SUCCESS:
                // The success callback only records an order comment for the merchant.
                // Callers that cannot show they own the order get the same answer
                // without the comment being written.
                if ($isOwner) {
                    $this->processSuccess($order);
                }
                return ['success' => true];
            case self::STATUS_FAILURE:
                return ['success' => $this->processUnsuccessful(
                    $order,
                    $isOwner,
                    'Customer has completed checkout. Super Payment was not successful. Order canceled.'
                )];
            case self::STATUS_CANCEL:
                return ['success' => $this->processUnsuccessful(
                    $order,
                    $isOwner,
                    'Customer has completed checkout. Super Payment was not completed / cancel by customer.'
                    . ' Order canceled.'
                )];
        }

        return ['success' => false];
    }

    private function getOrder(string $orderIncrementId, int $storeId): ?OrderInterface
    {
        try {
            $searchCriteria = $this->searchCriteriaBuilder
                ->addFilter('increment_id', $orderIncrementId, 'eq')
                ->addFilter('store_id', $storeId, 'eq')
                ->create();

            $orderList = $this->orderRepository->getList($searchCriteria);
            $items = $orderList->getItems();

            return !empty($items) ? reset($items) : null;
        } catch (NoSuchEntityException $e) {
            return null;
        }
    }

    /**
     * A caller owns the order when its customer token belongs to the order's customer,
     * or when it supplies the masked ID of the cart the order was placed from. The masked
     * cart ID is a random value only the shopper's storefront holds, so it is the proof
     * available for guest orders.
     *
     * @param OrderInterface $order
     * @param ContextInterface $context
     * @param string|null $maskedCartId
     * @return bool
     */
    private function isOrderOwner(OrderInterface $order, ContextInterface $context, ?string $maskedCartId): bool
    {
        $orderCustomerId = (int) $order->getCustomerId();
        if ($orderCustomerId > 0
            && (int) $context->getUserType() === UserContextInterface::USER_TYPE_CUSTOMER
            && (int) $context->getUserId() === $orderCustomerId
        ) {
            return true;
        }

        if ($maskedCartId === null || $maskedCartId === '' || !$order->getQuoteId()) {
            return false;
        }

        try {
            $orderMaskedCartId = (string) $this->quoteIdToMaskedQuoteId->execute((int) $order->getQuoteId());
        } catch (NoSuchEntityException $e) {
            return false;
        }

        return $orderMaskedCartId !== '' && hash_equals($orderMaskedCartId, $maskedCartId);
    }

    /**
     * Asks Super Payments whether the order's payments all ended without taking money.
     *
     * Any payment that succeeded, or is still pending or delayed, means the shopper may
     * yet pay, so the answer is no. So is a failed lookup, an empty result, or a result
     * spanning more than one page.
     *
     * @param OrderInterface $order
     * @return bool
     */
    private function isPaymentUnsuccessful(OrderInterface $order): bool
    {
        try {
            $result = $this->searchPaymentService->execute(['order' => $order]);
        } catch (Throwable $e) {
            $this->logger->warning(
                '[SuperPayments] GraphQL callback could not look up payments for order '
                . $order->getIncrementId() . ': ' . $e->getMessage()
            );
            return false;
        }

        $items = $result->getData('items');
        if (!is_array($items) || $result->getData('hasNext')) {
            return false;
        }

        $matched = 0;
        foreach ($items as $item) {
            if (!is_array($item) || ($item['externalReference'] ?? null) !== $order->getIncrementId()) {
                continue;
            }
            if (!in_array($item['transactionStatus'] ?? null, self::UNSUCCESSFUL_PAYMENT_STATUSES, true)) {
                return false;
            }
            $matched++;
        }

        return $matched > 0;
    }

    private function processSuccess(OrderInterface $order): void
    {
        if ($this->config->isDebugEnabled()) {
            $this->logger->info(
                '[SuperPayments] Success page' .
                'Order State: ' . $order->getState() .
                'Order Status: ' . $order->getState()
            );
        }

        if ($order->getState() == Order::STATE_PENDING_PAYMENT
            || $order->getStatus() == Order::STATE_PENDING_PAYMENT
        ) {
            $order->addCommentToStatusHistory(
                __('Customer has returned to checkout success page. '
                    . 'Payment is delayed or Webhook not received.')
            );
        } elseif ($order->getState() == Order::STATE_CANCELED
            || $order->getStatus() == Order::STATE_CANCELED
        ) {
            $order->addCommentToStatusHistory(
                __('Order was canceled by administrator during payment step by customer. '
                    . 'Payment is now complete.')
            );
        } else {
            $order->addCommentToStatusHistory(
                'Customer has completed checkout. Payment successful. Redirecting to confirmation page.'
            );
        }
        $this->orderRepository->save($order);
    }

    /**
     * Cancels an order the shopper left unpaid and gives them their cart back.
     *
     * Only orders that are waiting for payment, in payment review or already canceled
     * are considered; any other state means the payment has moved on. Before anything
     * changes, the caller must own the order or Super Payments must confirm the payment
     * was unsuccessful. An order waiting for payment is then canceled. An order in
     * payment review is left for the payment webhook, and an already canceled order is
     * left as it is; both get the cart restored.
     *
     * @param OrderInterface $order
     * @param bool $isOwner
     * @param string $comment
     * @return bool
     */
    private function processUnsuccessful(OrderInterface $order, bool $isOwner, string $comment): bool
    {
        $state = $order->getState();
        $isCanceled = $order->isCanceled();
        if (!$isCanceled
            && $state !== Order::STATE_PENDING_PAYMENT
            && $state !== Order::STATE_PAYMENT_REVIEW
        ) {
            return false;
        }

        if (!$isOwner && !$this->isPaymentUnsuccessful($order)) {
            if ($this->config->isDebugEnabled()) {
                $this->logger->info(
                    '[SuperPayments] GraphQL callback refused for order ' . $order->getIncrementId()
                    . ': caller is not the owner and Super Payments does not report the payment as unsuccessful'
                );
            }
            return false;
        }

        if ($state === Order::STATE_PENDING_PAYMENT) {
            $order->cancel();
            if ($order->isCanceled()) {
                $order->addCommentToStatusHistory($comment);
                $this->orderRepository->save($order);
            }
        }

        $this->restoreQuote($order);

        return true;
    }

    private function restoreQuote(OrderInterface $order): bool
    {
        if ($order->getId()) {
            try {
                $quote = $this->quoteRepository->get($order->getQuoteId());
                $quote->setIsActive(1)->setReservedOrderId(null);
                $this->quoteRepository->save($quote);
                $this->eventManager->dispatch('restore_quote', ['order' => $order, 'quote' => $quote]);
                return true;
            } catch (NoSuchEntityException $e) {
                $this->logger->critical($e);
            }
        }

        return false;
    }
}

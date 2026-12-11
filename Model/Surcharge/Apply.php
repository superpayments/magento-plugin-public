<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Surcharge;

use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use Throwable;

class Apply
{
    public function __construct(private TaxRate $taxRate, private Calculator $calculator, private LoggerInterface $logger)
    {
    }

    public function execute(Order $order, array $data): bool
    {
        if (!array_key_exists('surchargeAmount', $data)) {
            return !$order->getData('superpayments_surcharge_reconciliation');
        }
        $money = $data['surchargeAmount'];
        try {
            if (!is_array($money)) {
                throw new \InvalidArgumentException('surchargeAmount must be an object.');
            }
            $transactionId = $data['transactionId'] ?? null;
            if (!is_string($transactionId) || trim($transactionId) === '') {
                throw new \InvalidArgumentException('Surcharge requires a non-empty transaction ID.');
            }
            if (($money['amount'] ?? null) === 0) {
                $this->calculator->validateMoney($money, (string) $order->getOrderCurrencyCode());
                $order->setData('superpayments_surcharge_reconciliation', null);
                return true;
            }
            $rate = $order->getData('superpayments_surcharge_rate');
            $rate = $rate === null ? $this->taxRate->requireRate((int) $order->getStoreId()) : (float) $rate;
            $amounts = $this->calculator->calculate(
                $money,
                (string) $order->getOrderCurrencyCode(),
                $rate,
                (float) $order->getBaseToOrderRate()
            );
            $recordedTransaction = $order->getPayment()->getAdditionalInformation('transactionId');
            if (Amount::gross($order) && $recordedTransaction
                && $recordedTransaction !== $transactionId
            ) {
                throw new \InvalidArgumentException('Surcharge already recorded for another transaction.');
            }
            foreach (['', 'base_'] as $prefix) {
                $subtotalInclTaxField = $prefix . 'subtotal_incl_tax';
                if ($order->getData($subtotalInclTaxField) !== null) {
                    continue;
                }
                $subtotal = (float) $order->getData($prefix . 'subtotal');
                $tax = (float) $order->getData($prefix . 'tax_amount');
                $shippingTax = (float) $order->getData($prefix . 'shipping_tax_amount');
                $order->setData($subtotalInclTaxField, $subtotal + $tax - $shippingTax);
            }
            $order->setTaxAmount($order->getTaxAmount() - (float) $order->getData('superpayments_surcharge_tax')
                + $amounts['superpayments_surcharge_tax']);
            $order->setBaseTaxAmount($order->getBaseTaxAmount() - (float) $order->getData('base_superpayments_surcharge_tax')
                + $amounts['base_superpayments_surcharge_tax']);
            $order->addData($amounts);
            $order->getPayment()->setAdditionalInformation('transactionId', $transactionId);
            $order->setData('superpayments_surcharge_reconciliation', null);
            return true;
        } catch (Throwable $e) {
            $order->setData('superpayments_surcharge_reconciliation', json_encode(['webhook' => $data, 'error' => $e->getMessage()]));
            if (!$order->isCanceled()) {
                $order->setState(Order::STATE_PAYMENT_REVIEW)->setStatus(Order::STATE_PAYMENT_REVIEW);
            }
            $order->addCommentToStatusHistory('Surcharge requires reconciliation: ' . $e->getMessage());
            $this->logger->critical('[SuperPayments] Surcharge requires reconciliation', [
                'order' => $order->getIncrementId(), 'exception' => $e,
            ]);
            return false;
        }
    }
}

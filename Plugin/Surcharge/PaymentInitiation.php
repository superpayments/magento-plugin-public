<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Plugin\Surcharge;

use Magento\Sales\Api\OrderRepositoryInterface;
use Superpayments\SuperPayment\Model\Surcharge\TaxRate;

class PaymentInitiation
{
    public function __construct(private TaxRate $taxRate, private OrderRepositoryInterface $orders)
    {
    }

    public function beforeExecute($subject, array $data): array
    {
        $order = $data['order'] ?? null;
        if ($order && $order->getData('superpayments_surcharge_rate') !== null) {
            return [$data];
        }
        $storeId = (int) ($order ? $order->getStoreId() : $data['store']->getId());
        $resolved = $this->taxRate->resolve($storeId);
        if ($resolved === null) {
            return [$data];
        }
        $rate = $resolved['rate'];
        if ($order && !$order->getPayment()->getAdditionalInformation('transactionId')) {
            $order->setData('superpayments_surcharge_rate', $rate);
            $this->orders->save($order);
        }
        return [$data];
    }
}

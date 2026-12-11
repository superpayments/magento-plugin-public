<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Plugin\Surcharge;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use Superpayments\SuperPayment\Model\Surcharge\Amount;

class RefundLimit
{
    public function __construct(private OrderResource $orders)
    {
    }

    public function afterCollectTotals($subject, $result)
    {
        $this->validate($subject);
        return $result;
    }

    public function aroundRefund($subject, callable $proceed, $creditmemo, $offlineRequested = false)
    {
        $order = $creditmemo->getOrder();
        if (!Amount::gross($order) && !$order->getData('superpayments_surcharge_reconciliation')) {
            return $proceed($creditmemo, $offlineRequested);
        }
        $db = $this->orders->getConnection();
        $db->beginTransaction();
        try {
            $fresh = $db->fetchRow($db->select()->from($this->orders->getMainTable())
                ->where('entity_id = ?', $order->getId())->forUpdate(true));
            foreach (['total_refunded', 'base_total_refunded', 'total_paid', 'base_total_paid',
                'tax_refunded', 'base_tax_refunded', 'superpayments_surcharge_reconciliation'] as $field) {
                $order->setData($field, $fresh[$field]);
            }
            $this->validate($creditmemo);
            $result = $proceed($creditmemo, $offlineRequested);
            $db->commit();
            return $result;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private function validate($creditmemo): void
    {
        $order = $creditmemo->getOrder();
        if ($order->getData('superpayments_surcharge_reconciliation')) {
            throw new LocalizedException(__('Resolve the Super Payments surcharge before refunding this order.'));
        }
        if (!Amount::gross($order)) {
            return;
        }
        foreach (['', 'base_'] as $prefix) {
            $available = max(0, (float) $order->getData($prefix . 'total_paid')
                - Amount::gross($order, $prefix)
                - (float) $order->getData($prefix . 'total_refunded'));
            if (round((float) $creditmemo->getData($prefix . 'grand_total'), 2) > round($available, 2)) {
                throw new LocalizedException(__('Payment Surcharge is non-refundable. Reduce the refund adjustment.'));
            }
        }
    }
}

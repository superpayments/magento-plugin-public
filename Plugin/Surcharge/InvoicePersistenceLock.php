<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Plugin\Surcharge;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use Superpayments\SuperPayment\Model\Surcharge\Amount;
use Superpayments\SuperPayment\Model\Surcharge\InvoiceAllocation;

class InvoicePersistenceLock
{
    public function __construct(private OrderResource $orders, private InvoiceAllocation $allocation)
    {
    }

    public function aroundSave($resource, callable $proceed, $invoice)
    {
        $order = $invoice->getOrder();
        if (!Amount::gross($order)) {
            return $proceed($invoice);
        }
        $db = $this->orders->getConnection();
        $db->beginTransaction();
        try {
            $db->fetchOne($db->select()->from($this->orders->getMainTable(), 'entity_id')
                ->where('entity_id = ?', $order->getId())->forUpdate(true));
            if (!$invoice->getId() && !$invoice->isCanceled()) {
                $totals = $this->allocation->totals($order);
                $hasFee = Amount::gross($invoice) > 0;
                if ($hasFee === ((float) $totals['gross'] > 0)) {
                    throw new LocalizedException(__(
                        'The surcharge invoice allocation changed. Reload the order and recreate the invoice.'
                    ));
                }
            }
            $result = $proceed($invoice);
            $db->commit();
            return $result;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}

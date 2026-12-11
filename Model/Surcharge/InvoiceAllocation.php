<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Surcharge;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\ResourceModel\Order\Invoice as InvoiceResource;

class InvoiceAllocation
{
    public function __construct(private InvoiceResource $resource)
    {
    }

    public function totals(Order $order, $excludeId = null): array
    {
        $select = $this->resource->getConnection()->select()->from($this->resource->getMainTable(), [
            'gross' => 'SUM(COALESCE(superpayments_surcharge_net, 0) + COALESCE(superpayments_surcharge_tax, 0))',
            'tax' => 'SUM(superpayments_surcharge_tax)',
            'base_gross' => 'SUM(COALESCE(base_superpayments_surcharge_net, 0) + COALESCE(base_superpayments_surcharge_tax, 0))',
            'base_tax' => 'SUM(base_superpayments_surcharge_tax)',
        ])->where('order_id = ?', $order->getId())->where('state != ?', Invoice::STATE_CANCELED);
        if ($excludeId) {
            $select->where('entity_id != ?', $excludeId);
        }
        return $this->resource->getConnection()->fetchRow($select);
    }
}

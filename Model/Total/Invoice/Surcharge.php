<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Total\Invoice;

use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Invoice\Total\AbstractTotal;
use Superpayments\SuperPayment\Model\Surcharge\Amount;
use Superpayments\SuperPayment\Model\Surcharge\InvoiceAllocation;

class Surcharge extends AbstractTotal
{
    private const AMOUNT_FIELDS = [
        'superpayments_surcharge_net',
        'superpayments_surcharge_tax',
        'base_superpayments_surcharge_net',
        'base_superpayments_surcharge_tax',
    ];

    public function __construct(private InvoiceAllocation $allocation, array $data = [])
    {
        parent::__construct($data);
    }

    public function collect(Invoice $invoice)
    {
        $order = $invoice->getOrder();
        if (!Amount::gross($order)) {
            return $this;
        }
        $allocated = $this->allocation->totals($order, $invoice->getId());
        $include = !$invoice->isCanceled() && !(float) $allocated['gross'] && $invoice->getTotalQty() > 0;
        foreach (self::AMOUNT_FIELDS as $field) {
            $invoice->setData($field, $include ? $order->getData($field) : 0);
        }
        $invoice->setData('superpayments_surcharge_rate', $include ? $order->getData('superpayments_surcharge_rate') : null);
        $invoice->setTaxAmount($invoice->getTaxAmount() + (float) $invoice->getData('superpayments_surcharge_tax'));
        $invoice->setBaseTaxAmount($invoice->getBaseTaxAmount() + (float) $invoice->getData('base_superpayments_surcharge_tax'));
        $invoice->setGrandTotal($invoice->getGrandTotal() + Amount::gross($invoice));
        $invoice->setBaseGrandTotal($invoice->getBaseGrandTotal() + Amount::gross($invoice, 'base_'));
        return $this;
    }
}

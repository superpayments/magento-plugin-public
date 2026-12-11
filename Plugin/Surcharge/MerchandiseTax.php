<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Plugin\Surcharge;

use Magento\Sales\Model\Order\Creditmemo;
use Superpayments\SuperPayment\Model\Surcharge\Amount;
use Superpayments\SuperPayment\Model\Surcharge\InvoiceAllocation;

class MerchandiseTax
{
    public function __construct(private InvoiceAllocation $allocation)
    {
    }

    public function aroundCollect($subject, callable $proceed, $document)
    {
        $order = $document->getOrder();
        if (!Amount::gross($order)) {
            return $proceed($document);
        }
        $allocated = $this->allocation->totals($order);
        $original = [];
        $invoice = $document instanceof Creditmemo ? $document->getInvoice() : null;
        $invoiceOriginal = [];
        foreach (['' => 'tax', 'base_' => 'base_tax'] as $prefix => $key) {
            $field = $prefix . 'tax_amount';
            $invoiced = $prefix . 'tax_invoiced';
            $original[$field] = $order->getData($field);
            $original[$invoiced] = $order->getData($invoiced);
            $order->setData($field, (float) $original[$field] - (float) $order->getData($prefix . 'superpayments_surcharge_tax'));
            $order->setData($invoiced, max(0, (float) $original[$invoiced] - (float) $allocated[$key]));
            if ($invoice) {
                $invoiceOriginal[$field] = $invoice->getData($field);
                $invoice->setData($field, (float) $invoiceOriginal[$field]
                    - (float) $invoice->getData($prefix . 'superpayments_surcharge_tax'));
            }
        }
        try {
            return $proceed($document);
        } finally {
            $order->addData($original);
            if ($invoice) {
                $invoice->addData($invoiceOriginal);
            }
        }
    }
}

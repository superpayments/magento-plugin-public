<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Plugin\Surcharge;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order\Invoice;
use Superpayments\SuperPayment\Model\Surcharge\Amount;

class InvoiceRegistration
{
    public function beforeRegister(Invoice $invoice): void
    {
        if ($invoice->getOrder()->getData('superpayments_surcharge_reconciliation')) {
            throw new LocalizedException(__('Resolve the Super Payments surcharge before invoicing this order.'));
        }
        if (!$invoice->getId() && Amount::gross($invoice->getOrder())) {
            $invoice->collectTotals();
        }
    }
}

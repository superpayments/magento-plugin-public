<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Plugin\Surcharge;

use Superpayments\SuperPayment\Model\Surcharge\Amount;

class InvoicePaid
{
    public function afterPay($invoice, $result)
    {
        $order = $invoice->getOrder();
        $payment = $order->getPayment();
        if (Amount::gross($order)
            && $payment->getAdditionalInformation('transactionStatus') === 'PaymentSuccess'
        ) {
            // The provider collected the full payment before partial/manual invoices were created.
            $order->setTotalPaid($order->getGrandTotal())->setBaseTotalPaid($order->getBaseGrandTotal());
            $payment->setAmountPaid($order->getGrandTotal())->setBaseAmountPaid($order->getBaseGrandTotal());
        }
        return $result;
    }
}

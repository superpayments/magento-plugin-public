<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Plugin\Surcharge;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;

class TaxBreakdown
{
    public function afterGetCalculatedTaxes($subject, array $result, $source): array
    {
        if (($source instanceof Order || $source instanceof Invoice)
            && (float) $source->getData('superpayments_surcharge_tax') > 0
        ) {
            $result[] = [
                'tax_amount' => (float) $source->getData('superpayments_surcharge_tax'),
                'base_tax_amount' => (float) $source->getData('base_superpayments_surcharge_tax'),
                'title' => (string) __('Payment Surcharge VAT'),
                'percent' => (float) $source->getData('superpayments_surcharge_rate'),
            ];
        }
        return $result;
    }
}

<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Plugin\Surcharge;

use Magento\Framework\Math\CalculatorFactory;
use Magento\Sales\Model\Order\Invoice;
use Superpayments\SuperPayment\Model\Surcharge\Amount;
use WeakMap;

class CollectTotals
{
    private const ACCUMULATOR_FIELDS = [
        'grand_total',
        'base_grand_total',
        'tax_amount',
        'base_tax_amount',
        'discount_tax_compensation_amount',
        'base_discount_tax_compensation_amount',
    ];

    /** @var WeakMap<object, array> */
    private WeakMap $rounders;

    public function __construct(private CalculatorFactory $calculators)
    {
        $this->rounders = new WeakMap();
    }

    public function aroundCollectTotals($document, callable $proceed)
    {
        $order = $document->getOrder();
        if (!Amount::gross($order)) {
            return $proceed();
        }
        // Core collectors add to grand totals; reset accumulators and rounding deltas on every pass.
        foreach (self::ACCUMULATOR_FIELDS as $field) {
            $document->setData($field, 0);
        }
        $original = null;
        if ($document instanceof Invoice) {
            $original = $order->getInvoiceCollection();
            $previous = clone $original;
            foreach ($previous->getItems() as $key => $invoice) {
                if (!$invoice->getId() || $invoice->getId() === $document->getId()) {
                    $previous->removeItemByKey($key);
                }
            }
            $order->setInvoiceCollection($previous);
            $document->setShippingAmount(null)->setBaseShippingAmount(null);
            $document->setShippingInclTax(null)->setBaseShippingInclTax(null);
            $document->setShippingTaxAmount(0)->setBaseShippingTaxAmount(0);
        }
        $this->rounders[$document] = [];
        try {
            return $proceed();
        } finally {
            unset($this->rounders[$document]);
            if ($original !== null) {
                $order->setInvoiceCollection($original);
            }
        }
    }

    public function aroundRoundPrice($document, callable $proceed, $price, $type = 'regular', $negative = false)
    {
        if (!isset($this->rounders[$document])) {
            return $proceed($price, $type, $negative);
        }
        $rounders = $this->rounders[$document];
        if (!isset($rounders[$type])) {
            $rounders[$type] = $this->calculators->create(['scope' => $document->getStore()]);
            $this->rounders[$document] = $rounders;
        }
        return $rounders[$type]->deltaRound($price, $negative);
    }
}

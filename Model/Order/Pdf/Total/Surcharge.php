<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Order\Pdf\Total;

use Magento\Sales\Model\Order\Pdf\Total\DefaultTotal;
use Magento\Tax\Helper\Data;
use Magento\Tax\Model\Calculation;
use Magento\Tax\Model\ResourceModel\Sales\Order\Tax\CollectionFactory;
use Superpayments\SuperPayment\Model\Surcharge\Amount;
use Superpayments\SuperPayment\Model\Surcharge\Display;

class Surcharge extends DefaultTotal
{
    public function __construct(
        Data $taxHelper,
        Calculation $taxCalculation,
        CollectionFactory $ordersFactory,
        private Display $display,
        array $data = []
    ) {
        parent::__construct($taxHelper, $taxCalculation, $ordersFactory, $data);
    }

    public function canDisplay()
    {
        return $this->getDisplayZero() === 'true' || Amount::gross($this->getSource()) != 0;
    }

    public function getTotalsForDisplay()
    {
        $totals = [];
        foreach ($this->display->rows($this->getSource()) as $row) {
            $totals[] = [
                'amount' => $this->getAmountPrefix() . $this->getOrder()->formatPriceTxt($row['value']),
                'label' => $row['label'] . ':',
                'font_size' => $this->getFontSize() ?: 7,
            ];
        }
        return $totals;
    }
}

<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Block\Surcharge;

use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Superpayments\SuperPayment\Model\Surcharge\Amount;
use Superpayments\SuperPayment\Model\Surcharge\Display;

class Totals extends Template
{
    public function __construct(Context $context, private Display $display, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function initTotals()
    {
        $parent = $this->getParentBlock();
        $source = $parent->getSource();
        if ($source && Amount::gross($source)) {
            foreach ($this->display->rows($source) as $row) {
                $parent->addTotalBefore(new DataObject($row), ['tax', 'grand_total']);
            }
        }
        return $this;
    }
}

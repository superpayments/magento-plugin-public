<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Surcharge;

use Magento\Framework\DataObject;
use Magento\Tax\Model\Config;

class Display
{
    public function __construct(private Config $taxConfig, private Label $label)
    {
    }

    public function rows(DataObject $source): array
    {
        $storeId = (int) ($source->getOrder() ?: $source)->getStoreId();
        $label = $this->label->get($storeId);
        $both = $this->taxConfig->displaySalesPricesBoth($storeId);
        $including = $this->taxConfig->displaySalesPricesInclTax($storeId);
        $rows = [[
            'code' => 'super_surcharge',
            'label' => $both ? __('%1 (Excl. Tax)', $label) : $label,
            'value' => $including ? Amount::gross($source) : (float) $source->getData('superpayments_surcharge_net'),
            'base_value' => $including ? Amount::gross($source, 'base_')
                : (float) $source->getData('base_superpayments_surcharge_net'),
        ]];
        if ($both) {
            $rows[] = [
                'code' => 'super_surcharge_incl_tax',
                'label' => __('%1 (Incl. Tax)', $label),
                'value' => Amount::gross($source),
                'base_value' => Amount::gross($source, 'base_'),
            ];
        }
        return $rows;
    }
}

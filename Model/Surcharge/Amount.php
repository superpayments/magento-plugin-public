<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Surcharge;

use Magento\Framework\DataObject;

class Amount
{
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Pure arithmetic without service dependencies.
    public static function gross(DataObject $source, string $prefix = ''): float
    {
        return round(
            (float) $source->getData($prefix . 'superpayments_surcharge_net')
            + (float) $source->getData($prefix . 'superpayments_surcharge_tax'),
            4
        );
    }
}

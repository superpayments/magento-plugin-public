<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Surcharge;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Label
{
    public function __construct(private ScopeConfigInterface $scopeConfig)
    {
    }

    public function get(int $storeId): string
    {
        $label = trim((string) $this->scopeConfig->getValue(
            'payment/super_payment_gateway/surcharge_label',
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
        return $label !== '' ? $label : (string) __('Corporate card surcharge');
    }
}

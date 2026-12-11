<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Surcharge;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;

class TaxRate
{
    public const PATH = 'payment/super_payment_gateway/surcharge_tax_rate';
    public const DEFAULTS_PATH = 'payment/super_payment_gateway/surcharge_tax_defaults';

    public function __construct(private ScopeConfigInterface $config)
    {
    }

    public function resolve($scopeId, string $scope = ScopeInterface::SCOPE_STORE): ?array
    {
        $value = $this->config->getValue(self::PATH, $scope, $scopeId);
        if (trim((string) $value) !== '') {
            return $this->valid($value) ? ['rate' => (float) $value, 'source' => 'configured'] : null;
        }
        $country = (string) $this->config->getValue('general/store_information/country_id', $scope, $scopeId);
        $defaults = $this->config->getValue(self::DEFAULTS_PATH, $scope, $scopeId);
        $value = is_array($defaults) ? ($defaults[$country] ?? null) : null;
        return $value !== null && $this->valid($value)
            ? ['rate' => (float) $value, 'source' => $country] : null;
    }

    public function requireRate(int $storeId): float
    {
        $resolved = $this->resolve($storeId);
        if ($resolved === null) {
            throw new LocalizedException(__(
                'Configure the Super Payments Surcharge Tax Rate or Store Information country before taking payments.'
            ));
        }
        return $resolved['rate'];
    }

    private function valid($value): bool
    {
        return is_numeric($value) && is_finite((float) $value) && (float) $value >= 0;
    }
}

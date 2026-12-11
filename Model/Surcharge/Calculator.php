<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Surcharge;

use InvalidArgumentException;

class Calculator
{
    public function calculate(array $money, string $currency, float $rate, float $exchangeRate): array
    {
        $this->validateMoney($money, $currency);
        $minor = $money['amount'] ?? null;
        $multiplier = $money['amountMultiplier'] ?? null;
        if (!is_finite($rate) || $rate < 0) {
            throw new InvalidArgumentException('Invalid surcharge tax rate.');
        }
        if (!is_finite($exchangeRate) || $exchangeRate <= 0) {
            throw new InvalidArgumentException('Invalid surcharge exchange rate.');
        }
        $netMinor = (int) round($minor / (1 + $rate / 100), 0, PHP_ROUND_HALF_UP);
        $gross = $minor / $multiplier;
        $net = $netMinor / $multiplier;
        // Magento sales/base currency amounts use two-decimal monetary rounding.
        $baseGross = round($gross / $exchangeRate, 2, PHP_ROUND_HALF_UP);
        $baseNet = round($net / $exchangeRate, 2, PHP_ROUND_HALF_UP);
        return [
            'superpayments_surcharge_net' => $net,
            'superpayments_surcharge_tax' => ($minor - $netMinor) / $multiplier,
            'base_superpayments_surcharge_net' => $baseNet,
            'base_superpayments_surcharge_tax' => round($baseGross - $baseNet, 2),
            'superpayments_surcharge_rate' => $rate,
        ];
    }

    public function validateMoney(array $money, string $currency): void
    {
        $minor = $money['amount'] ?? null;
        $multiplier = $money['amountMultiplier'] ?? null;
        if (!is_int($minor) || $minor < 0) {
            throw new InvalidArgumentException('Invalid surcharge amount.');
        }
        if (!is_int($multiplier) || !in_array($multiplier, [1, 10, 100, 1000, 10000], true)) {
            throw new InvalidArgumentException('Invalid surcharge multiplier.');
        }
        if (($money['currency'] ?? null) !== $currency) {
            throw new InvalidArgumentException('Invalid surcharge currency.');
        }
    }
}

<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Test\Unit\Model\Surcharge;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Superpayments\SuperPayment\Model\Surcharge\Calculator;

class CalculatorTest extends TestCase
{
    public function testGrossSurchargeIsSplitAndReconciles(): void
    {
        $cases = [
            [600, 20.0, 5.0, 1.0],
            [600, 0.0, 6.0, 0.0],
            [1, 100.0, 0.01, 0.0],
            [3, 100.0, 0.02, 0.01],
            [600, 17.5, 5.11, 0.89],
            [0, 20.0, 0.0, 0.0],
        ];
        foreach ($cases as [$minor, $rate, $net, $tax]) {
            $actual = (new Calculator())->calculate($this->money($minor), 'GBP', $rate, 1.0);
            self::assertEqualsWithDelta($net, $actual['superpayments_surcharge_net'], 0.000001);
            self::assertEqualsWithDelta($tax, $actual['superpayments_surcharge_tax'], 0.000001);
            self::assertEqualsWithDelta(
                $minor / 100,
                $actual['superpayments_surcharge_net'] + $actual['superpayments_surcharge_tax'],
                0.000001
            );
            self::assertSame($rate, $actual['superpayments_surcharge_rate']);
        }
    }

    public function testBaseVatIsDifferenceOfRoundedBaseGrossAndNet(): void
    {
        $actual = (new Calculator())->calculate($this->money(600), 'GBP', 20.0, 1.37);
        self::assertEquals(4.38, $actual['base_superpayments_surcharge_net'] + $actual['base_superpayments_surcharge_tax']);
        self::assertSame(3.65, $actual['base_superpayments_surcharge_net']);
        self::assertSame(0.73, $actual['base_superpayments_surcharge_tax']);
        self::assertEqualsWithDelta(
            4.38,
            $actual['base_superpayments_surcharge_net'] + $actual['base_superpayments_surcharge_tax'],
            0.000001
        );
    }

    public function testCurrencyMultiplierControlsSourcePrecision(): void
    {
        $actual = (new Calculator())->calculate(
            ['amount' => 3, 'currency' => 'KWD', 'amountMultiplier' => 1000],
            'KWD',
            100.0,
            1.0
        );
        self::assertSame(0.002, $actual['superpayments_surcharge_net']);
        self::assertSame(0.001, $actual['superpayments_surcharge_tax']);
    }

    public function testInvalidMoneyAndRatesAreRejected(): void
    {
        $money = $this->money(600);
        $cases = [
            [array_replace($money, ['amount' => '600']), 20.0, 1.0],
            [array_replace($money, ['amount' => 600.0]), 20.0, 1.0],
            [array_replace($money, ['amount' => -1]), 20.0, 1.0],
            [array_replace($money, ['amountMultiplier' => 0]), 20.0, 1.0],
            [array_replace($money, ['amountMultiplier' => '100']), 20.0, 1.0],
            [array_replace($money, ['amountMultiplier' => 25]), 20.0, 1.0],
            [array_replace($money, ['currency' => 'USD']), 20.0, 1.0],
            [[], 20.0, 1.0],
            [$money, -1.0, 1.0],
            [$money, INF, 1.0],
            [$money, NAN, 1.0],
            [$money, 20.0, 0.0],
            [$money, 20.0, -1.0],
            [$money, 20.0, INF],
        ];
        $expectedErrors = [
            'amount', 'amount', 'amount', 'multiplier', 'multiplier', 'multiplier', 'currency', 'amount',
            'tax rate', 'tax rate', 'tax rate', 'exchange rate', 'exchange rate', 'exchange rate',
        ];
        foreach ($cases as $index => [$input, $rate, $exchangeRate]) {
            try {
                (new Calculator())->calculate($input, 'GBP', $rate, $exchangeRate);
                self::fail('Accepted invalid surcharge case ' . $index);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid surcharge ' . $expectedErrors[$index] . '.', $exception->getMessage());
            }
        }
    }

    private function money(int $amount): array
    {
        return ['amount' => $amount, 'currency' => 'GBP', 'amountMultiplier' => 100];
    }
}

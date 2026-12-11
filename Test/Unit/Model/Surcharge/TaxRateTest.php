<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Test\Unit\Model\Surcharge;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use Superpayments\SuperPayment\Model\Surcharge\TaxRate;

class TaxRateTest extends TestCase
{
    public function testExplicitIncludingInheritedValueTakesPrecedence(): void
    {
        // ScopeConfig resolves inheritance before returning the effective value.
        foreach (['0' => 0.0, '17.5' => 17.5, ' 20 ' => 20.0] as $value => $rate) {
            $config = $this->createMock(ScopeConfigInterface::class);
            $config->expects(self::once())->method('getValue')
                ->with(TaxRate::PATH, ScopeInterface::SCOPE_STORE, 7)
                ->willReturn((string) $value);
            self::assertSame(['rate' => $rate, 'source' => 'configured'], (new TaxRate($config))->resolve(7));
        }
    }

    public function testBlankUsesCountryDefaultIncludingMergedExtension(): void
    {
        foreach ([null, '', ' '] as $blank) {
            foreach (['GB' => 20.0, 'US' => 0.0, 'CA' => 5.0] as $country => $rate) {
                $resolver = $this->resolver($blank, $country, ['GB' => '20', 'US' => '0', 'CA' => '5']);
                self::assertSame(['rate' => $rate, 'source' => $country], $resolver->resolve(7));
                self::assertSame($rate, $resolver->requireRate(7));
            }
        }
    }

    public function testUnconfiguredAndInvalidRatesDoNotSilentlyFallBack(): void
    {
        $cases = [
            [null, '', ['GB' => 20]],
            [null, 'FR', ['GB' => 20]],
            [null, 'GB', null],
            [null, 'GB', '{"GB":20}'],
            [null, 'GB', ['GB' => '-1']],
            [null, 'GB', ['GB' => 'invalid']],
            ['-1', 'GB', ['GB' => 20]],
            ['invalid', 'GB', ['GB' => 20]],
            [INF, 'GB', ['GB' => 20]],
        ];
        foreach ($cases as [$value, $country, $defaults]) {
            self::assertNull($this->resolver($value, $country, $defaults)->resolve(7));
        }
    }

    public function testMissingRateBlocksPaymentWithActionableError(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Configure the Super Payments Surcharge Tax Rate');
        $this->resolver(null, 'FR', ['GB' => 20])->requireRate(7);
    }

    public function testRequestedScopeIsUsedForAllLookups(): void
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->expects(self::exactly(3))->method('getValue')->willReturnCallback(
            static function ($path, $scope, $scopeId) {
                self::assertSame(ScopeInterface::SCOPE_WEBSITE, $scope);
                self::assertSame(2, $scopeId);
                return match ($path) {
                    TaxRate::PATH => null,
                    'general/store_information/country_id' => 'US',
                    TaxRate::DEFAULTS_PATH => ['US' => 0],
                };
            }
        );
        self::assertSame(
            ['rate' => 0.0, 'source' => 'US'],
            (new TaxRate($config))->resolve(2, ScopeInterface::SCOPE_WEBSITE)
        );
    }

    private function resolver($value, string $country, $defaults): TaxRate
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static function ($path, $scope, $scopeId) use ($value, $country, $defaults) {
                self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
                self::assertSame(7, $scopeId);
                return match ($path) {
                    TaxRate::PATH => $value,
                    'general/store_information/country_id' => $country,
                    TaxRate::DEFAULTS_PATH => $defaults,
                };
            }
        );
        return new TaxRate($config);
    }
}

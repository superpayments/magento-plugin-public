<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Test\Unit\ViewModel;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Superpayments\SuperPayment\Gateway\Config\Config;
use Superpayments\SuperPayment\Model\Config\Source\BannerMode;
use Superpayments\SuperPayment\Model\PriceConverter;
use Superpayments\SuperPayment\ViewModel\MarketingBanner;

class MarketingBannerTest extends TestCase
{
    /**
     * @param array<string, bool> $enabledCallouts
     */
    private function createViewModel(
        string $fullActionName,
        string $bannerMode,
        array $enabledCallouts
    ): MarketingBanner {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($bannerMode);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => $enabledCallouts[$path] ?? false
        );

        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($fullActionName);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new MarketingBanner(
            $scopeConfig,
            $storeManager,
            $request,
            $this->createStub(Session::class),
            $this->createStub(Config::class),
            $this->createStub(PriceConverter::class),
            $this->createStub(LoggerInterface::class)
        );
    }

    public function testShouldLoadSuperJs(): void
    {
        foreach (self::shouldLoadSuperJsProvider() as $case => $data) {
            [$fullActionName, $bannerMode, $enabledCallouts, $expected] = $data;
            $viewModel = $this->createViewModel($fullActionName, $bannerMode, $enabledCallouts);

            self::assertSame($expected, $viewModel->shouldLoadSuperJs(), $case);
        }
    }

    /**
     * @return array<string, array{string, string, array<string, bool>, bool}>
     */
    public static function shouldLoadSuperJsProvider(): array
    {
        $plp = 'payment/super_payment_gateway/plp_banner';
        $pdp = 'payment/super_payment_gateway/pdp_banner';
        $cart = 'payment/super_payment_gateway/cart_banner';

        return [
            'all-pages banner on an ordinary page' => [
                'customer_account_index', BannerMode::ALLPAGES, [], true,
            ],
            'homepage-only banner on homepage' => [
                'cms_index_index', BannerMode::HOMEPAGE, [], true,
            ],
            'homepage-only banner on ordinary page' => [
                'customer_account_index', BannerMode::HOMEPAGE, [], false,
            ],
            'disabled banner on ordinary page' => [
                'catalogsearch_result_index', BannerMode::NONE, [], false,
            ],
            'Magento checkout independently of banner' => [
                'checkout_index_index', BannerMode::NONE, [], true,
            ],
            'onepage checkout independently of banner' => [
                'onepage_index_index', BannerMode::NONE, [], true,
            ],
            'onestep checkout independently of banner' => [
                'onestepcheckout_index_index', BannerMode::NONE, [], true,
            ],
            'enabled PLP callout' => [
                'catalog_category_view', BannerMode::NONE, [$plp => true], true,
            ],
            'disabled PLP callout' => [
                'catalog_category_view', BannerMode::NONE, [$plp => false], false,
            ],
            'enabled PDP callout' => [
                'catalog_product_view', BannerMode::NONE, [$pdp => true], true,
            ],
            'disabled PDP callout' => [
                'catalog_product_view', BannerMode::NONE, [$pdp => false], false,
            ],
            'enabled cart callout' => [
                'checkout_cart_index', BannerMode::NONE, [$cart => true], true,
            ],
            'disabled cart callout' => [
                'checkout_cart_index', BannerMode::NONE, [$cart => false], false,
            ],
            'order success independently of banner' => [
                'checkout_onepage_success', BannerMode::NONE, [], true,
            ],
        ];
    }
}

<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Test\Unit\Model\Surcharge;

use Magento\Framework\DataObject;
use Magento\Tax\Model\Config;
use PHPUnit\Framework\TestCase;
use Superpayments\SuperPayment\Model\Surcharge\Display;
use Superpayments\SuperPayment\Model\Surcharge\Label;

class DisplayTest extends TestCase
{
    public function testDisplayModesUseTheOrderStoreAndPreserveAccountingAmounts(): void
    {
        foreach ([1, 2, 3] as $mode) {
            $config = $this->createMock(Config::class);
            $config->expects(self::once())->method('displaySalesPricesBoth')->with(7)->willReturn($mode === 3);
            $config->expects(self::once())->method('displaySalesPricesInclTax')->with(7)->willReturn($mode === 2);
            $label = $this->createMock(Label::class);
            $label->expects(self::once())->method('get')->with(7)->willReturn('Business card fee');
            $source = new DataObject([
                'order' => new DataObject(['store_id' => 7]),
                'superpayments_surcharge_net' => 5, 'superpayments_surcharge_tax' => 1,
                'base_superpayments_surcharge_net' => 2.5, 'base_superpayments_surcharge_tax' => 0.5,
            ]);
            $before = $source->getData();
            $rows = (new Display($config, $label))->rows($source);
            self::assertCount($mode === 3 ? 2 : 1, $rows);
            self::assertSame($mode === 2 ? 6.0 : 5.0, $rows[0]['value']);
            self::assertSame($mode === 2 ? 3.0 : 2.5, $rows[0]['base_value']);
            self::assertSame('Business card fee' . ($mode === 3 ? ' (Excl. Tax)' : ''), (string) $rows[0]['label']);
            if ($mode === 3) {
                self::assertSame(6.0, $rows[1]['value']);
                self::assertSame(3.0, $rows[1]['base_value']);
                self::assertSame('Business card fee (Incl. Tax)', (string) $rows[1]['label']);
                self::assertNotSame($rows[0]['code'], $rows[1]['code']);
            }
            self::assertSame($before, $source->getData());
        }
    }
}

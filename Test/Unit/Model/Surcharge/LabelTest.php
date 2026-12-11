<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Test\Unit\Model\Surcharge;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Superpayments\SuperPayment\Model\Surcharge\Label;

class LabelTest extends TestCase
{
    public function testLabelUsesTheOrderStoreAndFallsBackWhenBlank(): void
    {
        foreach ([null, '', '   ', '  Business card fee  '] as $configured) {
            $config = $this->createMock(ScopeConfigInterface::class);
            $config->expects(self::once())->method('getValue')
                ->with('payment/super_payment_gateway/surcharge_label', 'store', 7)
                ->willReturn($configured);
            self::assertSame(
                $configured === '  Business card fee  ' ? 'Business card fee' : 'Corporate card surcharge',
                (new Label($config))->get(7)
            );
        }
    }
}

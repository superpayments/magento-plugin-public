<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Test\Unit\Model\Surcharge;

use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Superpayments\SuperPayment\Model\Surcharge\Apply;
use Superpayments\SuperPayment\Model\Surcharge\Calculator;
use Superpayments\SuperPayment\Model\Surcharge\TaxRate;

class ApplyTest extends TestCase
{
    public function testPersistedRateAndPaymentTransactionAreUsedOnRepeatedDelivery(): void
    {
        $order = $this->order();
        $order->setData('superpayments_surcharge_rate', 20.0);
        $rates = $this->createMock(TaxRate::class);
        $rates->expects(self::never())->method('requireRate');
        $apply = new Apply($rates, new Calculator(), $this->createStub(LoggerInterface::class));

        self::assertTrue($apply->execute($order, $this->event()));
        self::assertEquals(6.0, ((float) $order->getData('superpayments_surcharge_net') + (float) $order->getData('superpayments_surcharge_tax')));
        self::assertEquals(5.0, $order->getData('superpayments_surcharge_net'));
        self::assertEquals(1.0, $order->getData('superpayments_surcharge_tax'));
        self::assertSame('transaction-1', $order->getPayment()->getAdditionalInformation('transactionId'));
        self::assertSame(3.0, $order->getTaxAmount());
        self::assertSame(1.5, $order->getBaseTaxAmount());
        self::assertSame(12.0, $order->getSubtotalInclTax());

        self::assertTrue($apply->execute($order, $this->event()));
        self::assertSame(3.0, $order->getTaxAmount());
        self::assertSame(1.5, $order->getBaseTaxAmount());
        self::assertSame(12.0, $order->getSubtotalInclTax());
    }

    public function testMissingSnapshotResolvesStoreConfiguration(): void
    {
        $rates = $this->createMock(TaxRate::class);
        $rates->expects(self::once())->method('requireRate')->with(7)->willReturn(0.0);
        $order = $this->order();
        $apply = new Apply($rates, new Calculator(), $this->createStub(LoggerInterface::class));
        self::assertTrue($apply->execute($order, $this->event()));
        self::assertEquals(6.0, $order->getData('superpayments_surcharge_net'));
        self::assertEquals(0.0, $order->getData('superpayments_surcharge_tax'));
    }

    public function testMalformedOrMismatchedSurchargeRequiresReconciliation(): void
    {
        foreach ([null, 'bad object', ['amount' => 600, 'currency' => 'USD', 'amountMultiplier' => 100]] as $money) {
            $order = $this->order(1);
            $order->setData('superpayments_surcharge_rate', 20.0);
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects(self::once())->method('critical');
            $apply = new Apply($this->createStub(TaxRate::class), new Calculator(), $logger);
            self::assertFalse($apply->execute($order, ['transactionId' => 'transaction-1', 'surchargeAmount' => $money]));
            self::assertSame(Order::STATE_PAYMENT_REVIEW, $order->getState());
            self::assertNotEmpty($order->getData('superpayments_surcharge_reconciliation'));
            self::assertEquals(0.0, ((float) $order->getData('superpayments_surcharge_net') + (float) $order->getData('superpayments_surcharge_tax')));
            self::assertSame(2.0, $order->getTaxAmount());
        }
    }

    public function testReconciliationPreservesCancelledOrderForAutomaticReturn(): void
    {
        $order = $this->order(1);
        $order->setState(Order::STATE_CANCELED)->setStatus(Order::STATE_CANCELED);
        $apply = new Apply(
            $this->createStub(TaxRate::class),
            new Calculator(),
            $this->createStub(LoggerInterface::class)
        );
        self::assertFalse($apply->execute($order, ['surchargeAmount' => 'invalid']));
        self::assertTrue($order->isCanceled());
        self::assertSame(Order::STATE_CANCELED, $order->getStatus());
        self::assertNotEmpty($order->getData('superpayments_surcharge_reconciliation'));
    }

    public function testDifferentTransactionCannotReplaceRecordedSurcharge(): void
    {
        $order = $this->order(1);
        $order->setData('superpayments_surcharge_rate', 20.0);
        $apply = new Apply(
            $this->createStub(TaxRate::class),
            new Calculator(),
            $this->createStub(LoggerInterface::class)
        );
        self::assertTrue($apply->execute($order, $this->event()));
        $event = $this->event();
        $event['transactionId'] = 'different-transaction';
        self::assertFalse($apply->execute($order, $event));
        self::assertSame('transaction-1', $order->getPayment()->getAdditionalInformation('transactionId'));
        self::assertSame(3.0, $order->getTaxAmount());
    }

    public function testInvalidTransactionIdsRequireReconciliation(): void
    {
        foreach ([null, [], 42, '', '   '] as $transactionId) {
            $order = $this->order(1);
            $apply = new Apply(
                $this->createStub(TaxRate::class),
                new Calculator(),
                $this->createStub(LoggerInterface::class)
            );
            $event = $this->event();
            $event['transactionId'] = $transactionId;
            self::assertFalse($apply->execute($order, $event));
            self::assertNotEmpty($order->getData('superpayments_surcharge_reconciliation'));
            self::assertNull($order->getData('superpayments_surcharge_net'));
            self::assertNull($order->getPayment()->getAdditionalInformation('transactionId'));
            self::assertSame(2.0, $order->getTaxAmount());
        }
    }

    public function testMissingAndZeroAmountsPreserveExistingBehaviour(): void
    {
        $rates = $this->createMock(TaxRate::class);
        $rates->expects(self::never())->method('requireRate');
        $apply = new Apply($rates, new Calculator(), $this->createStub(LoggerInterface::class));
        foreach ([[], ['transactionId' => 'transaction-1', 'surchargeAmount' => ['amount' => 0, 'currency' => 'GBP', 'amountMultiplier' => 100]]] as $event) {
            $order = $this->order();
            self::assertTrue($apply->execute($order, $event));
            self::assertEquals(0.0, ((float) $order->getData('superpayments_surcharge_net') + (float) $order->getData('superpayments_surcharge_tax')));
            self::assertSame(2.0, $order->getTaxAmount());
            self::assertNull($order->getData('superpayments_surcharge_reconciliation'));
        }
    }

    public function testZeroSurchargeRequiresValidMoneyAndTransactionBeforeClearingReconciliation(): void
    {
        $money = ['amount' => 0, 'currency' => 'GBP', 'amountMultiplier' => 100];
        foreach ([
            ['transactionId' => 'transaction-1', 'surchargeAmount' => ['amount' => 0]],
            ['transactionId' => 'transaction-1', 'surchargeAmount' => array_replace($money, ['currency' => 'USD'])],
            ['transactionId' => 'transaction-1', 'surchargeAmount' => array_replace($money, ['amountMultiplier' => 0])],
            ['surchargeAmount' => $money],
        ] as $event) {
            $order = $this->order(1);
            $order->setData('superpayments_surcharge_reconciliation', 'previous error');
            $apply = new Apply($this->createStub(TaxRate::class), new Calculator(), $this->createStub(LoggerInterface::class));
            self::assertFalse($apply->execute($order, $event));
            self::assertNotEmpty($order->getData('superpayments_surcharge_reconciliation'));
        }

        $order = $this->order();
        $order->setData('superpayments_surcharge_reconciliation', 'previous error');
        $rates = $this->createMock(TaxRate::class);
        $rates->expects(self::never())->method('requireRate');
        $apply = new Apply($rates, new Calculator(), $this->createStub(LoggerInterface::class));
        self::assertTrue($apply->execute($order, ['transactionId' => 'transaction-1', 'surchargeAmount' => $money]));
        self::assertNull($order->getData('superpayments_surcharge_reconciliation'));
    }

    private function order(int $comments = 0): Order
    {
        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()
            ->onlyMethods(['addCommentToStatusHistory'])->getMock();
        $payment = (new \ReflectionClass(\Magento\Sales\Model\Order\Payment::class))
            ->newInstanceWithoutConstructor();
        $order->setData('payment', $payment);
        $order->expects(self::exactly($comments))->method('addCommentToStatusHistory')->willReturnSelf();
        $order->addData([
            'store_id' => 7, 'order_currency_code' => 'GBP', 'base_to_order_rate' => 2.0,
            'tax_amount' => 2.0, 'base_tax_amount' => 1.0, 'subtotal' => 10.0,
            'base_subtotal' => 5.0, 'shipping_tax_amount' => 0.0, 'base_shipping_tax_amount' => 0.0,
        ]);
        return $order;
    }

    private function event(): array
    {
        return [
            'transactionId' => 'transaction-1',
            'surchargeAmount' => ['amount' => 600, 'currency' => 'GBP', 'amountMultiplier' => 100],
        ];
    }
}

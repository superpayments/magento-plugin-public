<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Test\Unit\Plugin\Surcharge;

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;
use Superpayments\SuperPayment\Model\Surcharge\TaxRate;
use Superpayments\SuperPayment\Plugin\Surcharge\PaymentInitiation;

class PaymentInitiationTest extends TestCase
{
    public function testNewPaymentSnapshotsRateAndSavesBeforeProceeding(): void
    {
        $order = $this->order(null);
        $rates = $this->createMock(TaxRate::class);
        $rates->expects(self::once())->method('resolve')->with(7)->willReturn(['rate' => 20.0, 'source' => 'configured']);
        $repository = $this->createMock(OrderRepositoryInterface::class);
        $repository->expects(self::once())->method('save')->with(self::callback(
            static fn ($saved): bool => $saved === $order && $saved->getData('superpayments_surcharge_rate') === 20.0
        ))->willReturn($order);
        $data = ['order' => $order];
        self::assertSame([$data], (new PaymentInitiation($rates, $repository))->beforeExecute(new \stdClass(), $data));
    }

    public function testRecordedTransactionKeepsOriginalSnapshot(): void
    {
        $order = $this->order('existing-transaction', false);
        $order->setData('superpayments_surcharge_rate', 17.5);
        $rates = $this->createMock(TaxRate::class);
        $rates->expects(self::never())->method('resolve');
        $repository = $this->createMock(OrderRepositoryInterface::class);
        $repository->expects(self::never())->method('save');
        $data = ['order' => $order];
        self::assertSame([$data], (new PaymentInitiation($rates, $repository))->beforeExecute(new \stdClass(), $data));
        self::assertSame(17.5, $order->getData('superpayments_surcharge_rate'));
    }

    public function testUnconfiguredRateDoesNotBlockPaymentOrSaveOrder(): void
    {
        $rates = $this->createMock(TaxRate::class);
        $rates->expects(self::once())->method('resolve')->with(7)->willReturn(null);
        $rates->expects(self::never())->method('requireRate');
        $repository = $this->createMock(OrderRepositoryInterface::class);
        $repository->expects(self::never())->method('save');
        $data = ['order' => $this->order(null, false)];
        self::assertSame([$data], (new PaymentInitiation($rates, $repository))->beforeExecute(new \stdClass(), $data));
    }

    public function testExpressSessionWithoutOrderCanProceedWithoutRate(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(7);
        $rates = $this->createMock(TaxRate::class);
        $rates->expects(self::once())->method('resolve')->with(7)->willReturn(null);
        $repository = $this->createMock(OrderRepositoryInterface::class);
        $repository->expects(self::never())->method('save');
        $data = ['store' => $store];
        self::assertSame([$data], (new PaymentInitiation($rates, $repository))->beforeExecute(new \stdClass(), $data));
    }

    private function order(?string $transactionId, bool $paymentRead = true): Order
    {
        $payment = $this->getMockBuilder(Payment::class)->disableOriginalConstructor()->onlyMethods(['getAdditionalInformation'])->getMock();
        $payment->expects(self::exactly($paymentRead ? 1 : 0))->method('getAdditionalInformation')->with('transactionId')->willReturn($transactionId);
        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()->onlyMethods(['getPayment'])->getMock();
        $order->expects(self::exactly($paymentRead ? 1 : 0))->method('getPayment')->willReturn($payment);
        $order->setStoreId(7);
        return $order;
    }
}

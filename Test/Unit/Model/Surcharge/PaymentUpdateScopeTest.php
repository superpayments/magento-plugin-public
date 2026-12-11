<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Test\Unit\Model\Surcharge;

use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\InvoiceSender;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\OrderRepository;
use Magento\Sales\Model\ResourceModel\Order\Invoice\Collection;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Superpayments\SuperPayment\Gateway\Config\Config;
use Superpayments\SuperPayment\Gateway\Service\ApiServiceInterface;
use Superpayments\SuperPayment\Gateway\Service\ReturnFundsService;
use Superpayments\SuperPayment\Model\PaymentUpdate;
use Superpayments\SuperPayment\Model\Surcharge\Apply;
use Superpayments\SuperPayment\Model\Surcharge\Calculator;
use Superpayments\SuperPayment\Model\Surcharge\TaxRate;

class PaymentUpdateScopeTest extends TestCase
{
    public function testPaymentsWithoutFeeKeepOriginalTotalsCaptureAndEmailSelection(): void
    {
        // Include reward payments, differing currencies, and an absent/invalid rate.
        // Existing behaviour intentionally uses the transaction amount for both totals.
        foreach ([1.0, 1.25, 0.0] as $rate) {
            foreach ([10000, 9000] as $transactionAmount) {
                foreach ([null, ['amount' => 0, 'currency' => 'GBP', 'amountMultiplier' => 100]] as $surcharge) {
                    $payment = $this->getMockBuilder(Payment::class)->disableOriginalConstructor()
                        ->onlyMethods(['registerCaptureNotification'])->getMock();
                    $payment->expects(self::once())->method('registerCaptureNotification')
                        ->with($transactionAmount / 100, true)->willReturnSelf();
                    $payment->setAdditionalInformation('grossAmount', 10000);
                    $firstInvoice = $this->createStub(Invoice::class);
                    $firstInvoice->method('getEmailSent')->willReturn(false);
                    $collection = $this->createStub(Collection::class);
                    $collection->method('getItems')->willReturn([$firstInvoice, $this->createStub(Invoice::class)]);
                    $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()
                        ->onlyMethods(['getPayment', 'addCommentToStatusHistory', 'isCanceled',
                            'getInvoiceCollection', 'prepareInvoice', 'canInvoice'])->getMock();
                    $order->method('getPayment')->willReturn($payment);
                    $order->method('isCanceled')->willReturn(false);
                    $order->method('getInvoiceCollection')->willReturn($collection);
                    $order->expects(self::never())->method('prepareInvoice');
                    $order->expects(self::never())->method('canInvoice');
                    $order->setBaseToOrderRate($rate)->setBaseTotalPaid(17)->setStoreId(7);
                    $order->setOrderCurrencyCode('GBP');
                    $config = $this->createMock(Config::class);
                    $config->method('isAutoRegisterCaptureEnabled')->willReturn(true);
                    $config->method('isInvoiceSendEmailEnabled')->willReturn(true);
                    $config->expects(self::never())->method('setStoreId');
                    $sender = $this->createMock(InvoiceSender::class);
                    $sender->expects(self::once())->method('send')->with($firstInvoice, false);
                    $repository = $this->createMock(OrderRepository::class);
                    $repository->expects(self::exactly(2))->method('save')->with($order)->willReturn($order);
                    $logger = $this->createMock(LoggerInterface::class);
                    $logger->expects(self::never())->method('critical');
                    $rates = $this->createMock(TaxRate::class);
                    $rates->expects(self::never())->method('requireRate');
                    $updater = new PaymentUpdate(
                        $repository,
                        $this->createStub(ApiServiceInterface::class),
                        $config,
                        $this->createStub(StoreManagerInterface::class),
                        $this->createStub(OrderSender::class),
                        $sender,
                        $this->createStub(CreditmemoRepositoryInterface::class),
                        $this->createStub(ReturnFundsService::class),
                        $logger,
                        new Apply($rates, new Calculator(), $logger)
                    );
                    $data = ['transactionStatus' => PaymentUpdate::STATUS_SUCCESS,
                        'transactionAmount' => $transactionAmount, 'transactionId' => 'transaction-1',
                        'transactionReference' => 'reference-1'];
                    if ($surcharge !== null) {
                        $data['surchargeAmount'] = $surcharge;
                    }
                    $updater->execute($order, $data);
                    self::assertEquals($transactionAmount / 100, $order->getGrandTotal());
                    self::assertEquals($transactionAmount / 100, $order->getBaseGrandTotal());
                    self::assertEquals($transactionAmount / 100, $order->getTotalPaid());
                    self::assertEquals(17, $order->getBaseTotalPaid());
                    self::assertEquals(
                        $transactionAmount / 100,
                        $payment->getAdditionalInformation('last_transaction_amount')
                    );
                }
            }
        }
    }
}

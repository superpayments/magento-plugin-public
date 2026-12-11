<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Test\Unit\Gateway;

use Magento\Payment\Gateway\ConfigInterface;
use Magento\Payment\Model\Method\Logger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class DebugLoggingTest extends TestCase
{
    public function testConfiguredKeysMaskSensitiveRequestData(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../etc/config.xml');
        $keys = (string) $xml->default->payment->super_payment_gateway->debugReplaceKeys;
        $config = $this->createStub(ConfigInterface::class);
        $config->method('getValue')->willReturnCallback(static function ($key) use ($keys) {
            return $key === 'debugReplaceKeys' ? $keys : null;
        });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')->with(self::callback(static function ($message) {
            foreach (['secret-key', 'Address Secret', 'shopper@example.test', '0123456789'] as $secret) {
                if (strpos($message, $secret) !== false) {
                    return false;
                }
            }
            return strpos($message, '****') !== false && strpos($message, 'GBP') !== false;
        }));

        (new Logger($logger, $config))->debug([
            'requestHeaders' => ['Authorization' => 'secret-key'],
            'requestJsonData' => [
                'shippingAddress' => ['firstName' => 'Address Secret'],
                'billingAddress' => ['addressLine1' => 'Address Secret'],
                'shopper' => ['email' => 'shopper@example.test', 'phone' => '0123456789'],
                'currency' => 'GBP',
            ],
        ], null, true);
    }
}

<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Gateway\Request;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Magento\Quote\Model\Quote;

class CreateCheckoutSessionDataBuilder extends AbstractDataBuilder
{
    protected function getUrl(array $buildSubject): string
    {
        return $this->config->getUrl() . self::ENDPOINT_CHECKOUT_SESSIONS;
    }

    protected function getMethod(array $buildSubject): string
    {
        return self::HTTP_POST;
    }

    protected function getBody(array $buildSubject): ?array
    {
        $body = [
            'paymentInitiatorId' => $this->config->getIntegrationId(),
        ];
        $quote = $buildSubject['quote'] ?? null;
        if ($quote instanceof Quote) {
            $shopper = $this->getShopper($quote);
            if ($shopper) {
                $body['shopper'] = $shopper;
            }
        }
        return $body;
    }

    private function getShopper(Quote $quote): array
    {
        $billing = $quote->getBillingAddress();
        $shipping = $quote->getShippingAddress();
        $email = $quote->getCustomerEmail();
        if (!$email) {
            $email = $billing->getEmail();
        }
        if (!$email) {
            $email = $shipping->getEmail();
        }
        $shopper = [];
        if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $shopper['email'] = $email;
        }

        $phoneUtil = PhoneNumberUtil::getInstance();
        foreach ([$billing, $shipping] as $address) {
            $phone = $address->getTelephone();
            if (!$phone) {
                continue;
            }

            try {
                $number = $phoneUtil->parse($phone, $address->getCountryId() ?: null);
                if ($phoneUtil->isValidNumberForRegion($number, 'GB')
                    || $phoneUtil->isValidNumberForRegion($number, 'US')
                ) {
                    $shopper['phone'] = $phoneUtil->format($number, PhoneNumberFormat::E164);
                    break;
                }
            } catch (NumberParseException $e) { // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock.DetectedCatch
                // Try the next address; invalid phone data must not prevent session creation.
            }
        }

        return $shopper;
    }
}

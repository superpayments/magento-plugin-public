<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Gateway\Request;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order\Address;
use Superpayments\SuperPayment\Model\Config\Source\Environment;

class CompleteCheckoutSessionDataBuilder extends AbstractDataBuilder
{
    protected function getUrl(array $buildSubject): string
    {
        $urlPath = sprintf(
            '/%s/proceed',
            $buildSubject['superCheckoutSessionId']
        );
        return $this->config->getUrl() . self::ENDPOINT_CHECKOUT_SESSIONS . $urlPath;
    }

    protected function getMethod(array $buildSubject): string
    {
        return self::HTTP_POST;
    }

    protected function getBody(array $buildSubject): ?array
    {
        /** @var OrderInterface $order */
        $order = $buildSubject['order'];

        return [
            'amount' => $this->priceConverter->minorUnitAmount($order->getGrandTotal()),
            'successUrl' => $this->getSuccessUrl((string) $order->getIncrementId()),
            'cancelUrl' => $this->getCancelUrl((string) $order->getIncrementId()),
            'failureUrl' => $this->getFailureUrl((string) $order->getIncrementId()),
            'externalReference' => $order->getIncrementId(),
            'currency' => $order->getOrderCurrency()->getCode(),
            'brandId' => $this->getBrandId(),
            'test' => ($this->config->getEnvironment() == Environment::SANDBOX),
            'flowdata' => [
                'flowType' => 'EXPRESS',
            ],
            'rewardCalculationId' => $buildSubject['rewardCalculationId'] ?? null,
            'paymentInitiatorId' => $this->config->getIntegrationId(),
            'shippingAddress' => $this->getAddressData($order->getShippingAddress()),
            'billingAddress' => $this->getAddressData($order->getBillingAddress()),
            'lineItems' => $this->getLineItems($order),
        ];
    }

    private function getLineItems(OrderInterface $order): array
    {
        $lineItems = [];
        foreach ($order->getAllVisibleItems() as $item) {
            $lineItems[] = [
                'type' => 'PRODUCT',
                'data' => [
                    'productDescription' => $item->getName(),
                    'sku' => $item->getSku(),
                    'quantity' => (float) $item->getQtyOrdered(),
                    'unitPrice' => $this->priceConverter->minorUnitAmount($item->getPriceInclTax()),
                    'currency' => $order->getOrderCurrency()->getCode(),
                ],
            ];
        }

        return $lineItems;
    }

    private function getSuccessUrl(string $incrementId): string
    {
        if ($this->config->isGraphQLEnabled() && !empty($this->config->getGraphQLPaymentSuccessURL())) {
            return $this->config->getGraphQLPaymentSuccessURL() .
                '?ref=' . rawurlencode($incrementId) .
                '&transactionReference=' . rawurlencode($incrementId);
        }

        return $this->urlBuilder->getUrl(
            'superpayment/callback/success/ref/' . rawurlencode($incrementId) . '/',
            [
                '_secure' => $this->config->isWebsiteSecure(),
                '_query' => ['transactionReference' => rawurlencode($incrementId)],
            ]
        );
    }

    private function getCancelUrl(string $incrementId): string
    {
        if ($this->config->isGraphQLEnabled() && !empty($this->config->getGraphQLPaymentCancelURL())) {
            return $this->config->getGraphQLPaymentCancelURL() . '?ref=' . rawurlencode($incrementId);
        }
        return $this->urlBuilder->getUrl(
            'superpayment/callback/cancel/ref/' . $incrementId . '/',
            ['_secure' => $this->config->isWebsiteSecure()]
        );
    }

    private function getFailureUrl(string $incrementId): string
    {
        if ($this->config->isGraphQLEnabled() && !empty($this->config->getGraphQLPaymentFailureURL())) {
            return $this->config->getGraphQLPaymentFailureURL() . '?ref=' . rawurlencode($incrementId);
        }
        return $this->urlBuilder->getUrl(
            'superpayment/callback/failure/ref/' . $incrementId . '/',
            ['_secure' => $this->config->isWebsiteSecure()]
        );
    }

    private function getAddressData(?Address $address): ?array
    {
        if ($address === null) {
            return null;
        }

        return [
            "firstName" => $address->getFirstname(),
            "lastName" => $address->getLastname(),
            "addressLine1" => $address->getStreetLine(1),
            "addressLine2" => $address->getStreetLine(2),
            "addressLine3" => $address->getStreetLine(3),
            "city" => $address->getCity(),
            "country" => $address->getCountryId(),
            "stateOrProvince" => $address->getCountryId() === 'US' ? ($address->getRegionCode() ?: null) : null,
            "postCode" => $address->getPostcode(),
            "phone" => $address->getTelephone(),
            "email" => $address->getEmail(),
        ];
    }
}

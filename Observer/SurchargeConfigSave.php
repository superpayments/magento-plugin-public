<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Superpayments\SuperPayment\Model\Surcharge\TaxRate;

class SurchargeConfigSave implements ObserverInterface
{
    public function __construct(
        private TaxRate $taxRate,
        private StoreManagerInterface $stores,
        private ManagerInterface $messages
    ) {
    }

    public function execute(Observer $observer)
    {
        foreach ($this->stores->getStores() as $store) {
            if ($store->getConfig('payment/super_payment_gateway/active')
                && $this->taxRate->resolve((int) $store->getId()) === null
            ) {
                $this->messages->addWarningMessage(__(
                    'Super Payments surcharge tax is unconfigured for store %1. Configure a rate before taking payments.',
                    $store->getName()
                ));
            }
        }
    }
}

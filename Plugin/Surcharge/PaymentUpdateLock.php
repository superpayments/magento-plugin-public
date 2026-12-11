<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Plugin\Surcharge;

use Magento\Sales\Model\OrderFactory;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use Superpayments\SuperPayment\Model\PaymentUpdate;

class PaymentUpdateLock
{
    public function __construct(private OrderResource $resource, private OrderFactory $orders)
    {
    }

    public function aroundExecute(PaymentUpdate $subject, callable $proceed, $order, array $data): void
    {
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            $db->fetchOne($db->select()->from($this->resource->getMainTable(), 'entity_id')
                ->where('entity_id = ?', $order->getId())->forUpdate(true));
            // Reload beneath the lock; repository instances may contain stale payment/status data.
            $fresh = $this->orders->create();
            $this->resource->load($fresh, $order->getId());
            $success = $fresh->getPayment()->getAdditionalInformation('transactionStatus') === PaymentUpdate::STATUS_SUCCESS;
            $isPaymentEvent = in_array($data['transactionStatus'], [
                PaymentUpdate::STATUS_SUCCESS, PaymentUpdate::STATUS_FAILED, PaymentUpdate::STATUS_CANCELED,
                PaymentUpdate::STATUS_ABANDONED, PaymentUpdate::STATUS_DELAYED,
            ], true);
            if (!($isPaymentEvent && $success && $fresh->getData('superpayments_payment_processed'))) {
                $proceed($fresh, $data);
                if ($data['transactionStatus'] === PaymentUpdate::STATUS_SUCCESS
                    && !$fresh->getData('superpayments_surcharge_reconciliation')
                ) {
                    $fresh->setData('superpayments_payment_processed', 1);
                    $this->resource->save($fresh);
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        if ($data['transactionStatus'] === PaymentUpdate::STATUS_SUCCESS
            && !$fresh->getData('superpayments_surcharge_reconciliation')
        ) {
            if ($fresh->isCanceled()) {
                $subject->afterPaymentRecorded($fresh);
                return;
            }
            // Serialize post-commit email checks as well: another delivery may have loaded
            // email_sent before the first delivery finished sending its notifications.
            $db->beginTransaction();
            try {
                $db->fetchOne($db->select()->from($this->resource->getMainTable(), 'entity_id')
                    ->where('entity_id = ?', $fresh->getId())->forUpdate(true));
                $latest = $this->orders->create();
                $this->resource->load($latest, $fresh->getId());
                if (!$latest->isCanceled()) {
                    $subject->afterPaymentRecorded($latest);
                }
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }
    }
}

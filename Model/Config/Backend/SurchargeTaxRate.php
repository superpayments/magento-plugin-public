<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class SurchargeTaxRate extends Value
{
    public function beforeSave()
    {
        $value = trim((string) $this->getValue());
        if ($value !== '' && (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0)) {
            throw new LocalizedException(__('Surcharge Tax Rate must be a non-negative percentage or blank.'));
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}

<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Superpayments\SuperPayment\Model\Surcharge\TaxRate;

class SurchargeTaxRate extends Field
{
    public function __construct(Context $context, private TaxRate $taxRate, array $data = [])
    {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element)
    {
        $store = $this->getRequest()->getParam('store');
        $website = $this->getRequest()->getParam('website');
        $scope = $store ? 'stores' : ($website ? 'websites' : 'default');
        $result = $this->taxRate->resolve($store ?: ($website ?: null), $scope);
        $message = $result === null ? __('No rate resolved. Configure a rate before taking payments.')
            : __('Effective rate: %1% (%2).', $result['rate'], $result['source']);
        return parent::_getElementHtml($element) . '<p class="note">' . $this->escapeHtml($message) . '</p>';
    }
}

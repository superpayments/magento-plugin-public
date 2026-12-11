<?php

declare(strict_types=1);

namespace Superpayments\SuperPayment\Gateway\Response;

use Magento\Framework\Phrase;
use Magento\Payment\Gateway\ErrorMapper\ErrorMessageMapperInterface;

class ErrorMessageMapper implements ErrorMessageMapperInterface
{
    public function getMessage(string $code): ?Phrase
    {
        // GatewayCommand supplies HTTP status codes as well as validation messages.
        return $code !== '' && !ctype_digit($code) ? new Phrase($code) : null;
    }
}

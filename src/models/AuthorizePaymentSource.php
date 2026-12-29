<?php

declare(strict_types=1);

namespace digitalpros\commerce\authorize\models;

use CraftCms\Commerce\Payment\Data\PaymentSource;

/**
 * Payment source that can be updated when a customer saves the same card again.
 *
 * Commerce 6 requires a unique token without ignoring the payment source that is being updated, so saving it would
 * always fail. This can be replaced with Commerce's class when that has been fixed.
 *
 * @author Digital Pros <hello@digitalpros.co>
 * @since  6.0
 */
class AuthorizePaymentSource extends PaymentSource
{
    #[\Override]
    public function getRules(): array
    {
        $rules = parent::getRules();

        if ($this->id) {
            $rules['token'] = ['required', 'string'];
        }

        return $rules;
    }
}

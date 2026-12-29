<?php

declare(strict_types=1);

namespace digitalpros\commerce\authorize\models;

use CraftCms\Commerce\Payment\Data\PaymentSource;
use CraftCms\Commerce\Payment\Forms\CreditCardPaymentForm;

/**
 * Authorize.net payment form model.
 *
 * @author Digital Pros <hello@digitalpros.co>
 * @since  1.0
 */
class AuthorizePaymentForm extends CreditCardPaymentForm
{
    /**
     * @var string|null The descriptor that Accept.js returns with the token.
     */
    public ?string $tokenDescriptor = null;

    /**
     * @var string|null The saved card to charge, as a JSON string with the customer and payment profile IDs.
     * This has to stay private. Public properties can be set from the submitted form, which would let a customer
     * charge someone else's saved card.
     */
    private ?string $customerProfile = null;

    #[\Override]
    public function getRules(): array
    {
        return $this->hasAcceptToken() || $this->customerProfile !== null ? [] : parent::getRules();
    }

    #[\Override]
    public function populateFromPaymentSource(PaymentSource $paymentSource): void
    {
        $this->customerProfile = $paymentSource->token;
    }

    /**
     * Returns the saved card. This isn't named as a getter, because Craft would expose it as a property.
     */
    public function savedCardReference(): ?string
    {
        return $this->customerProfile;
    }

    /**
     * Whether the card details were replaced with a token by Accept.js.
     */
    public function hasAcceptToken(): bool
    {
        return !empty($this->token) && !empty($this->tokenDescriptor);
    }
}

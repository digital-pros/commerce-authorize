<?php

declare(strict_types=1);

namespace digitalpros\commerce\authorize\events;

use CraftCms\Commerce\Payment\Data\Transaction;

/**
 * Dispatched just before a payment is sent to Authorize.net, so the invoice number and description can be changed.
 *
 * ```php
 * use digitalpros\commerce\authorize\events\AuthorizePaymentEvent;
 * use Illuminate\Support\Facades\Event;
 *
 * Event::listen(function(AuthorizePaymentEvent $event) {
 *     $event->description = 'Order ' . $event->transaction->getOrder()->reference;
 * });
 * ```
 *
 * @author Digital Pros <hello@digitalpros.co>
 * @since 2.0
 */
class AuthorizePaymentEvent
{
    public function __construct(
        public readonly Transaction $transaction,
        /** @var string|null Authorize.net Invoice Number (20 Characters Max) */
        public ?string $invoiceNumber = null,
        /** @var string|null Authorize.net Description (255 Characters Max) */
        public ?string $description = null,
    ) {
    }
}

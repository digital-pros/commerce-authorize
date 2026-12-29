<?php

declare(strict_types=1);

namespace digitalpros\commerce\authorize\responses;

use CraftCms\Commerce\Payment\Gateway\Contracts\RequestResponseInterface;
use Omnipay\Common\Message\ResponseInterface;

/**
 * Makes an Omnipay response from Authorize.net available to Commerce.
 *
 * @author Digital Pros <hello@digitalpros.co>
 * @since  6.0
 */
readonly class AuthorizeResponse implements RequestResponseInterface
{
    public function __construct(private ResponseInterface $response)
    {
    }

    public function isSuccessful(): bool
    {
        return $this->response->isSuccessful();
    }

    public function isProcessing(): bool
    {
        return false;
    }

    public function isRedirect(): bool
    {
        return false;
    }

    public function getRedirectMethod(): string
    {
        return '';
    }

    public function getRedirectData(): array
    {
        return [];
    }

    public function getRedirectUrl(): string
    {
        return '';
    }

    public function getTransactionReference(): string
    {
        return (string)$this->response->getTransactionReference();
    }

    public function getCode(): string
    {
        return (string)$this->response->getCode();
    }

    public function getData(): mixed
    {
        // The data is a SimpleXMLElement, which is saved as an array so that it can be read again for a refund.
        return json_decode((string)json_encode($this->response->getData()), true);
    }

    public function getMessage(): string
    {
        return (string)$this->response->getMessage();
    }
}

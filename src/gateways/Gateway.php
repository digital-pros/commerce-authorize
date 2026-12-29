<?php

declare(strict_types=1);

namespace digitalpros\commerce\authorize\gateways;

use CraftCms\Cms\Address\Elements\Address;
use CraftCms\Cms\Cp\SelectOptions;
use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\Support\Facades\Users;
use CraftCms\Cms\Ui\Controls\BooleanMenu;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\View\TemplateMode;
use CraftCms\Commerce\Exceptions\NotImplementedException;
use CraftCms\Commerce\Order\Carts;
use CraftCms\Commerce\Payment\Data\PaymentSource;
use CraftCms\Commerce\Payment\Data\Transaction;
use CraftCms\Commerce\Payment\Exceptions\PaymentException;
use CraftCms\Commerce\Payment\Exceptions\PaymentSourceException;
use CraftCms\Commerce\Payment\Forms\BasePaymentForm;
use CraftCms\Commerce\Payment\Gateway\Contracts\RequestResponseInterface;
use CraftCms\Commerce\Payment\Gateway\Gateway as BaseGateway;
use CraftCms\Commerce\Payment\Models\Transaction as TransactionRecord;
use CraftCms\Commerce\Payment\PaymentSources;
use digitalpros\commerce\authorize\events\AuthorizePaymentEvent;
use digitalpros\commerce\authorize\models\AuthorizePaymentForm;
use digitalpros\commerce\authorize\models\AuthorizePaymentSource;
use digitalpros\commerce\authorize\Plugin;
use digitalpros\commerce\authorize\responses\AuthorizeResponse;
use Illuminate\Http\Response;
use InvalidArgumentException;
use Omnipay\AuthorizeNet\AIMGateway;
use Omnipay\AuthorizeNet\CIMGateway;
use Omnipay\Common\CreditCard;
use Omnipay\Omnipay;
use Override;

use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

/**
 * Gateway represents Authorize.net gateway
 *
 * The class name is stored with each gateway in the project config, so it needs to stay the same between versions.
 *
 * @author Digital Pros <hello@digitalpros.co>
 * @since  1.0
 */
class Gateway extends BaseGateway
{
    // Settings
    // =========================================================================
    // Craft throws an error if a saved setting doesn't have a property, so each of the settings that Commerce 5 saved
    // needs to stay here, along with the types that it saved them as.

    public ?string $apiLoginId = null;

    public ?string $transactionKey = null;

    public ?string $publicKey = null;

    public bool|string|null $developerMode = null;

    public bool|string|null $acceptJS = null;

    public bool|string|null $disableAcceptData = null;

    public bool|string|null $voidRefunds = null;

    public bool|string|null $insertForm = null;

    public ?string $paymentButton = null;

    public bool|string|null $savePaymentMethods = null;

    public ?string $savedCardPrefix = null;

    public int|string|null $duplicateWindow = '120';

    /**
     * @var mixed No longer used, saved by Commerce 5.
     */
    public mixed $plans = null;

    /**
     * @var mixed No longer used, saved by Commerce 5.
     */
    public mixed $sendCartInfo = null;

    #[Override]
    public static function displayName(): string
    {
        return t('Authorize.net', category: 'commerce-authorize');
    }

    #[Override]
    public function settingsUi(UiContext $context = new UiContext()): ?Ui
    {
        $envVars = SelectOptions::getEnvTextExpanderTriggers();
        $label = fn(string $message): string => t($message, category: 'commerce-authorize');

        return Ui::make([
            Heading::make('authorize-credentials', $label('Authorize.net Credentials')),
            Field::make($label('API Login ID'), Text::make('apiLoginId')->dir('ltr')->textExpanderTriggers($envVars)),
            Field::make($label('Transaction Key'), Text::make('transactionKey')->dir('ltr')->textExpanderTriggers($envVars)),
            Field::make($label('Public Client Key'), Text::make('publicKey')->dir('ltr')->textExpanderTriggers($envVars)),
            Field::make($label('Developer Mode'), BooleanMenu::make('developerMode')->includeEnvVars()->value(BooleanMenu::optionValue($this->developerMode))),
            Field::make($label('Duplicate Transaction Window'), Text::make('duplicateWindow')->dir('ltr'))
                ->instructions($label('In seconds, specify the amount of time that should pass before a transaction is no longer considered a duplicate transaction. If this field is set to 0, no duplicate transaction window will be enforced. The default value of 120 (two minutes) is recommended for all transactions.')),
            Field::make($label('Accept.js'), Lightswitch::make('acceptJS')->value($this->isEnabled($this->acceptJS)))
                ->instructions($label('Enable this toggle to use Accept.js. Payment button changes are required unless using the default display below.')),

            Heading::make('authorize-refunds', $label('Authorize.net Refunds')),
            Field::make($label('Void if Refund Fails'), Lightswitch::make('voidRefunds')->value($this->isEnabled($this->voidRefunds)))
                ->instructions($label('Authorize.net does not allow refunds to process until they have settled (around 24 hours). This toggle automatically voids the transaction if the refund fails. The entire transaction will be voided, partial voiding is not possible.')),

            Heading::make('authorize-form', $label('Default Payment Form'))
                ->description($label('If you wish to use a custom form as outlined in the documentation, leave each toggle in this section disabled.')),
            Field::make($label('Insert the Default Form'), Lightswitch::make('insertForm')->value($this->isEnabled($this->insertForm)))
                ->instructions($label('Insert the default form when cart.gateway.getPaymentFormHtml is called in the checkout template.')),
            Field::make($label('Payment Button'), Text::make('paymentButton'))
                ->instructions($label('Customize the text that appears inside the submit button at the bottom of the form.')),
            Field::make($label('Remove Credit Card Data Before Submission (Accept.js)'), Lightswitch::make('disableAcceptData')->value($this->isEnabled($this->disableAcceptData)))
                ->instructions($label('Only applies when using the default form display in conjunction with Accept.js. See the documentation for additional details.')),

            Heading::make('authorize-sources', $label('Saved Payment Sources')),
            Field::make($label('Save Payment Sources?'), Lightswitch::make('savePaymentMethods')->value($this->supportsPaymentSources()))
                ->instructions($label('Payment sources are saved using the Authorize.net Customer Information Manager (CIM). **CIM must be enabled inside Authorize.net prior to enabling this feature.** After enabling stored payment sources, the only credit card information stored in the database will be the last four digits of the card number so that the card can be identified later (if Accept.js is not enabled).'))
                ->warning($label('If this feature is disabled after payment sources are saved, an error will be thrown if the customer tries to use or modify the payment source.')),
            Field::make($label('Saved Payment Method Label Prefix'), Text::make('savedCardPrefix'))
                ->instructions($label('Enter the text that should appear before the last four digits of the credit card number in the payment selector (i.e. ‘Saved Card - x’ will result in ‘Saved Card - x9999’). If Accept.js is enabled, the last four digits of the card number will not be added to this label. If the description field is filled by the customer, it will override the card name set in this field.')),
        ]);
    }

    // Payment Form
    // =========================================================================

    #[Override]
    public function getPaymentFormModel(): BasePaymentForm
    {
        return new AuthorizePaymentForm();
    }

    #[Override]
    public function getPaymentFormHtml(array $params): string
    {
        if ($this->usesAcceptJs()) {
            HtmlStack::jsFile($this->isDeveloperMode()
                ? 'https://jstest.authorize.net/v1/Accept.js'
                : 'https://js.authorize.net/v1/Accept.js');
            HtmlStack::script((string)file_get_contents(Plugin::getInstance()->getResourcesPath() . '/js/paymentForm.js'), key: 'commerce-authorize-form');
        }

        return template('commerce-authorize/paymentForm', array_merge([
            'gateway' => $this,
            'paymentForm' => $this->getPaymentFormModel(),
        ], $params, [
            'apiLoginId' => Env::parse($this->apiLoginId),
            'clientKey' => Env::parse($this->publicKey),
            'acceptJS' => $this->usesAcceptJs(),
            'eraseCardData' => $this->isEnabled($this->disableAcceptData),
            'insertForm' => $this->isEnabled($this->insertForm),
            'isCpRequest' => request()->isCpRequest(),
        ]), TemplateMode::Cp);
    }

    // Payments
    // =========================================================================

    #[Override]
    public function authorize(Transaction $transaction, BasePaymentForm $form): RequestResponseInterface
    {
        return $this->pay('authorize', $transaction, $form);
    }

    #[Override]
    public function purchase(Transaction $transaction, BasePaymentForm $form): RequestResponseInterface
    {
        return $this->pay('purchase', $transaction, $form);
    }

    #[Override]
    public function capture(Transaction $transaction, string $reference): RequestResponseInterface
    {
        return new AuthorizeResponse($this->api()->capture([
            ...$this->requestParams($transaction),
            'amount' => $transaction->paymentAmount,
            'currency' => $transaction->paymentCurrency,
            'transactionReference' => $reference,
        ])->send());
    }

    #[Override]
    public function refund(Transaction $transaction): RequestResponseInterface
    {
        $payment = $transaction->getParent();

        if ($payment === null) {
            throw new PaymentException(t('The transaction to refund could not be found.', category: 'commerce-authorize'));
        }

        // The card details are on the original transaction, so for a captured payment that's the authorization.
        // Only the reference comes from there, the amount is always the amount of this refund.
        $original = $payment;

        if ($payment->type === TransactionRecord::TYPE_CAPTURE && $payment->getParent()?->type === TransactionRecord::TYPE_AUTHORIZE) {
            $original = $payment->getParent();
        }

        $params = [
            ...$this->requestParams($transaction),
            'transactionReference' => $this->refundReference($original),
        ];

        $response = $this->api()->refund([
            ...$params,
            'amount' => $transaction->paymentAmount,
            'currency' => $transaction->paymentCurrency,
        ])->send();

        if ($response->isSuccessful() || !$this->isEnabled($this->voidRefunds)) {
            return new AuthorizeResponse($response);
        }

        // Voiding cancels the entire payment, so it can't be used for part of it.
        if ($transaction->paymentAmount < $payment->paymentAmount) {
            throw new PaymentException(t('Enter the full transaction amount to void the transaction, or disable void in the gateway settings.', category: 'commerce-authorize'));
        }

        return new AuthorizeResponse($this->api()->void($params)->send());
    }

    #[Override]
    public function completeAuthorize(Transaction $transaction): RequestResponseInterface
    {
        throw new NotImplementedException(t('This gateway does not support that functionality.', category: 'commerce'));
    }

    #[Override]
    public function completePurchase(Transaction $transaction): RequestResponseInterface
    {
        throw new NotImplementedException(t('This gateway does not support that functionality.', category: 'commerce'));
    }

    #[Override]
    public function processWebHook(): Response
    {
        throw new NotImplementedException(t('This gateway does not support that functionality.', category: 'commerce'));
    }

    // Saved Payment Sources
    // =========================================================================

    #[Override]
    public function createPaymentSource(BasePaymentForm $sourceData, int $customerId): PaymentSource
    {
        $form = $this->authorizeForm($sourceData);

        if (!$this->supportsPaymentSources()) {
            throw new PaymentSourceException(t('Payment sources are not supported by this gateway', category: 'commerce-authorize'));
        }

        $cart = app(Carts::class)->getCart();
        $customer = Users::getUserById($customerId);
        $billingAddress = $cart->getBillingAddress() ?? $customer?->getPrimaryBillingAddress();

        if ($billingAddress === null) {
            throw new PaymentSourceException(t('You need a billing address to save a payment source.', category: 'commerce-authorize'));
        }

        $card = $this->createCard($form, $billingAddress, $cart->getShippingAddress());

        // Omnipay can't update the existing payment profile when the card details were replaced with a token,
        // so the description needs to be unique for Authorize.net to create a new customer profile for each card.
        $description = 'Commerce Customer';

        if ($this->usesAcceptJs()) {
            $description .= ' - ' . $customerId . '-' . random_int(100000000, 999999999);
        }

        $response = $this->api(saved: true)->createCard([
            'name' => trim($billingAddress->getGivenName() . ' ' . $billingAddress->getFamilyName()),
            'email' => $cart->getEmail() ?: $customer?->email,
            'customerType' => 'individual',
            'customerId' => $customerId,
            'description' => $description,
            'forceCardUpdate' => true,
            'card' => $card,
            ...$this->acceptParams($form),
        ])->send();

        $token = $response->isSuccessful() ? $response->getCardReference() : null;

        if (!$token) {
            throw new PaymentSourceException((string)$response->getMessage());
        }

        return new AuthorizePaymentSource([
            // The same card can be saved again, which updates the existing payment source.
            'id' => app(PaymentSources::class)->getAllGatewayPaymentSourcesByCustomerId($this->id, $customerId)->firstWhere('token', $token)?->id,
            'customerId' => $customerId,
            'gatewayId' => $this->id,
            'token' => $token,
            'response' => (string)$response->getMessage(),
            'description' => ($this->savedCardPrefix . ($this->usesAcceptJs() ? '' : $card->getNumberLastFour())) ?: t('Saved Card', category: 'commerce-authorize'),
        ]);
    }

    #[Override]
    public function deletePaymentSource(string $token): bool
    {
        return $this->api(saved: true)->deleteCard((array)json_decode($token, true))->send()->isSuccessful();
    }

    // Supported Features
    // =========================================================================

    #[Override]
    public function supportsAuthorize(): bool
    {
        return true;
    }

    #[Override]
    public function supportsCapture(): bool
    {
        return true;
    }

    #[Override]
    public function supportsCompleteAuthorize(): bool
    {
        return false;
    }

    #[Override]
    public function supportsCompletePurchase(): bool
    {
        return false;
    }

    #[Override]
    public function supportsPaymentSources(): bool
    {
        return $this->isEnabled($this->savePaymentMethods);
    }

    #[Override]
    public function supportsPurchase(): bool
    {
        return true;
    }

    #[Override]
    public function supportsRefund(): bool
    {
        return true;
    }

    #[Override]
    public function supportsPartialRefund(): bool
    {
        return true;
    }

    #[Override]
    public function supportsWebhooks(): bool
    {
        return false;
    }

    /**
     * Whether developer mode is enabled
     */
    public function isDeveloperMode(): bool
    {
        return $this->isEnabled($this->developerMode);
    }

    // Protected Methods
    // =========================================================================

    /**
     * Returns the Omnipay gateway that creates the requests for Authorize.net.
     *
     * @param bool $saved Whether the request is for a card that is saved in the Customer Information Manager (CIM).
     */
    protected function api(bool $saved = false): AIMGateway
    {
        /** @var AIMGateway $api */
        $api = Omnipay::create('\\' . ($saved ? CIMGateway::class : AIMGateway::class));
        $api->setApiLoginId(Env::parse($this->apiLoginId));
        $api->setTransactionKey(Env::parse($this->transactionKey));
        $api->setDeveloperMode($this->isDeveloperMode());

        return $api;
    }

    // Private Methods
    // =========================================================================

    private function pay(string $action, Transaction $transaction, BasePaymentForm $form): RequestResponseInterface
    {
        $form = $this->authorizeForm($form);
        $order = $transaction->getOrder();
        $savedCard = $form->savedCardReference();

        event($event = new AuthorizePaymentEvent(
            transaction: $transaction,
            invoiceNumber: $order->getShortNumber(),
            description: t('Order', category: 'commerce') . ' #' . $transaction->orderId,
        ));

        $params = [
            ...$this->requestParams($transaction),
            'amount' => $transaction->paymentAmount,
            'currency' => $transaction->paymentCurrency,
            'invoiceNumber' => mb_substr((string)$event->invoiceNumber, 0, 20),
            'description' => mb_substr((string)$event->description, 0, 255),
            'clientIp' => (string)request()->ip(),
        ];

        // Authorize.net doesn't accept the IPv6 loopback address.
        if ($params['clientIp'] === '::1') {
            $params['clientIp'] = '127.0.0.1';
        }

        if ($savedCard !== null) {
            $params['cardReference'] = $savedCard;
        } else {
            $params['card'] = $this->createCard($form, $order->getBillingAddress(), $order->getShippingAddress(), $order->getEmail());
            $params += $this->acceptParams($form);
        }

        return new AuthorizeResponse($this->api(saved: $savedCard !== null)->$action($params)->send());
    }

    /**
     * Returns the parameters that every transaction request has.
     */
    private function requestParams(Transaction $transaction): array
    {
        $params = [
            // Authorize.net only allows 20 characters, so the order ID is used instead of the transaction hash.
            'transactionId' => mb_substr((string)($transaction->orderId ?? $transaction->hash), 0, 20),
        ];

        if ($this->duplicateWindow !== null && $this->duplicateWindow !== '') {
            $params['duplicateWindow'] = $this->duplicateWindow;
        }

        return $params;
    }

    /**
     * Returns the token that Accept.js replaced the card details with.
     */
    private function acceptParams(AuthorizePaymentForm $form): array
    {
        if (!$this->usesAcceptJs()) {
            return [];
        }

        // Never fall back to sending the card details when they're supposed to be replaced.
        if (!$form->hasAcceptToken()) {
            throw new PaymentException(t('The card details could not be verified. Please try again.', category: 'commerce-authorize'));
        }

        return [
            'opaqueDataDescriptor' => $form->tokenDescriptor,
            'opaqueDataValue' => $form->token,
        ];
    }

    /**
     * Returns the reference for a refund, which needs either the last four digits of the card or the saved card.
     */
    private function refundReference(Transaction $transaction): string
    {
        $reference = json_decode((string)$transaction->reference, true);

        if (!is_array($reference) || !empty($reference['card']['number']) || !empty($reference['cardReference'])) {
            return (string)$transaction->reference;
        }

        // The card number isn't available with Accept.js, but the response has the last four digits (i.e. XXXX1111).
        $response = $transaction->response;
        $response = is_string($response) ? json_decode($response, true) : $response;
        $accountNumber = $response['transactionResponse']['accountNumber'] ?? null;

        if (!is_string($accountNumber)) {
            throw new PaymentException(t('The card number for the transaction to refund could not be found.', category: 'commerce-authorize'));
        }

        // The expiration date isn't needed, so Authorize.net accepts a placeholder.
        $reference['card'] = ['number' => str_replace('X', '', $accountNumber), 'expiry' => 'XXXX'];

        return (string)json_encode($reference);
    }

    private function createCard(AuthorizePaymentForm $form, ?Address $billingAddress, ?Address $shippingAddress, ?string $email = null): CreditCard
    {
        $card = new CreditCard();
        $card->setFirstName($form->firstName);
        $card->setLastName($form->lastName);

        if (!$this->usesAcceptJs()) {
            $card->setNumber($form->number);
            $card->setExpiryMonth($form->month);
            $card->setExpiryYear($form->year);
            $card->setCvv($form->cvv);
        }

        if ($billingAddress !== null) {
            // The names on the card and the billing address are used for each other when one of them is empty.
            $card->setFirstName($form->firstName ?: $billingAddress->getGivenName());
            $card->setLastName($form->lastName ?: $billingAddress->getFamilyName());
            $card->setBillingFirstName($billingAddress->getGivenName() ?: $form->firstName);
            $card->setBillingLastName($billingAddress->getFamilyName() ?: $form->lastName);
            $card->setBillingCompany($billingAddress->getOrganization());
            $card->setBillingAddress1($billingAddress->getAddressLine1());
            $card->setBillingAddress2($billingAddress->getAddressLine2());
            $card->setBillingCity($billingAddress->getLocality());
            $card->setBillingState($billingAddress->getAdministrativeArea());
            $card->setBillingPostcode($billingAddress->getPostalCode());
            $card->setBillingCountry($billingAddress->getCountryCode());
        }

        if ($shippingAddress !== null) {
            $card->setShippingFirstName($shippingAddress->getGivenName());
            $card->setShippingLastName($shippingAddress->getFamilyName());
            $card->setShippingCompany($shippingAddress->getOrganization());
            $card->setShippingAddress1($shippingAddress->getAddressLine1());
            $card->setShippingAddress2($shippingAddress->getAddressLine2());
            $card->setShippingCity($shippingAddress->getLocality());
            $card->setShippingState($shippingAddress->getAdministrativeArea());
            $card->setShippingPostcode($shippingAddress->getPostalCode());
            $card->setShippingCountry($shippingAddress->getCountryCode());
        }

        $card->setEmail($email);

        return $card;
    }

    private function authorizeForm(BasePaymentForm $form): AuthorizePaymentForm
    {
        if (!$form instanceof AuthorizePaymentForm) {
            throw new InvalidArgumentException(sprintf('%s only accepts %s objects.', self::class, AuthorizePaymentForm::class));
        }

        return $form;
    }

    private function usesAcceptJs(): bool
    {
        return $this->isEnabled($this->acceptJS);
    }

    private function isEnabled(bool|string|null $setting): bool
    {
        return Env::parseBoolean($setting) ?? false;
    }
}

<?php
/**
 * @link https://craftcms.com/
 * @copyright Copyright (c) Digital Pros, LLC
 * @license https://craftcms.github.io/license/
 */

namespace digitalpros\commerce\authorize\events;

use craft\commerce\elements\Subscription;
use DateTime;
use yii\base\Event;

/**
 * Class SubscriptionSuspendEvent
 *
 * @author Digital Pros <hello@digitalpros.co>
 * @since 2.0
 */
class SubscriptionSuspendEvent extends Event
{
    // Properties
    // ==========================================================================

    /**
     * @var Subscription Subscription
     */
    public $subscription;

    /**
     * @var DateTime Date the subscription was suspended
     */
    public $suspensionDate;

    /**
     * @var DateTime Date subscription paid until
     */
    public $paidUntil;
}

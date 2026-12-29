<?php

declare(strict_types=1);

namespace digitalpros\commerce\authorize;

use CraftCms\Cms\Plugin\Plugin as BasePlugin;
use CraftCms\Commerce\Payment\Gateway\GatewayTypes;
use digitalpros\commerce\authorize\gateways\Gateway;

/**
 * Plugin represents the Authorize.net plugin.
 *
 * @author Digital Pros <hello@digitalpros.co>
 * @since  1.0
 */
class Plugin extends BasePlugin
{
    public function boot(GatewayTypes $gatewayTypes): void
    {
        $gatewayTypes->register(Gateway::class);
    }
}

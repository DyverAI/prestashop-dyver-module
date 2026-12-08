<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Dyver\Module\Dyver\ShopContext;
use Shop;

/** Which shop this is to Dyver. Kept through disconnects and module reinstalls, so a reconnect finds the shop's templates again. */
final class StoreIdentity
{
    private const INSTANCE_ID = 'DYVER_INSTANCE_ID';

    /** @var ShopContext */
    private $shop;

    public function __construct(ShopContext $shop)
    {
        $this->shop = $shop;
    }

    public function instanceId(): string
    {
        [$shopId, $groupId] = $this->shop();
        $instanceId = \Configuration::get(self::INSTANCE_ID, null, $groupId, $shopId);

        if (is_string($instanceId) && '' !== $instanceId) {
            return $instanceId;
        }
        $instanceId = bin2hex(random_bytes(16));
        \Configuration::updateValue(self::INSTANCE_ID, $instanceId, false, $groupId, $shopId);

        return $instanceId;
    }

    /** @return array{0: int, 1: int} */
    private function shop(): array
    {
        $id = $this->shop->shopId();

        return [$id, (int) \Shop::getGroupFromShop($id, true)];
    }
}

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

use Configuration;
use Dyver\Module\Dyver\ShopContext;
use Shop;

/** Keyed by shop id: in a multistore install each shop registers on its own URL with its own secret. */
final class ConnectionStore
{
    public const CONFIGURATION_KEYS = [self::CONNECTION, self::LAST_REQUEST];

    private const CONNECTION = 'DYVER_CONNECTION';
    private const LAST_REQUEST = 'DYVER_LAST_REQUEST';

    /** @var SecretBox */
    private $secretBox;
    /** @var ShopContext */
    private $shop;

    public function __construct(SecretBox $secretBox, ShopContext $shop)
    {
        $this->secretBox = $secretBox;
        $this->shop = $shop;
    }

    public function current(?int $shopId = null): ?Connection
    {
        [$shopId, $groupId] = $this->shop($shopId);
        $raw = \Configuration::get(self::CONNECTION, null, $groupId, $shopId);
        if (!is_string($raw) || '' === $raw) {
            return null;
        }
        $lastRequest = \Configuration::get(self::LAST_REQUEST, null, $groupId, $shopId);

        return Connection::fromJson($raw, is_string($lastRequest) && '' !== $lastRequest ? $lastRequest : null);
    }

    public function secret(?int $shopId = null): ?string
    {
        $connection = $this->current($shopId);

        return null === $connection ? null : $this->secretBox->open($connection->sealedSecret);
    }

    public function replace(string $connectionId, string $storeUrl, string $secret, string $customerName): Connection
    {
        $connection = new Connection(
            $connectionId,
            $storeUrl,
            $this->secretBox->seal($secret),
            $customerName,
            [],
            date('Y-m-d H:i:s'),
            null
        );
        $this->save($connection);

        return $connection;
    }

    /** @param list<string> $markets */
    public function setMarkets(Connection $connection, array $markets): Connection
    {
        $updated = $connection->withMarkets($markets);
        $this->save($updated);

        return $updated;
    }

    /** Puts back the connection a failed reconnect replaced, or leaves none. */
    public function restore(?Connection $previous): void
    {
        if (null === $previous) {
            $this->clear();

            return;
        }
        $this->save($previous);
    }

    public function clear(): void
    {
        [$shopId, $groupId] = $this->shop(null);
        foreach (self::CONFIGURATION_KEYS as $key) {
            \Configuration::updateValue($key, '', false, $groupId, $shopId);
        }
    }

    /** At most once a minute, so a busy push does not write the configuration on every request. */
    public function touch(): void
    {
        $connection = $this->current();
        if (null === $connection) {
            return;
        }
        $last = null === $connection->lastRequestAt ? 0 : (int) strtotime($connection->lastRequestAt);
        if ($last > time() - 60) {
            return;
        }
        [$shopId, $groupId] = $this->shop(null);
        \Configuration::updateValue(self::LAST_REQUEST, date('Y-m-d H:i:s'), false, $groupId, $shopId);
    }

    private function save(Connection $connection): void
    {
        [$shopId, $groupId] = $this->shop(null);
        \Configuration::updateValue(self::CONNECTION, $connection->toJson(), false, $groupId, $shopId);
    }

    /** @return array{0: int, 1: int} */
    private function shop(?int $shopId): array
    {
        $id = $shopId ?? $this->shop->shopId();

        return [$id, (int) \Shop::getGroupFromShop($id, true)];
    }
}

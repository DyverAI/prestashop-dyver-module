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

final class Connection
{
    /** @var string */
    public $connectionId;
    /** @var string */
    public $storeUrl;
    /** @var string */
    public $sealedSecret;
    /** @var string */
    public $customerName;
    /** @var list<string> */
    public $markets;
    /** @var string */
    public $connectedAt;
    /** @var string|null */
    public $lastRequestAt;

    /** @param list<string> $markets */
    public function __construct(string $connectionId, string $storeUrl, string $sealedSecret, string $customerName, array $markets, string $connectedAt, ?string $lastRequestAt)
    {
        $this->connectionId = $connectionId;
        $this->storeUrl = $storeUrl;
        $this->sealedSecret = $sealedSecret;
        $this->customerName = $customerName;
        $this->markets = $markets;
        $this->connectedAt = $connectedAt;
        $this->lastRequestAt = $lastRequestAt;
    }

    public static function fromJson(string $json, ?string $lastRequestAt): ?self
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }
        $markets = [];
        foreach (is_array($data['markets'] ?? null) ? $data['markets'] : [] as $market) {
            if (is_string($market)) {
                $markets[] = $market;
            }
        }

        return new self(
            self::string($data['connectionId'] ?? null),
            self::string($data['storeUrl'] ?? null),
            self::string($data['sealedSecret'] ?? null),
            self::string($data['customerName'] ?? null),
            $markets,
            self::string($data['connectedAt'] ?? null),
            $lastRequestAt
        );
    }

    public function toJson(): string
    {
        return (string) json_encode([
            'connectionId' => $this->connectionId,
            'storeUrl' => $this->storeUrl,
            'sealedSecret' => $this->sealedSecret,
            'customerName' => $this->customerName,
            'markets' => $this->markets,
            'connectedAt' => $this->connectedAt,
        ]);
    }

    /** @param list<string> $markets */
    public function withMarkets(array $markets): self
    {
        $copy = clone $this;
        $copy->markets = $markets;

        return $copy;
    }

    /** @param mixed $value */
    private static function string($value): string
    {
        return is_string($value) ? $value : '';
    }
}

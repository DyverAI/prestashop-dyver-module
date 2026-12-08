<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Catalog\Upsert;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** `reasons` on an accepted item are warnings: the product was written, something around it was not. */
final class UpsertResult
{
    /** @var string */
    public $reference;
    /** @var bool */
    public $accepted;
    /** @var bool */
    public $created;
    /** @var int|null */
    public $productId;
    /** @var list<string> */
    public $reasons;

    /** @param list<string> $reasons */
    public function __construct(string $reference, bool $accepted, bool $created, ?int $productId, array $reasons)
    {
        $this->reference = $reference;
        $this->accepted = $accepted;
        $this->created = $created;
        $this->productId = $productId;
        $this->reasons = $reasons;
    }

    /** @param list<string> $reasons */
    public static function refused(string $reference, array $reasons): self
    {
        return new self($reference, false, false, null, $reasons);
    }

    /** @return array{key: string, accepted: bool, created: bool, reasons: list<string>} */
    public function toArray(): array
    {
        return [
            'key' => $this->reference,
            'accepted' => $this->accepted,
            'created' => $this->created,
            'reasons' => $this->reasons,
        ];
    }
}

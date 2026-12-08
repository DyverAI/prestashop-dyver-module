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

/** Stops one item, with reasons a merchant can read; the transaction around it is rolled back. */
final class ItemRejected extends \RuntimeException
{
    /** @var list<string> */
    private $reasons;

    /** @param list<string> $reasons */
    public function __construct(array $reasons)
    {
        parent::__construct(implode('; ', $reasons));
        $this->reasons = $reasons;
    }

    /** @return list<string> */
    public function reasons(): array
    {
        return $this->reasons;
    }
}

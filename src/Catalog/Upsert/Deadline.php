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

/** When one upsert request must stop downloading images, so it answers well before Dyver stops waiting. */
final class Deadline
{
    /** @var float */
    private $at;

    private function __construct(float $at)
    {
        $this->at = $at;
    }

    public static function in(int $seconds): self
    {
        return new self(microtime(true) + $seconds);
    }

    public function remaining(): float
    {
        return max(0.0, $this->at - microtime(true));
    }
}

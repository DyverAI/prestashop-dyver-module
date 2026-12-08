<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver;

if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShop\PrestaShop\Adapter\LegacyContext;

/** PrestaShop's context, which every request this module serves has; a missing part is a bug, not a state. */
final class ShopContext
{
    /** @var LegacyContext */
    private $legacy;

    public function __construct(LegacyContext $legacy)
    {
        $this->legacy = $legacy;
    }

    public function shop(): \Shop
    {
        $shop = $this->context()->shop;
        if (!$shop instanceof \Shop) {
            throw new \LogicException('No shop in the PrestaShop context');
        }

        return $shop;
    }

    public function shopId(): int
    {
        return (int) $this->shop()->id;
    }

    public function link(): \Link
    {
        $link = $this->context()->link;
        if (!$link instanceof \Link) {
            throw new \LogicException('No link builder in the PrestaShop context');
        }

        return $link;
    }

    private function context(): \Context
    {
        $context = $this->legacy->getContext();
        if (!$context instanceof \Context) {
            throw new \LogicException('No PrestaShop context');
        }

        return $context;
    }
}

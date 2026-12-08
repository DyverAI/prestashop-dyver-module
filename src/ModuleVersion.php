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

/** Autoloaded, unlike the main module class, which a Symfony admin request never includes. */
final class ModuleVersion
{
    public const VERSION = '0.1.0';
}

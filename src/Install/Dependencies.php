<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Prestashop\ModuleLibMboInstaller\DependencyBuilder;

/** The PrestaShop modules listed in module_dependencies.json, installed from the back office by PrestaShop's own widget. */
final class Dependencies
{
    /**
     * The widget's context while a dependency is missing, null once all are installed and enabled. Also answers
     * the widget's own install request, which ends the PHP request.
     *
     * @return array<string, mixed>|null
     */
    public function missing(): ?array
    {
        $module = \Module::getInstanceByName('dyver');
        if (!$module instanceof \Module) {
            return null;
        }
        try {
            $builder = new DependencyBuilder($module);
            if ($builder->areDependenciesMet()) {
                return null;
            }

            return $builder->handleDependencies();
        } catch (\Exception $exception) {
            \PrestaShopLogger::addLog('Dyver could not check its dependencies: ' . $exception->getMessage(), 2, null, 'dyver');

            return null;
        }
    }
}

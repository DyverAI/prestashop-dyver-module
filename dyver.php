<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

use Dyver\Module\Dyver\Install\Installer;
use Dyver\Module\Dyver\Tracking\ModuleTracking;

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

class Dyver extends Module
{
    public function __construct()
    {
        $this->name = 'dyver';
        $this->tab = 'administration';
        $this->version = '0.1.0';
        $this->author = 'Dyver';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
        $this->tabs = [
            [
                'class_name' => 'AdminDyverConnection',
                'route_name' => 'dyver_connection',
                'parent_class_name' => 'AdminCatalog',
                'visible' => true,
                'name' => 'Dyver',
                'wording' => 'Dyver',
                'wording_domain' => 'Modules.Dyver.Admin',
            ],
        ];

        parent::__construct();

        $this->displayName = $this->text('Dyver');
        $this->description = $this->text('Connects this shop to Dyver, which writes enriched product texts, features and images into it.');
        $this->confirmUninstall = $this->text('Dyver will no longer be able to send products to this shop. Products it already sent stay.');
    }

    public function install(): bool
    {
        if (!parent::install() || !(new Installer())->install()) {
            return false;
        }
        ModuleTracking::track(ModuleTracking::INSTALLED);

        return true;
    }

    public function uninstall(): bool
    {
        if (!(new Installer())->uninstall() || !parent::uninstall()) {
            return false;
        }
        ModuleTracking::track(ModuleTracking::UNINSTALLED);

        return true;
    }

    /** @param bool $force_all */
    public function enable($force_all = false)
    {
        if (!parent::enable($force_all)) {
            return false;
        }
        ModuleTracking::track(ModuleTracking::ENABLED);

        return true;
    }

    /** @param bool $force_all */
    public function disable($force_all = false)
    {
        if (!parent::disable($force_all)) {
            return false;
        }
        ModuleTracking::track(ModuleTracking::DISABLED);

        return true;
    }

    /** @return array<mixed> */
    public function runUpgradeModule()
    {
        $upgrade = parent::runUpgradeModule();
        if (!empty($upgrade['upgraded_to'])) {
            ModuleTracking::track(ModuleTracking::UPGRADED);
        }

        return $upgrade;
    }

    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    private function text(string $wording): string
    {
        $translated = $this->trans($wording, [], 'Modules.Dyver.Admin');

        return is_string($translated) ? $translated : $wording;
    }

    public function getContent(): void
    {
        $link = null === $this->context ? null : $this->context->link;
        if (!$link instanceof Link) {
            throw new LogicException('No link builder in the PrestaShop context');
        }
        Tools::redirectAdmin($link->getAdminLink('AdminDyverConnection'));
    }
}

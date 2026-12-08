<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Catalog;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Dyver\Module\Dyver\ModuleVersion;
use Dyver\Module\Dyver\ShopContext;

final class StoreReader
{
    /** @var ShopLanguages */
    private $languages;
    /** @var ShopContext */
    private $shop;

    public function __construct(ShopLanguages $languages, ShopContext $shop)
    {
        $this->languages = $languages;
        $this->shop = $shop;
    }

    /** @return array<string, mixed> */
    public function read(): array
    {
        $shop = $this->shop->shop();

        return [
            'platform' => 'prestashop',
            'platformVersion' => _PS_VERSION_,
            'pluginVersion' => ModuleVersion::VERSION,
            'name' => (string) $shop->name,
            'defaultLanguage' => $this->languages->defaultIso(),
            'languages' => array_map(static function (array $language): string {
                return $language['iso'];
            }, $this->languages->all()),
        ];
    }
}

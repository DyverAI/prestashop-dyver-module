<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Tests\Unit;

use Dyver\Module\Dyver\ModuleVersion;
use Dyver\Module\Dyver\Tracking\ModuleTracking;
use PHPUnit\Framework\TestCase;

final class ModuleTrackingTest extends TestCase
{
    public function testEventsCarryOnlyTheShopAndItsVersions(): void
    {
        self::assertSame(
            [
                'shop_url' => 'https://shop.example',
                'ps_version' => '9.2.1',
                'php_version' => '8.5.0',
                'module_version' => ModuleVersion::VERSION,
            ],
            ModuleTracking::properties('https://shop.example', '9.2.1', '8.5.0')
        );
    }

    public function testTheDependencyListNamesWhatPrestaShopRequires(): void
    {
        $file = file_get_contents(__DIR__ . '/../../module_dependencies.json');
        self::assertIsString($file);
        $names = array_column(json_decode($file, true)['dependencies'], 'name');

        self::assertSame(['ps_accounts', 'ps_eventbus'], $names);
    }
}

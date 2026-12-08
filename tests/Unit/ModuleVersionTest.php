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
use PHPUnit\Framework\TestCase;

/** The Addons validator reads the version as a literal in dyver.php, so it is written twice. */
final class ModuleVersionTest extends TestCase
{
    public function testMainClassDeclaresTheSameVersion(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../dyver.php');

        self::assertSame(1, preg_match('/\$this->version = \'([^\']+)\';/', $source, $match));
        self::assertSame(ModuleVersion::VERSION, $match[1]);
    }
}

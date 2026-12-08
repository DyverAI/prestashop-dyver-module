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

use Dyver\Module\Dyver\Catalog\Upsert\ProductUpserter;
use PHPUnit\Framework\TestCase;

final class ProductTypeTest extends TestCase
{
    public function testANewProductWithoutCombinationsIsStandard(): void
    {
        self::assertSame('standard', ProductUpserter::productType(true, false, ''));
    }

    public function testCombinationsSentMakeTheProductACombinationsProduct(): void
    {
        self::assertSame('combinations', ProductUpserter::productType(true, true, ''));
        self::assertSame('combinations', ProductUpserter::productType(false, true, 'standard'));
    }

    public function testAPushWithoutCombinationsKeepsAnExistingProductsType(): void
    {
        self::assertSame('combinations', ProductUpserter::productType(false, false, 'combinations'));
        self::assertSame('virtual', ProductUpserter::productType(false, false, 'virtual'));
    }
}

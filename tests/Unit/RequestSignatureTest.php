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

use Dyver\Module\Dyver\Security\RequestSignature;
use PHPUnit\Framework\TestCase;

final class RequestSignatureTest extends TestCase
{
    private const BODY = '{"locale":"en_US","items":[]}';

    public function testItMatchesTheVectorDyversSigningIsTestedAgainst(): void
    {
        self::assertSame(
            'ef82fe54042a83dfbf2351c427b55eb69bb73c6970f7224bf7dbd02bae220092',
            RequestSignature::sign('dyv_sec_test', RequestSignature::DYVER_TO_STORE, '1794300000', '00000000-0000-4000-8000-000000000000', 'POST', '/dyver/v1/products:upsert', self::BODY)
        );
    }

    public function testItRefusesATimestampOutsideFiveMinutes(): void
    {
        $signature = RequestSignature::sign('secret', RequestSignature::DYVER_TO_STORE, '1794300000', 'id', 'GET', '/index.php?fc=module', '');

        self::assertTrue(RequestSignature::verify('secret', '1794300000', 'id', $signature, 'GET', '/index.php?fc=module', '', 1794300300));
        self::assertFalse(RequestSignature::verify('secret', '1794300000', 'id', $signature, 'GET', '/index.php?fc=module', '', 1794300301));
    }

    public function testItRefusesAnAlteredQuery(): void
    {
        $signature = RequestSignature::sign('secret', RequestSignature::DYVER_TO_STORE, '1794300000', 'id', 'GET', '/index.php?fc=module&category=4', '');

        self::assertFalse(RequestSignature::verify('secret', '1794300000', 'id', $signature, 'GET', '/index.php?fc=module&category=5', '', 1794300000));
    }

    public function testItRefusesASignatureMadeForTheOtherDirection(): void
    {
        $signature = RequestSignature::sign('secret', RequestSignature::STORE_TO_DYVER, '1794300000', 'id', 'POST', '/v1/x', '');

        self::assertFalse(RequestSignature::verify('secret', '1794300000', 'id', $signature, 'POST', '/v1/x', '', 1794300000));
    }
}

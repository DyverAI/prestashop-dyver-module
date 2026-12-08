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

use Dyver\Module\Dyver\Security\BlockedAddress;
use Dyver\Module\Dyver\Security\PublicAddress;
use PHPUnit\Framework\TestCase;

final class PublicAddressTest extends TestCase
{
    /** @dataProvider internal */
    public function testAnInternalAddressIsNotPublic(string $ip): void
    {
        self::assertFalse(PublicAddress::isPublic($ip));
    }

    /** @return iterable<string, array{string}> */
    public static function internal(): iterable
    {
        yield 'loopback' => ['127.0.0.1'];
        yield 'cloud metadata' => ['169.254.169.254'];
        yield 'private 10' => ['10.1.2.3'];
        yield 'private 172' => ['172.20.0.1'];
        yield 'private 192' => ['192.168.1.10'];
        yield 'carrier-grade NAT' => ['100.64.0.1'];
        yield 'this network' => ['0.0.0.0'];
        yield 'multicast' => ['224.0.0.1'];
        yield 'IPv6 loopback' => ['::1'];
        yield 'IPv6 unique local' => ['fd00::1'];
        yield 'IPv6 link-local' => ['fe80::1'];
        yield 'IPv4 inside IPv6' => ['::ffff:127.0.0.1'];
        yield 'NAT64 to metadata' => ['64:ff9b::a9fe:a9fe'];
        yield '6to4 to private' => ['2002:0a00:0001::'];
        yield 'not an address' => ['example.com'];
    }

    /** @dataProvider public */
    public function testAPublicAddressIsPublic(string $ip): void
    {
        self::assertTrue(PublicAddress::isPublic($ip));
    }

    /** @return iterable<string, array{string}> */
    public static function public(): iterable
    {
        yield 'IPv4' => ['93.184.215.14'];
        yield 'IPv4 next to a private range' => ['172.32.0.1'];
        yield 'IPv6' => ['2606:2800:21f:cb07:6820:80da:af6b:8b2c'];
        yield 'IPv6 in brackets' => ['[2606:4700::1111]'];
    }

    public function testALiteralAddressResolvesToItself(): void
    {
        self::assertSame('93.184.215.14', PublicAddress::resolve('93.184.215.14'));
    }

    public function testAHostThatPointsInsideIsBlocked(): void
    {
        $this->expectException(BlockedAddress::class);
        PublicAddress::resolve('localhost');
    }

    public function testAHostThatDoesNotResolveIsBlocked(): void
    {
        $this->expectException(BlockedAddress::class);
        PublicAddress::resolve('nothing.invalid');
    }
}

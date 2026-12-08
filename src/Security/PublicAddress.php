<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Security;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Image links come from pages anyone can write, so a host passes only when every address it resolves to is public. */
final class PublicAddress
{
    private const BLOCKED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    /** IPv6 prefixes that carry an IPv4 address, which is what the connection really reaches. */
    private const EMBEDDED_IPV4 = ['::ffff:0:0/96' => 12, '64:ff9b::/96' => 12, '2002::/16' => 2];

    public static function isPublic(string $ip): bool
    {
        $binary = @inet_pton(trim($ip, '[]'));
        if (false === $binary) {
            return false;
        }
        if (16 === strlen($binary)) {
            foreach (self::EMBEDDED_IPV4 as $prefix => $offset) {
                if (self::within($binary, $prefix)) {
                    $embedded = inet_ntop(substr($binary, $offset, 4));

                    return false !== $embedded && self::isPublic($embedded);
                }
            }
        }
        foreach (self::BLOCKED as $range) {
            if (self::within($binary, $range)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The address to connect to, once every address of the host has been checked.
     *
     * @throws BlockedAddress
     */
    public static function resolve(string $host): string
    {
        $literal = trim($host, '[]');
        if (false !== filter_var($literal, FILTER_VALIDATE_IP)) {
            $addresses = [$literal];
        } else {
            $addresses = gethostbynamel($host) ?: [];
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                if (is_string($record['ipv6'] ?? null)) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }
        if ([] === $addresses) {
            throw new BlockedAddress();
        }
        foreach ($addresses as $address) {
            if (!self::isPublic($address)) {
                throw new BlockedAddress();
            }
        }

        return $addresses[0];
    }

    private static function within(string $binary, string $range): bool
    {
        [$network, $bits] = explode('/', $range);
        $start = (string) inet_pton($network);
        if (strlen($start) !== strlen($binary)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (0 !== substr_compare($binary, $start, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if (0 === $rest) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($binary[$bytes]) & $mask) === (ord($start[$bytes]) & $mask);
    }
}

<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Seals the shared secret with the shop's own cookie key, so a copy of the configuration table alone cannot sign. */
final class SecretBox
{
    public function seal(string $plain): string
    {
        return (new \PhpEncryption(self::cookieKey()))->encrypt($plain);
    }

    /** Null when the shop's key changed since the connection was made; the shop must connect again. */
    public function open(string $sealed): ?string
    {
        if ('' === $sealed) {
            return null;
        }
        try {
            $plain = (new \PhpEncryption(self::cookieKey()))->decrypt($sealed);
        } catch (\Exception $exception) {
            return null;
        }

        return is_string($plain) && '' !== $plain ? $plain : null;
    }

    /** Read through constant() because the Addons validator's analyser does not know this PrestaShop constant. */
    private static function cookieKey(): string
    {
        return (string) \constant('_NEW_COOKIE_KEY_');
    }
}

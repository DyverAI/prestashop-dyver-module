<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Tracking;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Dyver\Module\Dyver\ModuleVersion;

/**
 * Module lifecycle events for PrestaShop's partner lead report, sent to their Segment source in the shape
 * of their reference module. Carries no merchant or customer data.
 */
final class ModuleTracking
{
    public const INSTALLED = 'Module Installed';
    public const UNINSTALLED = 'Module Uninstalled';
    public const ENABLED = 'Module Enabled';
    public const DISABLED = 'Module Disabled';
    public const UPGRADED = 'Module Upgraded';
    public const CONFIGURED = 'Module Configured';

    private const WRITE_KEY = 'AgqeWVEItnROTHgQHvOKnAa3Bso7w0nj';
    private const MODULE_NAME = 'dyver';
    private const CONNECT_TIMEOUT_SECONDS = 2;

    public static function track(string $event): void
    {
        try {
            \Segment\Segment::init(self::WRITE_KEY, ['timeout' => self::CONNECT_TIMEOUT_SECONDS]);
            \Segment\Segment::track([
                'anonymousId' => self::MODULE_NAME,
                'event' => $event,
                'properties' => self::properties(self::shopUrl(), _PS_VERSION_, PHP_VERSION),
            ]);
            \Segment\Segment::flush();
        } catch (\Throwable $exception) {
            if (class_exists('PrestaShopLogger')) {
                \PrestaShopLogger::addLog('Dyver tracking failed: ' . $exception->getMessage(), 2, null, self::MODULE_NAME);
            }
        }
    }

    /** @return array{shop_url: string, ps_version: string, php_version: string, module_version: string} */
    public static function properties(string $shopUrl, string $psVersion, string $phpVersion): array
    {
        return [
            'shop_url' => $shopUrl,
            'ps_version' => $psVersion,
            'php_version' => $phpVersion,
            'module_version' => ModuleVersion::VERSION,
        ];
    }

    private static function shopUrl(): string
    {
        foreach (['_PS_BASE_URL_SSL_', '_PS_BASE_URL_'] as $name) {
            $url = defined($name) ? constant($name) : null;
            if (is_string($url)) {
                return $url;
            }
        }

        return '';
    }
}

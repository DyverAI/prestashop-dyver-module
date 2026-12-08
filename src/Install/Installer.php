<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Dyver\Module\Dyver\Connection\ConnectionStore;

final class Installer
{
    public function install(): bool
    {
        $db = \Db::getInstance();
        $prefix = _DB_PREFIX_;
        $engine = _MYSQL_ENGINE_;
        $queries = [
            "CREATE TABLE IF NOT EXISTS `{$prefix}dyver_request` (
                `request_hash` CHAR(64) NOT NULL,
                `seen_at` DATETIME NOT NULL,
                PRIMARY KEY (`request_hash`),
                KEY `seen_at` (`seen_at`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4",
        ];
        foreach ($queries as $query) {
            if (!$db->execute($query)) {
                return false;
            }
        }

        return true;
    }

    public function uninstall(): bool
    {
        $db = \Db::getInstance();
        foreach (['dyver_request'] as $table) {
            if (!$db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . $table . '`')) {
                return false;
            }
        }
        foreach (ConnectionStore::CONFIGURATION_KEYS as $key) {
            \Configuration::deleteByName($key);
        }

        return true;
    }
}

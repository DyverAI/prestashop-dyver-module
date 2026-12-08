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

use Db;

/** Typed reads over `Db`, which hands back loosely typed rows. */
final class Rows
{
    /** @return list<array<string, mixed>> */
    public static function all(\DbQuery $query): array
    {
        $rows = \Db::getInstance()->executeS($query->build());
        if (!is_array($rows)) {
            return [];
        }
        $typed = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $columns = [];
            foreach ($row as $column => $value) {
                $columns[(string) $column] = $value;
            }
            $typed[] = $columns;
        }

        return $typed;
    }

    /** @return array<string, mixed>|null */
    public static function one(\DbQuery $query): ?array
    {
        $rows = self::all($query->limit(1));

        return $rows[0] ?? null;
    }

    /** @param mixed $value */
    public static function int($value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** @param mixed $value */
    public static function string($value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * A field of an ObjectModel's `$definition`, such as `size` or `validate`.
     *
     * @param array<mixed> $definition the model's static `$definition`
     *
     * @return array<string, mixed>
     */
    public static function field(array $definition, string $field): array
    {
        $fields = $definition['fields'] ?? null;
        $entry = is_array($fields) ? ($fields[$field] ?? null) : null;
        if (!is_array($entry)) {
            return [];
        }
        $typed = [];
        foreach ($entry as $key => $value) {
            $typed[(string) $key] = $value;
        }

        return $typed;
    }
}

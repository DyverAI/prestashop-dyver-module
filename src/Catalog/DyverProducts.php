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

use Shop;

/** The shop's own view of products Dyver reports pushing: Dyver knows the reference, only the shop knows whether it is live. */
final class DyverProducts
{
    /**
     * @param list<string> $references
     *
     * @return array<string, array{productId: int, name: string|null, active: bool}>
     */
    public function byReference(array $references, int $languageId): array
    {
        if ([] === $references) {
            return [];
        }
        $quoted = array_map(static function (string $reference): string {
            return "'" . pSQL($reference) . "'";
        }, $references);
        $rows = Rows::all((new \DbQuery())
            ->select('p.reference, p.id_product, product_shop.active, pl.name')
            ->from('product', 'p')
            ->join(\Shop::addSqlAssociation('product', 'p'))
            ->leftJoin('product_lang', 'pl', 'pl.id_product = p.id_product AND pl.id_lang = ' . $languageId . \Shop::addSqlRestrictionOnLang('pl'))
            ->where('p.reference IN (' . implode(', ', $quoted) . ')'));
        $products = [];
        foreach ($rows as $row) {
            $products[Rows::string($row['reference'])] = [
                'productId' => Rows::int($row['id_product']),
                'name' => null === $row['name'] ? null : Rows::string($row['name']),
                'active' => (bool) $row['active'],
            ];
        }

        return $products;
    }
}

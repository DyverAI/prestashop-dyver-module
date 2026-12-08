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

use Dyver\Module\Dyver\ShopContext;
use Shop;

/** The shop's category tree under its home category, with how many products each holds. */
final class CategoryReader
{
    /** @var ShopContext */
    private $shop;

    public function __construct(ShopContext $shop)
    {
        $this->shop = $shop;
    }

    /** @return array{nleft: int, nright: int, id: int}|null */
    public function home(): ?array
    {
        $query = (new \DbQuery())
            ->select('id_category, nleft, nright')
            ->from('category')
            ->where('id_category = ' . (int) $this->shop->shop()->id_category);
        $row = Rows::one($query);
        if (null === $row) {
            return null;
        }

        return ['id' => Rows::int($row['id_category']), 'nleft' => Rows::int($row['nleft']), 'nright' => Rows::int($row['nright'])];
    }

    /** @return list<array{id: string, name: string, parent: string|null, position: int, enabled: bool, products: int, ownProducts: int}> */
    public function read(int $languageId): array
    {
        $home = $this->home();
        if (null === $home) {
            return [];
        }
        $categories = (new \DbQuery())
            ->select('c.id_category, c.id_parent, c.active, category_shop.position, cl.name')
            ->from('category', 'c')
            ->join(\Shop::addSqlAssociation('category', 'c'))
            ->leftJoin('category_lang', 'cl', 'cl.id_category = c.id_category AND cl.id_lang = ' . $languageId . \Shop::addSqlRestrictionOnLang('cl'))
            ->where('c.nleft >= ' . $home['nleft'] . ' AND c.nright <= ' . $home['nright'])
            ->orderBy('c.nleft');
        $deeper = (new \DbQuery())
            ->select('1')
            ->from('category_product', 'cp2')
            ->innerJoin('category', 'c2', 'c2.id_category = cp2.id_category')
            ->where('cp2.id_product = cp.id_product AND c2.nleft > c.nleft AND c2.nright < c.nright');
        $products = (new \DbQuery())
            ->select('cp.id_category, COUNT(*) AS products, SUM(NOT EXISTS (' . $deeper->build() . ')) AS own_products')
            ->from('category_product', 'cp')
            ->innerJoin('category', 'c', 'c.id_category = cp.id_category')
            ->join(\Shop::addSqlAssociation('product', 'cp'))
            ->groupBy('cp.id_category');
        $counts = [];
        foreach (Rows::all($products) as $count) {
            $counts[Rows::int($count['id_category'])] = [Rows::int($count['products']), Rows::int($count['own_products'])];
        }

        return array_map(static function (array $row) use ($home, $counts): array {
            $id = Rows::int($row['id_category']);

            return [
                'id' => (string) $id,
                'name' => Rows::string($row['name']),
                'parent' => $id === $home['id'] ? null : Rows::string($row['id_parent']),
                'position' => Rows::int($row['position']),
                'enabled' => (bool) $row['active'],
                'products' => $counts[$id][0] ?? 0,
                'ownProducts' => $counts[$id][1] ?? 0,
            ];
        }, Rows::all($categories));
    }
}

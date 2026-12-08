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

/** PrestaShop has no feature set per category, so usage counts tell Dyver which features matter in one. */
final class SchemaReader
{
    private const FIELDS = [
        ['code' => 'name', 'label' => 'Name', 'role' => 'name', 'translatable' => true],
        ['code' => 'description_short', 'label' => 'Short description', 'role' => 'short_description', 'translatable' => true],
        ['code' => 'description', 'label' => 'Description', 'role' => 'description', 'translatable' => true],
        ['code' => 'link_rewrite', 'label' => 'Friendly URL', 'role' => 'slug', 'translatable' => true],
        ['code' => 'meta_title', 'label' => 'Meta title', 'role' => 'meta_title', 'translatable' => true],
        ['code' => 'meta_description', 'label' => 'Meta description', 'role' => 'meta_description', 'translatable' => true],
        ['code' => 'brand', 'label' => 'Brand', 'role' => 'brand', 'translatable' => false],
        ['code' => 'ean13', 'label' => 'EAN-13', 'role' => 'gtin', 'translatable' => false],
        ['code' => 'mpn', 'label' => 'MPN', 'role' => 'mpn', 'translatable' => false],
    ];
    private const BRAND_LENGTH = 64;
    private const UNBOUNDED = 100000;

    /** @var ShopLanguages */
    private $languages;
    /** @var CategoryReader */
    private $categories;

    public function __construct(ShopLanguages $languages, CategoryReader $categories)
    {
        $this->languages = $languages;
        $this->categories = $categories;
    }

    /** @return array<string, mixed>|null null when the category is not in this shop */
    public function read(string $languageIso, int $categoryId): ?array
    {
        $languageId = $this->languages->idOf($languageIso) ?? $this->languages->defaultId();
        $home = $this->categories->home();
        $category = Rows::one((new \DbQuery())
            ->select('c.id_category, c.nleft, c.nright')
            ->from('category', 'c')
            ->join(\Shop::addSqlAssociation('category', 'c'))
            ->where('c.id_category = ' . $categoryId));
        if (null === $home || null === $category
            || Rows::int($category['nleft']) < $home['nleft'] || Rows::int($category['nright']) > $home['nright']) {
            return null;
        }
        $products = (new \DbQuery())
            ->select('cp.id_product')
            ->from('category_product', 'cp')
            ->join(\Shop::addSqlAssociation('product', 'cp'))
            ->where('cp.id_category = ' . $categoryId);
        $productCount = Rows::one((new \DbQuery())
            ->select('COUNT(DISTINCT p.id_product) AS n')
            ->from($products, 'p'));

        return [
            'language' => $languageIso,
            'languages' => array_map(static function (array $language): string {
                return $language['iso'];
            }, $this->languages->all()),
            'category' => ['id' => (string) $categoryId, 'products' => Rows::int($productCount['n'] ?? 0)],
            'keys' => [
                'product' => ['label' => 'Reference', 'maxLength' => $this->size('reference')],
                'variant' => ['label' => 'Combination reference', 'maxLength' => $this->size('reference')],
            ],
            'fields' => $this->fields(),
            'attributes' => $this->features($languageId, $products),
            'options' => $this->attributeGroups($languageId, $products),
        ];
    }

    /**
     * Only the name is required: the shop makes the friendly URL from it and every other field may stay empty.
     *
     * @return list<array<string, mixed>>
     */
    private function fields(): array
    {
        $fields = [];
        foreach (self::FIELDS as $field) {
            $field['required'] = 'name' === $field['code'];
            $size = 'brand' === $field['code'] ? self::BRAND_LENGTH : $this->size($field['code']);
            if ($size > 0 && $size < self::UNBOUNDED) {
                $field['maxLength'] = $size;
            }
            $fields[] = $field;
        }

        return $fields;
    }

    private function size(string $code): int
    {
        if ('description_short' === $code) {
            return Rows::int(\Configuration::get('PS_PRODUCT_SHORT_DESC_LIMIT')) ?: 800;
        }

        return Rows::int(Rows::field(\Product::$definition, $code)['size'] ?? 0);
    }

    /**
     * A feature takes free text, kept per language, when the shop has custom values or no predefined ones.
     *
     * @return list<array<string, mixed>>
     */
    private function features(int $languageId, \DbQuery $products): array
    {
        $usedBy = (new \DbQuery())
            ->select('COUNT(DISTINCT fp.id_product)')
            ->from('feature_product', 'fp')
            ->where('fp.id_feature = f.id_feature AND fp.id_product IN (' . $products->build() . ')');
        $customValues = (new \DbQuery())
            ->select('1')
            ->from('feature_value', 'fv')
            ->where('fv.id_feature = f.id_feature AND fv.custom = 1');
        $rows = Rows::all((new \DbQuery())
            ->select('f.id_feature, fl.name, (' . $usedBy->build() . ') AS used_by, EXISTS (' . $customValues->build() . ') AS custom_values')
            ->from('feature', 'f')
            ->join(\Shop::addSqlAssociation('feature', 'f'))
            ->leftJoin('feature_lang', 'fl', 'fl.id_feature = f.id_feature AND fl.id_lang = ' . $languageId)
            ->orderBy('f.position, f.id_feature'));
        $values = [];
        foreach (Rows::all((new \DbQuery())
            ->select("fv.id_feature, fv.id_feature_value, COALESCE(NULLIF(fvl.value, ''), fvd.value) AS label")
            ->from('feature_value', 'fv')
            ->leftJoin('feature_value_lang', 'fvl', 'fvl.id_feature_value = fv.id_feature_value AND fvl.id_lang = ' . $languageId)
            ->leftJoin('feature_value_lang', 'fvd', 'fvd.id_feature_value = fv.id_feature_value AND fvd.id_lang = ' . $this->languages->defaultId())
            ->where('fv.custom = 0')
            ->orderBy('fv.id_feature_value')) as $row) {
            $values[Rows::int($row['id_feature'])][] = ['id' => Rows::string($row['id_feature_value']), 'label' => Rows::string($row['label'])];
        }

        return array_map(static function (array $row) use ($values): array {
            $id = Rows::int($row['id_feature']);

            $allowsCustom = (bool) $row['custom_values'] || [] === ($values[$id] ?? []);

            return [
                'id' => (string) $id,
                'name' => Rows::string($row['name']),
                'type' => $allowsCustom ? 'text' : 'select',
                'translatable' => $allowsCustom,
                'multiple' => false,
                'allowsCustom' => $allowsCustom,
                'usedBy' => Rows::int($row['used_by']),
                'values' => $values[$id] ?? [],
            ];
        }, $rows);
    }

    /** @return list<array{id: string, name: string, usedBy: int, values: list<array{id: string, label: string}>}> */
    private function attributeGroups(int $languageId, \DbQuery $products): array
    {
        $usedBy = (new \DbQuery())
            ->select('COUNT(DISTINCT pa.id_product)')
            ->from('product_attribute', 'pa')
            ->innerJoin('product_attribute_combination', 'pac', 'pac.id_product_attribute = pa.id_product_attribute')
            ->innerJoin('attribute', 'a', 'a.id_attribute = pac.id_attribute')
            ->where('a.id_attribute_group = ag.id_attribute_group AND pa.id_product IN (' . $products->build() . ')');
        $rows = Rows::all((new \DbQuery())
            ->select("ag.id_attribute_group, COALESCE(NULLIF(agl.public_name, ''), agl.name) AS name, (" . $usedBy->build() . ') AS used_by')
            ->from('attribute_group', 'ag')
            ->join(\Shop::addSqlAssociation('attribute_group', 'ag'))
            ->leftJoin('attribute_group_lang', 'agl', 'agl.id_attribute_group = ag.id_attribute_group AND agl.id_lang = ' . $languageId)
            ->orderBy('ag.position, ag.id_attribute_group'));
        $values = [];
        foreach (Rows::all((new \DbQuery())
            ->select('a.id_attribute_group, a.id_attribute, al.name')
            ->from('attribute', 'a')
            ->join(\Shop::addSqlAssociation('attribute', 'a'))
            ->leftJoin('attribute_lang', 'al', 'al.id_attribute = a.id_attribute AND al.id_lang = ' . $languageId)
            ->orderBy('a.position, a.id_attribute')) as $row) {
            $values[Rows::int($row['id_attribute_group'])][] = ['id' => Rows::string($row['id_attribute']), 'label' => Rows::string($row['name'])];
        }

        return array_map(static function (array $row) use ($values): array {
            $id = Rows::int($row['id_attribute_group']);

            return [
                'id' => (string) $id,
                'name' => Rows::string($row['name']),
                'usedBy' => Rows::int($row['used_by']),
                'values' => $values[$id] ?? [],
            ];
        }, $rows);
    }
}

<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Catalog\Upsert;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Combination;
use Dyver\Module\Dyver\Catalog\CategoryReader;
use Dyver\Module\Dyver\Catalog\Rows;
use Dyver\Module\Dyver\Catalog\ShopLanguages;
use Product;
use Shop;

/** A new product is created disabled, at price zero and without stock, so nothing sells before the merchant reviews it. */
final class ProductUpserter
{
    private const TEXT_FIELDS = ['name', 'description', 'description_short', 'link_rewrite', 'meta_title', 'meta_description'];
    private const FIELD_LABELS = [
        'name' => 'name',
        'description' => 'description',
        'description_short' => 'short description',
        'link_rewrite' => 'friendly URL',
        'meta_title' => 'meta title',
        'meta_description' => 'meta description',
        'reference' => 'reference',
        'ean13' => 'EAN-13',
        'mpn' => 'MPN',
    ];

    /** @var ShopLanguages */
    private $languages;
    /** @var CategoryReader */
    private $categories;
    /** @var ImageImporter */
    private $images;

    public function __construct(ShopLanguages $languages, CategoryReader $categories, ImageImporter $images)
    {
        $this->languages = $languages;
        $this->categories = $categories;
        $this->images = $images;
    }

    /** @param array<mixed> $item */
    public function upsert(array $item, Deadline $deadline): UpsertResult
    {
        $reference = Rows::string($item['key'] ?? null);
        if ('' === $reference || !\Validate::isReference($reference)) {
            return UpsertResult::refused($reference, [sprintf('"%s" is not a reference the shop accepts.', $reference)]);
        }

        $db = \Db::getInstance();
        $db->execute('START TRANSACTION');
        try {
            [$product, $created, $warnings] = $this->write($reference, $item);
            $db->execute('COMMIT');
        } catch (ItemRejected $rejected) {
            $db->execute('ROLLBACK');

            return UpsertResult::refused($reference, $rejected->reasons());
        } catch (\Throwable $error) {
            $db->execute('ROLLBACK');

            return UpsertResult::refused($reference, [sprintf('The shop could not save the product: %s', $error->getMessage())]);
        }

        $legends = [];
        foreach ($this->languages->all() as $language) {
            $legends[$language['id']] = $this->localized($product->name, $language['id']);
        }
        $warnings = array_merge($warnings, $this->images->replace((int) $product->id, $this->strings($item['images'] ?? []), $legends, $deadline));

        return new UpsertResult($reference, true, $created, (int) $product->id, $warnings);
    }

    /** A push without combinations leaves an existing product's type alone, since its combinations stay in the shop. */
    public static function productType(bool $created, bool $sendsCombinations, string $current): string
    {
        if ($sendsCombinations) {
            return 'combinations';
        }

        return $created ? 'standard' : $current;
    }

    /**
     * Products of every shop share one table, so another shop's product with this reference must not match.
     *
     * @return list<array<string, mixed>>
     */
    private function productsWithReference(string $reference): array
    {
        $query = new \DbQuery();
        $query->select('p.id_product');
        $query->from('product', 'p');
        $query->join(\Shop::addSqlAssociation('product', 'p'));
        $query->where("p.reference = '" . pSQL($reference) . "'");

        return Rows::all($query);
    }

    /**
     * @param array<mixed> $item
     *
     * @return array{0: \Product, 1: bool, 2: list<string>}
     */
    private function write(string $reference, array $item): array
    {
        $warnings = [];
        $ids = $this->productsWithReference($reference);
        if (count($ids) > 1) {
            throw new ItemRejected([sprintf('%d products in the shop use the reference "%s"; give each its own before Dyver can update it.', count($ids), $reference)]);
        }
        $created = 0 === count($ids);
        $product = $created ? new \Product() : new \Product(Rows::int($ids[0]['id_product']));
        $categoryId = $this->category(Rows::string($item['category'] ?? null));
        $combinations = is_array($item['variants'] ?? null) ? $item['variants'] : [];

        if ($created) {
            $product->reference = $reference;
            $product->active = false;
            $product->price = 0;
            $product->visibility = 'both';
            $product->state = 1;
        }
        $product->product_type = self::productType($created, [] !== $combinations, (string) $product->product_type);
        $product->id_category_default = $categoryId;

        $warnings = array_merge($warnings, $this->applyTexts($product, $item, $created));
        $values = is_array($item['values'] ?? null) ? $item['values'] : [];
        foreach (['ean13', 'mpn'] as $field) {
            $value = Rows::string($values[$field] ?? null);
            if ('' !== $value) {
                $product->{$field} = $value;
            }
        }
        $brand = trim(Rows::string($values['brand'] ?? null));
        if ('' !== $brand) {
            $product->id_manufacturer = $this->manufacturer($brand);
        }

        $problems = $this->validate($product);
        if ([] !== $problems) {
            throw new ItemRejected($problems);
        }
        if (!$product->save()) {
            throw new ItemRejected(['The shop refused to save the product.']);
        }

        $links = array_values(array_unique(array_merge(
            array_map('intval', $this->strings($item['categories'] ?? [])),
            [$categoryId]
        )));
        $product->addToCategories($links);
        $this->applyFeatures((int) $product->id, $this->features(is_array($item['attributes'] ?? null) ? $item['attributes'] : []));
        $this->applyCombinations($product, $combinations);

        return [$product, $created, $warnings];
    }

    /**
     * Only the languages sent are written; a new product gets the main language's name in the others.
     *
     * @param array<mixed> $item
     *
     * @return list<string>
     */
    private function applyTexts(\Product $product, array $item, bool $created): array
    {
        $warnings = [];
        $translations = is_array($item['texts'] ?? null) ? $item['texts'] : [];
        $defaultId = $this->languages->defaultId();
        foreach ($translations as $iso => $fields) {
            $languageId = $this->languages->idOf((string) $iso);
            if (null === $languageId) {
                $warnings[] = sprintf('The shop no longer sells in "%s"; those texts were skipped.', $iso);
                continue;
            }
            foreach (self::TEXT_FIELDS as $field) {
                $value = is_array($fields) ? ($fields[$field] ?? null) : null;
                if (is_string($value) && '' !== $value) {
                    $this->setLocalized($product, $field, $languageId, $value);
                }
            }
        }

        $defaultName = $this->localized($product->name, $defaultId);
        foreach ($this->languages->all() as $language) {
            $id = $language['id'];
            if ($created && '' === $this->localized($product->name, $id)) {
                $this->setLocalized($product, 'name', $id, $defaultName);
            }
            if ('' === $this->localized($product->link_rewrite, $id)) {
                $name = $this->localized($product->name, $id);
                $this->setLocalized($product, 'link_rewrite', $id, Rows::string(\Tools::str2url('' !== $name ? $name : $defaultName)));
            }
        }

        return $warnings;
    }

    /** @return list<string> */
    private function validate(\Product $product): array
    {
        $problems = [];
        foreach (array_merge(['reference', 'ean13', 'mpn'], self::TEXT_FIELDS) as $field) {
            $label = self::FIELD_LABELS[$field];
            $definition = Rows::field(\Product::$definition, $field);
            $values = is_array($product->{$field}) ? $product->{$field} : [0 => $product->{$field}];
            foreach ($values as $languageId => $value) {
                $where = is_array($product->{$field}) ? $this->languageName((int) $languageId) : '';
                $text = Rows::string($value);
                $size = Rows::int($definition['size'] ?? 0);
                if ('description_short' === $field) {
                    $size = Rows::int(\Configuration::get('PS_PRODUCT_SHORT_DESC_LIMIT')) ?: 800;
                    $text = strip_tags($text);
                }
                if ($size > 0 && mb_strlen($text) > $size) {
                    $problems[] = ucfirst(sprintf('%s%s is longer than the shop allows (%d characters).', $label, $where, $size));
                    continue;
                }
                $validator = [\Validate::class, Rows::string($definition['validate'] ?? '')];
                if ('' !== $text && is_callable($validator) && !call_user_func($validator, $text)) {
                    $problems[] = ucfirst(sprintf('%s%s contains characters the shop does not accept.', $label, $where));
                }
            }
        }
        if ('' === $this->localized($product->name, $this->languages->defaultId())) {
            $problems[] = sprintf('Name%s is required.', $this->languageName($this->languages->defaultId()));
        }
        if ([] === $problems) {
            $fields = $product->validateFields(false, true);
            if (true !== $fields) {
                $problems[] = Rows::string($fields);
            }
            $lang = $product->validateFieldsLang(false, true);
            if (true !== $lang) {
                $problems[] = Rows::string($lang);
            }
        }

        return $problems;
    }

    private function category(string $id): int
    {
        $home = $this->categories->home();
        $row = Rows::one((new \DbQuery())
            ->select('c.id_category, c.nleft, c.nright')
            ->from('category', 'c')
            ->join(\Shop::addSqlAssociation('category', 'c'))
            ->where('c.id_category = ' . (int) $id));
        if (null === $home || null === $row
            || Rows::int($row['nleft']) < $home['nleft'] || Rows::int($row['nright']) > $home['nright']) {
            throw new ItemRejected([sprintf('Category %s is not in this shop any more; sync the store in Dyver and run the project again.', $id)]);
        }

        return Rows::int($row['id_category']);
    }

    private function manufacturer(string $name): int
    {
        $id = (int) \Manufacturer::getIdByName($name);
        if ($id > 0) {
            return $id;
        }
        if (!\Validate::isCatalogName($name)) {
            throw new ItemRejected([sprintf('Brand "%s" contains characters the shop does not accept.', $name)]);
        }
        $manufacturer = new \Manufacturer();
        $manufacturer->name = $name;
        $manufacturer->active = true;
        if (!$manufacturer->add()) {
            throw new ItemRejected([sprintf('The shop refused to create the brand "%s".', $name)]);
        }

        return (int) $manufacturer->id;
    }

    /**
     * One feature per id: a list is one of the shop's own values, and text is a custom value with its translations.
     *
     * @param array<mixed> $attributes
     *
     * @return list<array<string, mixed>>
     */
    private function features(array $attributes): array
    {
        $defaultIso = $this->languages->defaultIso();
        $valueIds = [];
        $texts = [];
        foreach ($attributes as $attribute) {
            if (!is_array($attribute)) {
                continue;
            }
            $id = Rows::string($attribute['id'] ?? null);
            $value = $attribute['value'] ?? null;
            if (is_array($value)) {
                $valueIds[$id] = Rows::string(reset($value));
            } else {
                $iso = Rows::string($attribute['language'] ?? null);
                $texts[$id]['' !== $iso ? $iso : $defaultIso] = Rows::string($value);
            }
        }
        $features = [];
        foreach ($valueIds as $id => $valueId) {
            $features[] = ['id' => (string) $id, 'valueId' => $valueId];
        }
        foreach (array_diff_key($texts, $valueIds) as $id => $text) {
            $features[] = ['id' => (string) $id, 'value' => $text];
        }

        return $features;
    }

    /**
     * Each feature Dyver sends replaces that feature's value on the product; features it does not send are kept.
     *
     * @param array<mixed> $features
     */
    private function applyFeatures(int $productId, array $features): void
    {
        $db = \Db::getInstance();
        $defaultId = $this->languages->defaultId();
        foreach ($features as $feature) {
            if (!is_array($feature)) {
                continue;
            }
            $featureId = Rows::int($feature['id'] ?? null);
            $inShop = (new \DbQuery())
                ->select('f.id_feature')
                ->from('feature', 'f')
                ->join(\Shop::addSqlAssociation('feature', 'f'))
                ->where('f.id_feature = ' . $featureId);
            if (null === Rows::one($inShop)) {
                throw new ItemRejected([sprintf('Feature %d is not in this shop any more; sync the store in Dyver.', $featureId)]);
            }
            foreach (Rows::all((new \DbQuery())
                ->select('fp.id_feature_value')
                ->from('feature_product', 'fp')
                ->innerJoin('feature_value', 'fv', 'fv.id_feature_value = fp.id_feature_value AND fv.custom = 1')
                ->where('fp.id_product = ' . $productId . ' AND fp.id_feature = ' . $featureId)) as $custom) {
                (new \FeatureValue(Rows::int($custom['id_feature_value'])))->delete();
            }
            $db->delete('feature_product', sprintf('id_product = %d AND id_feature = %d', $productId, $featureId));

            if (isset($feature['valueId'])) {
                $valueId = Rows::int($feature['valueId']);
                $known = Rows::one((new \DbQuery())
                    ->select('id_feature_value')
                    ->from('feature_value')
                    ->where('id_feature_value = ' . $valueId . ' AND id_feature = ' . $featureId . ' AND custom = 0'));
                if (null === $known) {
                    throw new ItemRejected([sprintf('Value %d is not one of feature %d\'s values in this shop.', $valueId, $featureId)]);
                }
                \Product::addFeatureProductImport($productId, $featureId, $valueId);
                continue;
            }

            $texts = is_array($feature['value'] ?? null) ? $feature['value'] : [];
            $byLanguage = [];
            foreach ($texts as $iso => $text) {
                $languageId = $this->languages->idOf((string) $iso);
                if (null !== $languageId && is_string($text) && '' !== trim($text)) {
                    $byLanguage[$languageId] = trim($text);
                }
            }
            if ([] === $byLanguage) {
                continue;
            }
            $fallback = $byLanguage[$defaultId] ?? reset($byLanguage);
            $value = new \FeatureValue();
            $value->id_feature = $featureId;
            $value->custom = true;
            foreach ($this->languages->all() as $language) {
                $value->value[$language['id']] = $byLanguage[$language['id']] ?? $fallback;
            }
            if (true !== $value->validateFieldsLang(false, true) || !$value->add()) {
                throw new ItemRejected([sprintf('The shop refused the value "%s" for feature %d.', $fallback, $featureId)]);
            }
            \Product::addFeatureProductImport($productId, $featureId, (int) $value->id);
        }
    }

    /**
     * Matched by attribute values: shops often reuse the product's reference on every combination.
     *
     * @param array<mixed> $combinations
     */
    private function applyCombinations(\Product $product, array $combinations): void
    {
        $productId = (int) $product->id;
        foreach ($combinations as $sent) {
            if (!is_array($sent)) {
                continue;
            }
            $reference = Rows::string($sent['key'] ?? null);
            $attributes = array_values(array_unique(array_map('intval', $this->strings($sent['options'] ?? []))));
            if ('' === $reference || !\Validate::isReference($reference)) {
                throw new ItemRejected([sprintf('Combination reference "%s" is not one the shop accepts.', $reference)]);
            }
            if ([] === $attributes) {
                throw new ItemRejected([sprintf('Combination %s has no attribute values.', $reference)]);
            }
            $found = Rows::all((new \DbQuery())
                ->select('a.id_attribute, a.id_attribute_group')
                ->from('attribute', 'a')
                ->join(\Shop::addSqlAssociation('attribute', 'a'))
                ->where('a.id_attribute IN (' . implode(',', $attributes) . ')'));
            if (count($found) !== count($attributes)) {
                throw new ItemRejected([sprintf('Combination %s uses attribute values that are not in this shop any more.', $reference)]);
            }
            $groups = array_map(static function (array $row): int {
                return Rows::int($row['id_attribute_group']);
            }, $found);
            if (count(array_unique($groups)) !== count($groups)) {
                throw new ItemRejected([sprintf('Combination %s has two values of the same attribute.', $reference)]);
            }

            $match = $product->productAttributeExists($attributes, false, null, true, true);
            $combinationId = is_numeric($match) ? (int) $match : 0;

            $combination = new \Combination($combinationId ?: null);
            $combination->id_product = $productId;
            $combination->reference = $reference;
            if (0 === $combinationId) {
                $combination->minimal_quantity = 1;
                $combination->default_on = $product->hasAttributes() ? null : true;
            }
            if (!$combination->save()) {
                throw new ItemRejected([sprintf('The shop refused to save combination %s.', $reference)]);
            }
            if (0 === $combinationId) {
                $combination->setAttributes($attributes);
            }
        }
        if ([] !== $combinations) {
            \Product::updateDefaultAttribute($productId);
        }
    }

    /**
     * @param mixed $values
     *
     * @return list<string>
     */
    private function strings($values): array
    {
        if (!is_array($values)) {
            return [];
        }
        $strings = [];
        foreach ($values as $value) {
            if (is_scalar($value) && '' !== (string) $value) {
                $strings[] = (string) $value;
            }
        }

        return $strings;
    }

    /** Sets one language of a translated field; untyped dynamic writes would bypass the model's types. */
    private function setLocalized(\Product $product, string $field, int $languageId, string $value): void
    {
        $values = is_array($product->{$field}) ? $product->{$field} : [];
        $values[$languageId] = $value;
        $product->{$field} = $values;
    }

    /** @param mixed $values */
    private function localized($values, int $languageId): string
    {
        return is_array($values) ? Rows::string($values[$languageId] ?? null) : '';
    }

    private function languageName(int $languageId): string
    {
        foreach ($this->languages->all() as $language) {
            if ($language['id'] === $languageId) {
                return ' in ' . $language['name'];
            }
        }

        return '';
    }
}

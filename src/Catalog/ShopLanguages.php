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
use Language;

/** The shop's active languages by ISO code, which is how Dyver names them. */
final class ShopLanguages
{
    /** @var ShopContext */
    private $shop;

    public function __construct(ShopContext $shop)
    {
        $this->shop = $shop;
    }

    /** @return list<array{id: int, iso: string, locale: string, name: string}> */
    public function all(): array
    {
        $languages = [];
        foreach (\Language::getLanguages(true, $this->shop->shopId()) as $language) {
            if (!is_array($language)) {
                continue;
            }
            $languages[] = [
                'id' => Rows::int($language['id_lang'] ?? null),
                'iso' => Rows::string($language['iso_code'] ?? null),
                'locale' => Rows::string($language['locale'] ?? $language['language_code'] ?? null),
                'name' => Rows::string($language['name'] ?? null),
            ];
        }

        return $languages;
    }

    public function defaultIso(): string
    {
        $default = $this->defaultId();
        foreach ($this->all() as $language) {
            if ($language['id'] === $default) {
                return $language['iso'];
            }
        }

        return $this->all()[0]['iso'] ?? 'en';
    }

    public function defaultId(): int
    {
        return Rows::int(\Configuration::get('PS_LANG_DEFAULT'));
    }

    /** The id of an active language, or null when the shop does not sell in it. */
    public function idOf(string $iso): ?int
    {
        foreach ($this->all() as $language) {
            if ($language['iso'] === $iso) {
                return $language['id'];
            }
        }

        return null;
    }

    /** @return array<int, string> iso code per language id */
    public function isoById(): array
    {
        $map = [];
        foreach ($this->all() as $language) {
            $map[$language['id']] = $language['iso'];
        }

        return $map;
    }
}

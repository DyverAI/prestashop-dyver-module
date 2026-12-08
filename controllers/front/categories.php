<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

use Dyver\Module\Dyver\Catalog\CategoryReader;
use Dyver\Module\Dyver\Catalog\ShopLanguages;
use Dyver\Module\Dyver\Controller\Front\SignedApiController;

if (!defined('_PS_VERSION_')) {
    exit;
}

class DyverCategoriesModuleFrontController extends SignedApiController
{
    protected function methods(): array
    {
        return ['GET'];
    }

    protected function handle(string $method, string $body): array
    {
        $languages = $this->service(ShopLanguages::class);
        $iso = $this->query('language');
        $languageId = $languages->idOf($iso);
        if (null === $languageId) {
            return [404, ['error' => 'language_not_found', 'language' => $iso]];
        }

        return [200, ['language' => $iso, 'categories' => $this->service(CategoryReader::class)->read($languageId)]];
    }
}

<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

use Dyver\Module\Dyver\Catalog\SchemaReader;
use Dyver\Module\Dyver\Controller\Front\SignedApiController;

if (!defined('_PS_VERSION_')) {
    exit;
}

class DyverSchemaModuleFrontController extends SignedApiController
{
    protected function methods(): array
    {
        return ['GET'];
    }

    protected function handle(string $method, string $body): array
    {
        $category = $this->query('category');
        $schema = ctype_digit($category)
            ? $this->service(SchemaReader::class)->read($this->query('language'), (int) $category)
            : null;
        if (null === $schema) {
            return [404, ['error' => 'category_not_found', 'category' => $category]];
        }

        return [200, $schema];
    }
}

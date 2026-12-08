<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

use Dyver\Module\Dyver\Catalog\StoreReader;
use Dyver\Module\Dyver\Controller\Front\SignedApiController;

if (!defined('_PS_VERSION_')) {
    exit;
}

class DyverStoreModuleFrontController extends SignedApiController
{
    protected function methods(): array
    {
        return ['GET'];
    }

    protected function handle(string $method, string $body): array
    {
        return [200, $this->service(StoreReader::class)->read()];
    }
}

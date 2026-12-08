<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

use Dyver\Module\Dyver\Catalog\Upsert\Deadline;
use Dyver\Module\Dyver\Catalog\Upsert\ProductUpserter;
use Dyver\Module\Dyver\Controller\Front\SignedApiController;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** One result per item, in the order sent; a refused item never stops the others. */
class DyverUpsertModuleFrontController extends SignedApiController
{
    private const MAX_ITEMS = 100;
    /** Well inside the five minutes Dyver waits for a write, which it never retries. */
    private const IMAGE_SECONDS = 120;

    protected function methods(): array
    {
        return ['POST'];
    }

    protected function handle(string $method, string $body): array
    {
        $payload = json_decode($body, true);
        $items = is_array($payload) ? ($payload['items'] ?? null) : null;
        if (!is_array($items) || count($items) > self::MAX_ITEMS) {
            return [400, ['error' => 'invalid_request']];
        }
        $upserter = $this->service(ProductUpserter::class);
        $deadline = Deadline::in(self::IMAGE_SECONDS);
        $results = [];
        foreach ($items as $item) {
            $results[] = $upserter->upsert(is_array($item) ? $item : [], $deadline)->toArray();
        }

        return [200, ['results' => $results]];
    }
}

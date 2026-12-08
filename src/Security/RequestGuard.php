<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Security;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Dyver\Module\Dyver\Connection\ConnectionStore;

/** Lets a request through only when it is signed with this shop's secret and its request id is new. */
final class RequestGuard
{
    /** Ids older than the signature tolerance can never be replayed, so clearing them now and then is enough. */
    private const PURGE_ONE_IN = 50;

    /** @var ConnectionStore */
    private $connections;

    public function __construct(ConnectionStore $connections)
    {
        $this->connections = $connections;
    }

    /**
     * @param array<string, mixed> $server the request's `$_SERVER`
     *
     * @return array{status: int, error: string}|null null when the request may proceed
     */
    public function refusal(array $server, string $body): ?array
    {
        $secret = $this->connections->secret();
        if (null === $secret) {
            return ['status' => 409, 'error' => 'not_connected'];
        }
        $requestId = $this->header($server, RequestSignature::REQUEST_ID_HEADER);
        $valid = RequestSignature::verify(
            $secret,
            $this->header($server, RequestSignature::TIMESTAMP_HEADER),
            $requestId,
            $this->header($server, RequestSignature::SIGNATURE_HEADER),
            is_string($server['REQUEST_METHOD'] ?? null) ? $server['REQUEST_METHOD'] : 'GET',
            is_string($server['REQUEST_URI'] ?? null) ? $server['REQUEST_URI'] : '',
            $body
        );
        if (!$valid) {
            return ['status' => 401, 'error' => 'invalid_signature'];
        }
        if (!$this->firstSighting($requestId)) {
            return ['status' => 401, 'error' => 'replayed_request'];
        }
        $this->connections->touch();

        return null;
    }

    private function firstSighting(string $requestId): bool
    {
        $db = \Db::getInstance();
        if (1 === random_int(1, self::PURGE_ONE_IN)) {
            $db->delete('dyver_request', "seen_at < '" . date('Y-m-d H:i:s', time() - 2 * RequestSignature::TOLERANCE_SECONDS) . "'");
        }
        $db->insert('dyver_request', ['request_hash' => hash('sha256', $requestId), 'seen_at' => date('Y-m-d H:i:s')], false, false, \Db::INSERT_IGNORE);

        return 1 === $db->Affected_Rows();
    }

    /** @param array<string, mixed> $server */
    private function header(array $server, string $name): string
    {
        $value = $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] ?? '';

        return is_string($value) ? $value : '';
    }
}

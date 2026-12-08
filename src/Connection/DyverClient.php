<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Dyver\Module\Dyver\ModuleVersion;
use Dyver\Module\Dyver\Security\RequestSignature;

final class DyverClient
{
    private const DEFAULT_API_URL = 'https://api.dyver.ai';
    private const CHANNEL = 'prestashop';
    private const TIMEOUT = 60;
    /** The admin page waits on it. */
    private const SUMMARY_TIMEOUT = 5;

    /** @var string */
    private $apiUrl;

    public function __construct(string $apiUrl)
    {
        $this->apiUrl = rtrim($apiUrl, '/');
    }

    /** A test environment points the module elsewhere with the DYVER_API_URL environment variable. */
    public static function fromEnvironment(): self
    {
        $url = getenv('DYVER_API_URL');

        return new self(is_string($url) && '' !== $url ? $url : self::DEFAULT_API_URL);
    }

    public function apiUrl(): string
    {
        return $this->apiUrl;
    }

    /** @return array{connectionId: string, secret: string, customerName: string} */
    public function register(string $key, string $storeUrl, string $instanceId): array
    {
        $body = (string) json_encode(['key' => $key, 'storeUrl' => $storeUrl, 'instanceId' => $instanceId]);
        $answer = $this->call('POST', '/v1/channels/' . self::CHANNEL . '/connect', $body, []);
        $customer = is_array($answer['customer'] ?? null) ? $answer['customer'] : [];

        return [
            'connectionId' => self::string($answer['connectionId'] ?? null),
            'secret' => self::string($answer['secret'] ?? null),
            'customerName' => self::string($customer['name'] ?? null),
        ];
    }

    /**
     * Dyver calls the shop back before it answers.
     *
     * @return list<string> the markets Dyver found in the shop
     */
    public function confirm(string $connectionId, string $secret): array
    {
        $answer = $this->signed('POST', 'confirm', $connectionId, $secret);
        $markets = [];
        foreach (is_array($answer['markets'] ?? null) ? $answer['markets'] : [] as $market) {
            if (is_string($market)) {
                $markets[] = $market;
            }
        }

        return $markets;
    }

    public function disconnect(string $connectionId, string $secret): void
    {
        $this->signed('POST', 'disconnect', $connectionId, $secret);
    }

    /**
     * @return array{
     *     products: array{accepted: int, refused: int, pending: int},
     *     lastPushedAt: string|null,
     *     recent: list<array{key: string, state: string, reasons: list<string>, pushedAt: string}>
     * }
     */
    public function summary(string $connectionId, string $secret): array
    {
        $answer = $this->signed('GET', 'summary', $connectionId, $secret, self::SUMMARY_TIMEOUT);
        $products = is_array($answer['products'] ?? null) ? $answer['products'] : [];
        $recent = [];
        foreach (is_array($answer['recent'] ?? null) ? $answer['recent'] : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $reasons = [];
            foreach (is_array($item['reasons'] ?? null) ? $item['reasons'] : [] as $reason) {
                if (is_string($reason)) {
                    $reasons[] = $reason;
                }
            }
            $recent[] = [
                'key' => self::string($item['key'] ?? null),
                'state' => self::string($item['state'] ?? null),
                'reasons' => $reasons,
                'pushedAt' => self::string($item['pushedAt'] ?? null),
            ];
        }
        $lastPushedAt = $answer['lastPushedAt'] ?? null;

        return [
            'products' => [
                'accepted' => self::int($products['accepted'] ?? null),
                'refused' => self::int($products['refused'] ?? null),
                'pending' => self::int($products['pending'] ?? null),
            ],
            'lastPushedAt' => is_string($lastPushedAt) ? $lastPushedAt : null,
            'recent' => $recent,
        ];
    }

    /**
     * Signed over an empty body.
     *
     * @param non-empty-string $method
     *
     * @return array<mixed>
     */
    private function signed(string $method, string $action, string $connectionId, string $secret, int $timeout = self::TIMEOUT): array
    {
        $path = sprintf('/v1/channels/%s/connections/%s/%s', self::CHANNEL, rawurlencode($connectionId), $action);
        $basePath = parse_url($this->apiUrl, PHP_URL_PATH);
        $requestUri = (is_string($basePath) ? $basePath : '') . $path;

        return $this->call(
            $method,
            $path,
            '',
            RequestSignature::headers($secret, RequestSignature::STORE_TO_DYVER, $method, $requestUri, ''),
            $timeout
        );
    }

    /**
     * @param non-empty-string $method
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     */
    private function call(string $method, string $path, string $body, array $headers, int $timeout = self::TIMEOUT): array
    {
        $lines = ['Accept: application/json', 'User-Agent: dyver-prestashop-dyver-module/' . ModuleVersion::VERSION];
        if ('' !== $body) {
            $lines[] = 'Content-Type: application/json';
        }
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $handle = curl_init($this->apiUrl . $path);
        if (false === $handle) {
            throw new DyverRequestException('The shop could not open a connection to Dyver.');
        }
        curl_setopt($handle, CURLOPT_CUSTOMREQUEST, $method);
        if ('GET' !== $method) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt($handle, CURLOPT_HTTPHEADER, $lines);
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, min(10, $timeout));
        curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if (!is_string($response)) {
            throw new DyverRequestException(sprintf('Dyver could not be reached at %s: %s', $this->apiUrl, $error));
        }
        $decoded = json_decode($response, true);
        $answer = is_array($decoded) ? $decoded : [];
        if ($status >= 400) {
            $detail = $answer['detail'] ?? $answer['title'] ?? null;
            throw new DyverRequestException(is_string($detail) ? $detail : sprintf('Dyver answered %d', $status));
        }

        return $answer;
    }

    /** @param mixed $value */
    private static function int($value): int
    {
        return is_int($value) ? $value : 0;
    }

    /** @param mixed $value */
    private static function string($value): string
    {
        return is_string($value) ? $value : '';
    }
}

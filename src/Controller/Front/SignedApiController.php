<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Controller\Front;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Dyver\Module\Dyver\Security\RequestGuard;

/** Skips the visitor setup in `FrontController::init` (cookie, cart, redirects, maintenance): the caller is Dyver. */
abstract class SignedApiController extends \ModuleFrontController
{
    /** @var bool */
    public $auth = false;
    /** @var bool */
    public $guestAllowed = true;

    /**
     * @return array{0: int, 1: array<mixed>} status and JSON body
     */
    abstract protected function handle(string $method, string $body): array;

    /** @return string[] */
    abstract protected function methods(): array;

    /** @return void */
    public function init()
    {
        if (null === $this->getContainer()) {
            $this->container = $this->buildContainer();
        }
        $cookie = $this->context->cookie;
        if ($cookie instanceof \Cookie) {
            $cookie->disallowWriting();
        }
        $this->context->language = new \Language((int) \Configuration::get('PS_LANG_DEFAULT'));
        $this->context->currency = new \Currency((int) \Configuration::get('PS_CURRENCY_DEFAULT'));

        $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
        if (!in_array($method, $this->methods(), true)) {
            $this->respond(405, ['error' => 'method_not_allowed']);
        }
        $body = (string) file_get_contents('php://input');
        $refusal = $this->service(RequestGuard::class)->refusal($this->server(), $body);
        if (null !== $refusal) {
            $this->respond($refusal['status'], ['error' => $refusal['error']]);
        }
        try {
            [$status, $payload] = $this->handle($method, $body);
        } catch (\Throwable $error) {
            $this->respond(500, ['error' => 'internal_error', 'detail' => $error->getMessage()]);
        }
        $this->respond($status, $payload);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    protected function service(string $id)
    {
        $service = $this->get($id);
        if (!$service instanceof $id) {
            throw new \LogicException(sprintf('Service %s is not registered for the front office', $id));
        }

        return $service;
    }

    /** @return array<string, mixed> */
    private function server(): array
    {
        $server = [];
        foreach ($_SERVER as $name => $value) {
            $server[(string) $name] = $value;
        }

        return $server;
    }

    protected function query(string $name): string
    {
        $value = $_GET[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * @param array<mixed> $payload
     *
     * @return never
     */
    private function respond(int $status, array $payload)
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }
}

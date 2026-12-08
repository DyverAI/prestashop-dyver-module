<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Controller\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Dyver\Module\Dyver\Catalog\DyverProducts;
use Dyver\Module\Dyver\Catalog\ShopLanguages;
use Dyver\Module\Dyver\Connection\ConnectionStore;
use Dyver\Module\Dyver\Connection\DyverClient;
use Dyver\Module\Dyver\Connection\StoreIdentity;
use Dyver\Module\Dyver\Install\Dependencies;
use Dyver\Module\Dyver\ShopContext;
use Dyver\Module\Dyver\Tracking\ModuleTracking;
use Shop;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The module's page under Catalog: pair this shop with Dyver, and see what Dyver sent. */
class ConnectionController extends AbstractController
{
    private const DOMAIN = 'Modules.Dyver.Admin';
    private const TAB = 'AdminDyverConnection';

    /** @var ConnectionStore */
    private $connections;
    /** @var DyverClient */
    private $dyver;
    /** @var DyverProducts */
    private $products;
    /** @var ShopLanguages */
    private $languages;
    /** @var StoreIdentity */
    private $identity;
    /** @var Dependencies */
    private $dependencies;
    /** @var ShopContext */
    private $shop;
    /** @var TranslatorInterface */
    private $translator;

    public function __construct(ConnectionStore $connections, DyverClient $dyver, DyverProducts $products, ShopLanguages $languages, StoreIdentity $identity, Dependencies $dependencies, ShopContext $shop, TranslatorInterface $translator)
    {
        $this->connections = $connections;
        $this->dyver = $dyver;
        $this->products = $products;
        $this->languages = $languages;
        $this->identity = $identity;
        $this->dependencies = $dependencies;
        $this->shop = $shop;
        $this->translator = $translator;
    }

    public function indexAction(Request $request): Response
    {
        $this->denyUnless('read');
        $missing = $this->dependencies->missing();
        if (null !== $missing) {
            return $this->render('@Modules/dyver/views/templates/admin/dependencies.html.twig', [
                'layoutTitle' => 'Dyver',
                'dependencies' => $missing,
            ]);
        }
        $singleShop = !\Shop::isFeatureActive() || \Shop::CONTEXT_SHOP === \Shop::getContext();
        $connection = $singleShop ? $this->connections->current() : null;
        [$stats, $statsError] = null === $connection ? [null, null] : $this->stats($connection->connectionId);
        $defaultIso = $this->languages->defaultIso();
        $languages = array_map(static function (array $language) use ($defaultIso): array {
            return ['name' => $language['name'], 'main' => $language['iso'] === $defaultIso];
        }, $this->languages->all());
        usort($languages, static function (array $a, array $b): int {
            return [!$a['main'], $a['name']] <=> [!$b['main'], $b['name']];
        });

        return $this->render('@Modules/dyver/views/templates/admin/connection.html.twig', [
            'layoutTitle' => 'Dyver',
            'singleShop' => $singleShop,
            'connection' => $connection,
            'languages' => $languages,
            'stats' => $stats,
            'statsError' => $statsError,
            'suggestedStoreUrl' => rtrim((string) $this->shop->shop()->getBaseURL(true), '/'),
            'dyverUrl' => $this->dyver->apiUrl(),
        ]);
    }

    /** Register with the key, keep the secret, then confirm: Dyver calls the shop back before trusting it. */
    public function connectAction(Request $request): RedirectResponse
    {
        $this->denyUnless('update');
        if (!$this->isCsrfTokenValid('dyver_connect', $this->field($request, '_csrf'))) {
            return $this->failed($this->trans('The form expired; open the page again and retry.', self::DOMAIN));
        }
        $key = trim($this->field($request, 'key'));
        $storeUrl = rtrim(trim($this->field($request, 'store_url')), '/');

        try {
            $registration = $this->dyver->register($key, $storeUrl, $this->identity->instanceId());
        } catch (\RuntimeException $exception) {
            return $this->failed($exception->getMessage());
        }

        $previous = $this->connections->current();
        try {
            $connection = $this->connections->replace(
                $registration['connectionId'],
                $storeUrl,
                $registration['secret'],
                $registration['customerName']
            );
            $markets = $this->dyver->confirm($registration['connectionId'], $registration['secret']);
            $this->connections->setMarkets($connection, $markets);
        } catch (\RuntimeException $exception) {
            // Dyver keeps the old secret until a confirm succeeds, so the old connection still works.
            $this->connections->restore($previous);

            return $this->failed($exception->getMessage());
        }

        ModuleTracking::track(ModuleTracking::CONFIGURED);
        $this->addFlash('success', $this->trans('Connected to Dyver for %customer%.', self::DOMAIN, ['%customer%' => $registration['customerName']]));

        return $this->redirectToRoute('dyver_connection');
    }

    public function disconnectAction(Request $request): RedirectResponse
    {
        $this->denyUnless('delete');
        if (!$this->isCsrfTokenValid('dyver_disconnect', $this->field($request, '_csrf'))) {
            return $this->redirectToRoute('dyver_connection');
        }
        $connection = $this->connections->current();
        $secret = $this->connections->secret();
        $this->connections->clear();
        $this->addFlash('success', $this->trans('This shop is no longer connected to Dyver.', self::DOMAIN));
        if (null !== $connection && null !== $secret) {
            try {
                $this->dyver->disconnect($connection->connectionId, $secret);
            } catch (\RuntimeException $exception) {
                $this->addFlash('warning', $this->trans('Dyver could not be told: %error% Disconnect the shop in Dyver as well.', self::DOMAIN, ['%error%' => $exception->getMessage()]));
            }
        }

        return $this->redirectToRoute('dyver_connection');
    }

    /**
     * Dyver keeps the push history; the shop adds whether each product exists here and is enabled.
     *
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function stats(string $connectionId): array
    {
        $secret = $this->connections->secret();
        if (null === $secret) {
            return [null, null];
        }
        try {
            $summary = $this->dyver->summary($connectionId, $secret);
        } catch (\RuntimeException $exception) {
            return [null, $exception->getMessage()];
        }
        $local = $this->products->byReference(array_column($summary['recent'], 'key'), $this->languages->defaultId());
        $link = $this->shop->link();
        $recent = [];
        foreach ($summary['recent'] as $item) {
            $product = $local[$item['key']] ?? null;
            $item['name'] = null === $product ? null : $product['name'];
            $item['active'] = null === $product ? null : $product['active'];
            $item['editLink'] = null === $product
                ? null
                : $link->getAdminLink('AdminProducts', true, ['id_product' => $product['productId']], ['id_product' => $product['productId'], 'updateproduct' => 1]);
            $recent[] = $item;
        }

        return [['products' => $summary['products'], 'lastPushedAt' => $summary['lastPushedAt'], 'recent' => $recent], null];
    }

    private function failed(string $reason): RedirectResponse
    {
        $this->addFlash('error', $this->trans('The shop could not connect to Dyver: %reason%', self::DOMAIN, ['%reason%' => $reason]));

        return $this->redirectToRoute('dyver_connection');
    }

    private function field(Request $request, string $name): string
    {
        $value = $request->request->get($name);

        return is_scalar($value) ? (string) $value : '';
    }

    /** @param array<string, string> $parameters */
    private function trans(string $id, string $domain, array $parameters = []): string
    {
        return $this->translator->trans($id, $parameters, $domain);
    }

    private function denyUnless(string $permission): void
    {
        if (!$this->isGranted($permission, self::TAB)) {
            throw $this->createAccessDeniedException();
        }
    }
}

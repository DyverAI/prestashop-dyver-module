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

use Dyver\Module\Dyver\Catalog\Rows;
use Dyver\Module\Dyver\ModuleVersion;
use Dyver\Module\Dyver\Security\BlockedAddress;
use Dyver\Module\Dyver\Security\PublicAddress;
use Product;

/** The images Dyver lists become the product's images; an empty list, or one that did not download whole, leaves them as they are. */
final class ImageImporter
{
    private const MAX_BYTES = 15 * 1024 * 1024;
    private const MAX_REDIRECTS = 3;
    private const CONNECT_MS = 5000;
    private const IMAGE_MS = 20000;

    /**
     * @param list<string> $urls
     * @param array<int, string> $legends the product name per language id
     *
     * @return list<string> what could not be imported; the product is kept either way
     */
    public function replace(int $productId, array $urls, array $legends, Deadline $deadline): array
    {
        $urls = array_values(array_unique($urls));
        $problems = [];
        $files = [];
        foreach ($urls as $url) {
            if ($deadline->remaining() < 1) {
                $problems[] = sprintf('Image %s was skipped: the shop ran out of time for images in this push. Push the product again to import it.', $url);
                continue;
            }
            try {
                $files[] = $this->download($url, $deadline);
            } catch (ImageRefused $refused) {
                $problems[] = sprintf('Image %s could not be imported: %s.', $url, $refused->getMessage());
            }
        }
        if ([] === $files) {
            return $problems;
        }
        if ([] !== $problems) {
            foreach ($files as $file) {
                @unlink($file);
            }
            $problems[] = 'The product kept the images it had, because not every image in the list could be downloaded.';

            return $problems;
        }

        try {
            (new \Product($productId))->deleteImages();
            foreach ($files as $position => $file) {
                try {
                    $this->import($productId, $file, $position + 1, $legends);
                } catch (\Throwable $error) {
                    $problems[] = sprintf('An image could not be stored: %s', $error->getMessage());
                }
            }
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }
        $this->ensureCover($productId);

        return $problems;
    }

    /** @param array<int, string> $legends */
    private function import(int $productId, string $file, int $position, array $legends): void
    {
        $image = new \Image();
        $image->id_product = $productId;
        $image->position = $position;
        $image->cover = 1 === $position ? true : null;
        foreach ($legends as $languageId => $legend) {
            $image->legend[$languageId] = mb_substr($legend, 0, 128);
        }
        if (!$image->add()) {
            throw new \RuntimeException('the shop refused to add the image');
        }
        try {
            $this->writeFiles($image, $file);
        } catch (\Throwable $error) {
            $image->delete();
            throw $error;
        }
    }

    private function writeFiles(\Image $image, string $source): void
    {
        $image->createImgFolder();
        $path = $image->getPathForCreation();
        if (!\ImageManager::resize($source, $path . '.jpg')) {
            throw new \RuntimeException('the shop could not store the image');
        }
        $formats = array_filter(array_map('trim', explode(',', (string) (\Configuration::get('PS_IMAGE_FORMAT') ?: 'jpg'))));
        foreach (\ImageType::getImagesTypes('products') as $type) {
            if (!is_array($type)) {
                continue;
            }
            foreach ($formats as $format) {
                \ImageManager::resize(
                    $source,
                    $path . '-' . stripslashes(Rows::string($type['name'] ?? '')) . '.' . $format,
                    Rows::int($type['width'] ?? 0),
                    Rows::int($type['height'] ?? 0),
                    $format
                );
            }
        }
        \Hook::exec('actionWatermark', ['id_image' => (int) $image->id, 'id_product' => (int) $image->id_product]);
    }

    private function download(string $url, Deadline $deadline): string
    {
        $path = tempnam(_PS_TMP_IMG_DIR_, 'dyver');
        if (false === $path) {
            throw new ImageRefused('the shop has no room for a temporary file');
        }
        try {
            for ($redirects = 0;; ++$redirects) {
                [$status, $location] = $this->get($url, $path, $deadline);
                if ($status < 300 || $status >= 400 || '' === $location) {
                    break;
                }
                if ($redirects >= self::MAX_REDIRECTS) {
                    throw new ImageRefused('the link could not be downloaded');
                }
                $url = $location;
            }
            if ($status < 200 || $status >= 300) {
                throw new ImageRefused('the link could not be downloaded');
            }
            if (false === @getimagesize($path)) {
                throw new ImageRefused('the link is not an image');
            }

            return $path;
        } catch (ImageRefused $refused) {
            @unlink($path);
            throw $refused;
        }
    }

    /**
     * One request, without following redirects: each hop is checked and pinned to the address that was checked.
     *
     * @return array{0: int, 1: string} the status and the redirect target
     */
    private function get(string $url, string $path, Deadline $deadline): array
    {
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';
        if (!in_array($scheme, ['http', 'https'], true) || '' === $host) {
            throw new ImageRefused('only http and https links are imported');
        }
        $port = $parts['port'] ?? ('https' === $scheme ? 443 : 80);
        try {
            $ip = PublicAddress::resolve($host);
        } catch (BlockedAddress $blocked) {
            throw new ImageRefused('the link could not be downloaded');
        }

        $handle = fopen($path, 'wb');
        $curl = curl_init($url);
        if (false === $handle || false === $curl) {
            throw new ImageRefused('the shop could not open a connection');
        }
        $size = 0;
        $remainingMs = (int) ($deadline->remaining() * 1000);
        $options = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => [sprintf('%s:%d:%s', trim($host, '[]'), $port, false !== strpos($ip, ':') ? '[' . $ip . ']' : $ip)],
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT_MS => min(self::CONNECT_MS, $remainingMs),
            CURLOPT_TIMEOUT_MS => min(self::IMAGE_MS, $remainingMs),
            CURLOPT_MAXFILESIZE => self::MAX_BYTES,
            CURLOPT_USERAGENT => 'dyver-prestashop-dyver-module/' . ModuleVersion::VERSION,
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use ($handle, &$size): int {
                $size += strlen($chunk);
                if ($size > self::MAX_BYTES) {
                    return 0;
                }

                return (int) fwrite($handle, $chunk);
            },
        ];
        if (defined('CURLOPT_PREREQFUNCTION')) {
            $options[constant('CURLOPT_PREREQFUNCTION')] = static function ($curl, string $connectedIp): int {
                return PublicAddress::isPublic($connectedIp) ? constant('CURL_PREREQFUNC_OK') : constant('CURL_PREREQFUNC_ABORT');
            };
        }
        curl_setopt_array($curl, $options);
        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $location = curl_getinfo($curl, CURLINFO_REDIRECT_URL);
        curl_close($curl);
        fclose($handle);

        if ($size > self::MAX_BYTES) {
            throw new ImageRefused('the image is larger than 15 MB');
        }
        if (true !== $ok) {
            // One answer for every failure, so the result cannot be used to map the shop's network.
            throw new ImageRefused('the link could not be downloaded');
        }

        return [$status, (string) $location];
    }

    private function ensureCover(int $productId): void
    {
        if (\Image::getCover($productId)) {
            return;
        }
        $first = Rows::one((new \DbQuery())
            ->select('id_image')
            ->from('image')
            ->where('id_product = ' . $productId)
            ->orderBy('position'));
        if (null === $first) {
            return;
        }
        $image = new \Image(Rows::int($first['id_image']));
        $image->cover = true;
        $image->update();
    }
}

<?php
/**
 * This source file is subject to the MIT License that is bundled with this module in the file LICENSE.
 *
 * @author    Dyver Technologies Inc.
 * @copyright Since 2026 Dyver Technologies Inc.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace Dyver\Module\Dyver\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class TranslationsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** @return iterable<string, array{string}> */
    public function locales(): iterable
    {
        foreach (glob(self::ROOT . '/translations/*/ModulesDyverAdmin.*.xlf') ?: [] as $file) {
            yield basename(dirname($file)) => [$file];
        }
    }

    public function testEveryLocaleShipped(): void
    {
        self::assertSame(['de-DE', 'es-ES', 'fr-FR', 'it-IT', 'pl-PL'], array_keys(iterator_to_array($this->locales())));
    }

    /** @dataProvider locales */
    public function testEveryBackOfficeTextIsTranslated(string $file): void
    {
        $targets = [];
        $xml = simplexml_load_file($file);
        self::assertNotFalse($xml);
        $xml->registerXPathNamespace('x', 'urn:oasis:names:tc:xliff:document:1.2');
        foreach ($xml->xpath('//x:trans-unit') ?: [] as $unit) {
            $source = (string) $unit->source;
            self::assertSame(md5($source), (string) $unit['id'], $source);
            $targets[$source] = (string) $unit->target;
        }

        foreach (self::sources() as $source) {
            self::assertArrayHasKey($source, $targets, 'Missing in ' . basename($file));
            self::assertNotSame('', $targets[$source], $source);
            preg_match_all('/%\w+%/', $source, $placeholders);
            foreach ($placeholders[0] as $placeholder) {
                self::assertStringContainsString($placeholder, $targets[$source], $source);
            }
        }
        self::assertCount(count(self::sources()), $targets, 'Stale strings in ' . basename($file));
    }

    /** @return list<string> */
    private static function sources(): array
    {
        $sources = ['Dyver'];
        $php = array_merge([self::ROOT . '/dyver.php'], self::files('src', '/\.php$/'));
        foreach ($php as $file) {
            preg_match_all("/(?:->trans|->text)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file), $matches);
            $sources = array_merge($sources, $matches[1]);
        }
        foreach (self::files('views', '/\.twig$/') as $file) {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'\\|trans/", (string) file_get_contents($file), $matches);
            $sources = array_merge($sources, $matches[1]);
        }

        return array_values(array_unique(array_map('stripslashes', $sources)));
    }

    /** @return list<string> */
    private static function files(string $dir, string $pattern): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && preg_match($pattern, $file->getFilename())) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}

# Dyver for PrestaShop

A PrestaShop module that connects a shop to Dyver. Dyver reads the shop's categories, features and
attribute groups, builds a template per category, and writes enriched products back: texts in every
language, features, brand, identifiers, images and combinations. New products are created disabled, at
price zero and without stock; Dyver never writes prices, stock, carriers or taxes. Images Dyver sends
replace the product's images, including ones the merchant uploaded; a product sent without images
keeps its own. Images are downloaded only from public internet addresses, checked again on every
redirect and pinned to the checked address; 20 seconds and 15 MB each, and 120
seconds of downloading per push. The module's page shows what Dyver sent, read from Dyver when the page
opens.

Supports PrestaShop 8.0 to 9.x on PHP 7.4 and later. Module name `dyver`.

## Install in a shop

1. Build the zip with `bin/zip`. It writes `dist/dyver.zip` with production dependencies only and
   without development files; the folder inside the zip carries the module name.
2. In the back office, **Modules › Module Manager › Upload a module**, and upload the zip.
3. In Dyver, open **My Account › Channels** and create a connection key under PrestaShop.
4. In the back office, open **Catalog › Dyver**, paste the key and click **Connect**. Dyver calls the
   shop back on the URL shown before the connection becomes active, so the shop must be reachable from
   the internet.

In a multistore install each shop connects on its own: pick the shop in the shop selector first.

## What PrestaShop requires alongside it

As a PrestaShop partner module, Dyver needs PrestaShop Account (`ps_accounts`) and PrestaShop EventBus
(`ps_eventbus`), listed in `module_dependencies.json`. While either is missing or disabled, **Catalog › Dyver**
shows PrestaShop's own widget to install or enable them, and the connection page appears once they are.

The module also tells PrestaShop's Segment source when it is installed, uninstalled, enabled, disabled, upgraded
or connected to Dyver. Each event carries the shop's URL and its PrestaShop, PHP and module versions, nothing
about products, customers or orders. A failed send never stops the action it reports.

## How it talks to Dyver

The shop registers with the one-time key at `POST /v1/channels/prestashop/connect` and receives a
secret for this shop, which it stores encrypted with the shop's cookie key. It confirms with a request
signed with that secret; Dyver then calls the shop back before it trusts the URL.

Dyver calls the module's front controllers, each signed with HMAC-SHA256 in the `X-Dyver-Timestamp`,
`X-Dyver-Request-Id` and `X-Dyver-Signature` headers (5-minute window, a request id is accepted once):

| Controller   | Method | What it does                                                                                                     |
| ------------ | ------ | ---------------------------------------------------------------------------------------------------------------- |
| `store`      | GET    | The platform, its versions, the shop's default language and its languages                                        |
| `categories` | GET    | The category tree under the home category, with product counts                                                   |
| `schema`     | GET    | Product fields with their limits, features (attributes) and attribute groups (options), with usage in a category |
| `upsert`     | POST   | Creates or updates up to 100 products by reference (the item's `key`)                                            |

These four calls and their JSON are the Dyver store protocol, the same for every platform Dyver has a
plugin for.

The URLs have the form `/index.php?fc=module&module=dyver&controller=store`, which works with
and without friendly URLs. The signature is in custom headers because some Apache and CGI setups drop
`Authorization`.

## Develop

The module is developed in Dyver's private monorepo and published here on each release, so open
issues here but expect changes to arrive as release commits. Run `composer install` first. Unit tests
and the PHP 7.4 check need only PHP and Docker; `bin/phpstan` runs in the container of a PrestaShop
9 demo shop (`dyver-prestashop-1` in Dyver's local stack) with this folder mounted as `modules/dyver`.

| Check                          | Command                                                |
| ------------------------------ | ------------------------------------------------------ |
| Unit tests                     | `bin/test`                                             |
| PHPStan (max) in the demo shop | `bin/phpstan`                                          |
| PrestaShop coding standard     | `bin/php-cs-fixer` (`bin/php-cs-fixer fix` applies it) |
| Parses on PHP 7.4              | `bin/lint`                                             |
| `index.php` in every folder    | `composer autoindex`                                   |
| License header in every file   | `composer license-header`                              |
| PDF user guide in `docs/`      | `bin/manual` (renders `manual/manual.html` in Chrome)  |
| Release zip                    | `bin/zip`                                              |

Back-office texts are translated in `translations/<locale>/ModulesDyverAdmin.<locale>.xlf`;
`TranslationsTest` fails when a text in the code is missing from a locale or a locale keeps a text the
code no longer has.

Tooling follows `prestashop/php-dev-tools`: PHPStan loads the real PrestaShop classes through
`_PS_ROOT_DIR_`, which is why it runs in the demo shop's container.

## License

MIT. See [LICENSE](LICENSE).

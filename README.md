# KramKit B2B Catalog Permissions

> [Guide](https://kramkit.com/extensions/catalog-permissions/#guide-2.0.3) · [Screenshots](https://kramkit.com/extensions/catalog-permissions/#extension-screenshots-title) · [Installation](https://kramkit.com/extensions/catalog-permissions/#installation) · [Check compatibility](https://kramkit.com/tools/compatibility/) · [Request a free assessment](https://kramkit.com/assessment/?service=install&module=catalog-permissions)

**Version 2.0.3 · Magento Open Source · MIT**

Reserve a catalog branch for wholesale buyers, ask guests to sign in to see prices or temporarily stop purchases without changing stock. Manage rules in **Catalog → Catalog Permissions**. A new installation contains no rules. All features run locally. No external account, tracking code or license key is required.

## What a buyer sees

| First matching action | Storefront | Shopper catalog API | Purchase |
| --- | --- | --- | --- |
| Hide Product | Omitted from listings and search. Direct page returns 404 by default | Product omitted | Blocked |
| Hide Price and Block Purchase | Product and sign-in or account notice, without the price | Product omitted | Blocked |
| Block Purchase | Product and normal price | Product available | Blocked |
| Allow | Native Magento behavior | Native Magento behavior | Native checks still apply |

Rules can cover all products, named SKUs or categories with their descendants. Store views, groups, customers, companies, roles, EAV conditions and UTC date ranges limit the audience. **Allow** makes an exception to later KramKit rules. It cannot make a disabled or unavailable product purchasable. A matching **Hide Product** category rule also hides the branch from navigation. See the [merchant guide](docs/Merchant.md) for precedence and linked products.

## What is new in 2.0

Compare a proposed rule across a website catalog, inspect conflicting outcomes, review public exposure and recover a previous revision. Give two companies in the same customer group different assortments. Integrate product assignments through CSV or the administrative REST API and expose safe product cards to a headless store.

Version 2.0.3 reduces the work required when a buyer reopens a saved cart after losing access to a product. It checks saved child lines even when Magento has already dropped the product from its collection. See [cart behavior](docs/Integration.md) for pricing boundaries and [load tests](docs/LoadTesting.md) for the 32 RPS workload.

Version 2.0.2 speeds up repeated permission checks and fetching GraphQL product cards. On the local 50-SKU sample, full cards used three database statements, down from 51. Selecting just permissions and a description used two. The policy still evaluates each buyer's current roles and scheduled rules. See the [measurements and limits](docs/Benchmark.md).

## Install on staging

1. Check [Composer requirements](composer.json) against the Magento installation. Use PHP 8.2 or later within PHP 8 on a compatible Magento release. The tested environment is described in [Verification](docs/Verification.md). KramKit Core is optional.
2. Back up staging and review pending Magento schema changes, including changes belonging to other extensions.

Run Composer from the Magento root as the filesystem owner.

```sh
composer require kramkit/module-catalog-permissions:2.0.3
```

For a manual installation, extract the ZIP into `app/code/KramKit/CatalogPermissions`. The registration file belongs directly in that directory. Keep only one installed copy.

After installing through Composer or ZIP, enable the module and apply the Magento setup steps.

```sh
php bin/magento module:enable KramKit_CatalogPermissions
php bin/magento setup:upgrade
php bin/magento cache:clean config layout block_html full_page graphql_query_resolver_result
```

For a production-mode build, include dependency injection compilation and static assets for the Admin and all storefront locales.

```sh
php -d memory_limit=2G bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f en_US
```

## Upgrade from 2.0.1

Keep existing rules and assignments. There is no database migration. Check the Magento URL Rewrite module dependency, deploy the module files, recompile dependency injection in production mode, and clean the caches listed above. Run `php bin/magento kramkit:catalog-permissions:verify --reindex`. Check the product URLs and actions returned by the storefront GraphQL query, including any custom URL provider.

## Upgrade from 2.0.0

Keep the existing database. This update changes no schema. Deploy all module files, recompile dependency injection, clean the listed caches and run the full verification commands below. The format of the public output fingerprint has changed. Regenerate registered sitemaps, feeds and text documents before reopening the store. Recheck the same product query with a guest and buyers in different companies after warming the cache.

## Upgrade from 1.0

Preserve the database and existing rules. Replace the module files and run the deployment commands above. No existing customer is assigned to a company by the upgrade. Existing rules retain linked-product targeting. Use a matching SEO Suite build for the structured data hooks. The separate `KramKit-B2B-Catalog-Permissions-Integrations.zip` provides source patches for the corresponding SEO Suite and Layer Navigation packages. Follow its README if those modules are installed. The matching Product Feed 2.0.0 includes the parent product ID. Test other exporters individually.

Run the following before reopening a protected store. A full refresh invalidates registered sitemap files. Regenerate sitemaps, feeds and public text documents and purge any external copies. Confirm the default cron group runs every minute.

```sh
php bin/magento kramkit:catalog-permissions:verify --full
php bin/magento kramkit:catalog-permissions:verify
```

## First rule

1. Grant the appropriate Admin permissions. Open **Catalog → Catalog Permissions → Rule Templates → Hide prices for guests**.
2. Select one staging store view. Keep **Guests (Not Logged In)** selected and save the rule as a draft.
3. Enter a real SKU in **Preview Unsaved Rule**. Use **Compare Rules** for a guest and a wholesale group. The first match decides.
4. Activate the rule and test a direct URL, a search, a price-free shopper API response and an attempted purchase. Repeat with a signed-in buyer and a warm cache.
5. To pause enforcement, choose **Stores → Configuration → Catalog → B2B Catalog Permissions → Enforce Active Rules** and set it to **No** at the required scope. Pausing can expose the native catalog. Purge external caches and verify guest access.

## Further reading

- [Company catalog demo and pilot checklist](docs/Demo.md)
- [Admin workflows](docs/Admin.md)
- [REST, GraphQL and migration](docs/Api.md)
- [Public output](docs/PublicOutput.md)
- [Performance measurements](docs/Benchmark.md)
- [Production-mode load test and replay](docs/LoadTesting.md)
- [Merchant guide](docs/Merchant.md)
- [Integration, cache behavior and limits](docs/Integration.md)
- [Test results and repeatable checks](docs/Verification.md)
- [Release notes](CHANGELOG.md)
- [MIT license](LICENSE)

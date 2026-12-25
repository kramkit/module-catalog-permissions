# Release notes

## 2.0.3

- Refresh the REST cart item view with Magento quantity and price collectors for unadjusted simple carts. Keep full collection for adjusted, addressed, complex and empty carts. See [integration limits](docs/Integration.md) for custom totals callbacks.
- Reuse missing address lookups during a single buyer's read-only totals pass. Remove the parent when a saved child is restricted even if product filtering already removed the child.
- Add a [32 RPS cart workload](docs/LoadTesting.md), validate customer ownership and monetary totals during revocation and restoration, and audit the arrival schedule. See the [results](docs/Benchmark.md).

## 2.0.2

- Request only the product attributes needed by a GraphQL card selection. Batch canonical URL lookups within the active store. Preserve Magento's individual URL handling for ambiguous rewrites and category contexts.
- Resolve the current account group and website membership in one read. Consume the membership once for that buyer and store. Reuse rule checks within the same request and UTC minute.
- Avoid expanding targets to answer a price facet check when no eligible rule can hide prices.
- Add a [warm service benchmark](docs/LoadTesting.md) and verify GraphQL fragments, aliases and canonical paths across rule changes. Review the [measurements](docs/Benchmark.md) before sizing a store.
- Add an optional check for built-in guest page cache entries before and after rule changes. Document single-view host routing and PHP-FPM cache sizing.

## 2.0.1

- Load active rules by store and customer group. Change the cache revision in the rule transaction. Recheck schedules, customer conditions and company roles on each request.
- Defer product and category expansion until a decision needs them. Group identical customer predicates and evaluate up to 16 per SQL statement. Read matching target rows in one batch and reuse small decoded sets within the request.
- Allow Magento to reuse eligible GraphQL GET responses for the same verified buyer and policy. Preserve native cache tags and send protected responses with `no-store`.
- Check private GraphQL cache headers and live rule changes on warm pages in the load suite. See [test results](docs/Benchmark.md) and [upgrade steps](README.md) for public output regeneration.

## 2.0.0

This cumulative local distribution includes the following development milestones.

- **1.1** applies guest permissions to public catalog exports, sitemaps, structured data and generated text documents. Rebuild existing files during upgrade.
- **1.2** adds advanced conditions, dates, customer lists, variant scope, private storefront and catalog templates, CTA links, CSV migration and bulk changes.
- **1.3** introduces store-specific target indexes, incremental refresh, live fallback and audience-sensitive cache keys.
- **1.4** adds whole-catalog impact, a store and group matrix, saved assertions, rule history and restoration.
- **1.5** adds the GraphQL product card query, administrative REST contracts, ERP references, optional ElasticSuite and Hyvä Checkout integration.
- **2.0** adds website-specific company and role assignments, assortment exceptions and the integration contract for separate price providers.

The distribution also includes a [production-mode load suite](docs/LoadTesting.md) with an isolated fixture, paired HTTP traffic, buyer checks, role changes, stress steps, recovery checks and portable reports.

See [upgrade instructions](README.md), [verification](docs/Verification.md) and [public output](docs/PublicOutput.md).

## 1.0.0

Initial local package for Magento Open Source.

- Added store-view and customer-group policies for category branches, individual SKUs and the full catalog.
- Added visibility, price, purchase and exception actions with deterministic priority.
- Added an Admin rule library, draft comparisons, guest-price starter, version checks and a read-only CLI explanation.
- Integrated storefront collections, direct pages, native search, group-aware cache entries, shopper REST and GraphQL reads, cart writes and final order checks.
- Included merchant instructions, integration boundaries and repeatable tests.

This is the first schema. There is no conversion from another permissions module. Review [integration limits](docs/Integration.md) before enabling rules.

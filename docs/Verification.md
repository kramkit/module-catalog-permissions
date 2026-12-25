# Verification

## Local evidence for 2.0.3

On 25 December 2026 the module passed dependency injection compilation, PHP syntax checks, XML and JSON parsing, JavaScript syntax checks and Composer validation. The PHP suite passed 83 tests with 378 assertions. The Python load tooling passed 24 tests. Integration coverage included 22 basic checks, 40 advanced checks and 37 public-output checks.

The separate 42-response check verified cart identity, items, quantities, shipping assignments, line amounts, totals and total segments with the original customer credentials across role and rule changes. Additional checks verified a 10% discount on a remaining EUR 30 line, an empty cart with zero totals after both items became hidden, and recovery of the EUR 30 line. On the eligible item view an empty discount list and zero payment-fee fields supplied only by full collection were absent. The monetary totals endpoint retained its breakdown.

The saved carts still held their original two lines totaling EUR 45 after the runs. A separate store-scoped warm-cache test completed 126 checks across rule changes, including six direct page cache lookups. The fixture used synthetic accounts and a private database. No real customers, payments or orders were involved.

The last mixed run recorded 270 cart reads per state. Cart p95 moved from 47.85 to 49.53 ms with enforcement active (+3.50%, pass). The dedicated workload recorded 1,920 cart reads per state. Cart p95 moved from 46.35 to 48.34 ms with enforcement active (+4.29%, pass). The last mixed run exceeded 10% for GraphQL cards (+10.06%), Product page (+11.46%). The aggregate p95 change was -0.24%. The two earlier mixed runs missed the cart target at +30.70% and +41.97%. The mixed results varied across runs.

2.0.3 third mix scheduled 9,440 arrivals, with 19 unsent, 0 transport failures and 0 incorrect responses. The last 96 RPS step dropped 19 arrivals. Recovery p95 was 136.95 ms. 2.0.3 cart only scheduled 9,440 arrivals, with 21 unsent, 0 transport failures and 0 incorrect responses. The last 96 RPS step dropped 21 arrivals. Recovery p95 was 48.18 ms.

Each completed test included 206 functional probes, with revocation and restoration verified under load. The trace audit recalculated the paired percentiles, stage counts, errors and arrival schedules. See the [benchmark](Benchmark.md) for every attempt, including failed comparisons, overload and recovery.

## Local evidence for 2.0.2

The 25 December 2026 build passed dependency injection compilation, PHP syntax, XML, JSON and Composer checks. The PHP unit suite ran 68 tests with 297 assertions. Nineteen tests covered the load runner and report validation. Magento integration checks covered 22 basic, 40 advanced and 37 public-output cases.

The warm-cache exercise used 120 HTTP checks per routing mode, including 12 GraphQL selections with aliases and a named fragment. Changing and restoring a live rule with the original shopper sessions preserved the expected card order, rewritten URLs, catalog visibility and redaction. A separate CLI probe checked full and partial selections against individual URL rendering on 4 and 50 requested SKUs. All four result digests matched 2.0.1.

A separate store-scoped run passed 126 checks, including six direct reads from the built-in page cache. In a negative control with website routing both guest keys missed after warm-up even though both pages returned HTTP 200.

The two store-scoped runs with a 384 MiB pool scheduled 12,848 arrivals. They recorded 12,848 responses, 0 dropped arrivals, 0 transport errors and 0 failed response checks. The qualification results were 16 RPS (pass) and 32 RPS (fail). A dropped arrival never reached the storefront. The stress steps above the base rate are exploratory.

Under store routing at 16 RPS all six routes and aggregate p95 met the paired target. At 32 RPS under store routing the paired p95 target was missed for REST cart.

See the [benchmark](Benchmark.md) for the stage results, pool differences and comparison limits. These are local measurements. Production qualification requires a representative isolated staging environment.

## Local evidence for 2.0.1

Tests on 25 December 2026 used Magento Open Source 2.4.9, PHP 8.4.18 and MySQL 8.4.8. The production-mode clone and synthetic accounts were isolated from merchant data.

| Check | Result |
| --- | --- |
| Compilation and automation | Dependency injection compiled. PHPUnit ran 63 tests with 253 assertions. The load suite passed 16 Python tests. |
| Magento services | 22 baseline checks, 38 advanced checks and 37 public-output checks passed. The advanced suite checked repeated customer conditions, nested predicates and guest exclusion. |
| Warm caches | All 108 HTTP checks passed across the original, changed and restored rule. Four audiences used one client cache ID with their original tokens and cookies. No manual purge occurred between rule writes. |
| GraphQL page reuse | In a separate diagnostic series the first GET for each audience reached the controller. The following two identical requests per audience reused the built-in cache. Revoking a role caused a fresh response. Protected responses sent no-store throughout. Diagnostic instrumentation was removed before timing. |
| Correctness at scale | The in-memory evaluator agreed on 318,656 product and 13,312 category cases. The database benchmark verified 58,000 decisions each for direct and indexed lookup on one million synthetic SKU rows. |
| Production-mode traffic | The final two runs scheduled 11,888 arrivals. All 11,846 completed responses passed their checks. The generator dropped 6 arrivals in a 32 RPS window and 36 at the 64 RPS stress step. There were no transport errors. Both runs missed the per-route performance target. |

See the [load results](Benchmark.md) for the differences between the original and optimized builds, paused and active enforcement, and local capacity limits. A production deployment still requires representative traffic on dedicated staging infrastructure.

## Local evidence for 2.0.0

The cumulative build was exercised on 25 December 2026 using Magento Open Source 2.4.9, PHP 8.4.18 and MySQL 8.4.8. The application fixture contained 2,059 product entities and three storefront views. A separate database and search index isolated rule, customer and cart writes. The larger database benchmark used its own synthetic catalog.

| Area | Observed result |
| --- | --- |
| Build | Magento dependency injection compilation, CLI verification, PHP lint, XML parsing, JavaScript syntax and Composer validation passed. |
| Automated suites | 56 unit tests with 211 assertions. Magento completed 22 baseline checks, 36 advanced checks and 37 public-output checks. |
| Visibility | Wishlist and comparison collections kept the allowed item and counted one. Reorder refused the hidden item. Linked and exact modes gave the expected results for synthetic configurable, grouped and bundle parent relations. |
| Rules and operations | Nested attributes, schedules, conflicting writes, atomic imports, idempotent sync, catalog impact, saved checks, revision restore and incremental rebuild passed. A bulk Magento attribute update affected decisions before and after the rebuild. |
| Buyer context | Separate websites, two companies sharing a group, two roles in one company and a restricted guest pricing context were checked. Changing a buyer to a viewer removed the restricted line on cart read and blocked a new add. |
| Admin | Browser checks covered templates, condition controls, draft comparison, catalog impact, history, saved tests and membership pages. The three example CSV drafts imported and exported through REST. |
| Storefront | Luma and Hyvä rendered the restricted price message. A hidden URL returned 404. Search and paging were checked with ElasticSuite. Native OpenSearch was checked separately. |
| Session and proxy | Independent guest and signed-in sessions alternated on the same URL. The guest got a notice, the authorized buyer got the price and two other accounts got 404. A role change produced 404 in the same session and restoration returned 200. A local Varnish 7.6 proxy forwarded the requests without sharing the responses. Magento's built-in cache recorded hits. |
| API | Native GraphQL omitted protected items. The dedicated cards returned the price notice action without an amount or description. Repeated GET queries respected company and role. Management REST rejected unauthorized callers and accepted authenticated sync, CSV, membership updates and versioned deletes. |
| Checkout | Hyvä Checkout 1.3.16 intercepted a restricted quote before its default payment placement service could run. No live payment or order was placed. |
| Public output | Native and SEO Suite sitemaps, LLMS and feed previews respected the four guest actions. Rendered pages omitted protected price metadata. See [Public output](PublicOutput.md) for the required companion builds. |
| Performance | See the [benchmark](Benchmark.md) for the separate policy, database and warm HTTP measurements. |

Full checkout for every composite configuration, production CDN policies, licensed Adobe Commerce B2B, other Magento releases, real contract-price providers, live ERP deliveries and merchant pilots remain unverified. Run the acceptance checklist with the actual theme, search engine, payment path and provider before deployment.

## Concurrent HTTP verification

Use the [load test guide](LoadTesting.md) to reproduce the paired, sustained, stress and recovery stages. Results are recorded separately in [performance measurements](Benchmark.md). A successful functional suite alone does not establish the latency or capacity target.

## Historical baseline for 1.0.0

The test environment used Magento Open Source 2.4.9, PHP 8.4.18, MySQL, Magento OpenSearch, Luma and Hyvä storefronts. It contained 2,059 product entities and three storefront views. Rule changes and test purchases were exercised in a disposable database with a separate search index. No payment or completed order was required.

| Check | Observed result |
| --- | --- |
| Install and build | Declarative setup, dependency injection compilation and CLI explanation succeeded. |
| PHP unit suite | 27 tests, 90 assertions. Includes group zero, ties, sparse exceptions, draft comparison, validation, Unicode and saved cart totals. |
| Magento integration | 22 checks passed. Includes storage, conflicting edits, native add, blocked add, late quote rejection before order-number reservation, an order guard, collection IDs, counts and rollback. |
| Application checks | 53 assertions on HTTP output and Magento-rendered Admin views passed against the compiled build. |
| Cache and scope | Built-in page cache returned hits for both the guest and a signed-in Wholesale buyer on the same product. A subsequent guest hit still omitted the price. Pausing Luma restored the price while the Hyvä view remained restricted. |
| Search and API | In a 12-product search, the guest storefront returned 11 matches, with one price hidden. Guest GraphQL returned 10, while Wholesale returned 12. With an all-catalog denial and a single earlier exception, GraphQL returned exactly one product. |
| Cart | REST rejected hidden, price-protected and purchase-blocked items. A permitted item was added. GraphQL returned a purchase error and kept the allowed line. A one-line saved cart returned zero totals under a later price restriction. Reading it did not persist a deletion. |
| Storefront and Admin | Verified product pages, search and purchase controls in both themes. Luma also covered a configurable product, parent and child category denials, navigation, search suggestions and the scoped switch. Magento rendered the list, named category chooser, guest template and two-result preview. |

The 1.0 figures describe the earlier release. The cumulative build has its own checks above.

## Run the suites

Use the Magento root and a compatible PHPUnit installation. The development suite was run with PHPUnit 12.5.50. For a manual installation the module path is shown below.

```sh
module=app/code/KramKit/CatalogPermissions
vendor/bin/phpunit --no-configuration --do-not-cache-result --bootstrap "$module/Test/bootstrap.php" "$module/Test/Unit"
```

Use a disposable installation with an empty rule library, enforcement enabled and an English test locale for the integration script. Supply the exact disposable database name, store view ID, an in-stock simple SKU with no required options and a second unrelated SKU. The test uses a database transaction and rolls it back. It cleans caches and invokes actual Magento services. Isolate outbound integrations, payment providers and queues before running it.

```sh
PERMISSIONS_TEST_DB=permissions_test php "$module/Test/Integration/verify.php" "$PWD" 1 SAMPLE-100 SAMPLE-200
```

Run the advanced suite with two unrelated, individually visible simple products, customer group 1 and the native wishlist and compare modules. A second website enables the cross-website assertion. Use a disposable database with no existing saved checks. Keep cron and exports isolated because cache and file invalidation can outlive a rollback.

```sh
PERMISSIONS_TEST_DB=permissions_test php "$module/Test/Integration/advanced.php" "$PWD" 1 SAMPLE-100 SAMPLE-200
```

The public-output suite reads four distinct, visible, feed-eligible products. Configure guest actions in argument order as Allow, Hide Price, Hide Product and Block Purchase. Enable the matching SEO Suite and Product Feed releases, local media, product XML and HTML sitemaps and LLMS product listings. Set the LLMS limit to include the entire fixture and disable links-only and salable-only filtering.

```sh
PERMISSIONS_TEST_DB=permissions_test php "$module/Test/Integration/public.php" "$PWD" 1 SAMPLE-100 SAMPLE-200 SAMPLE-300 SAMPLE-400
```

## Store acceptance checklist

1. Record an allowed product, its regular price, a category URL, the search count and a cart line. Use separate browser profiles for guests and buyers.
2. Activate a guest-only category denial. Confirm that the menu, category, descendant, direct product URL, search pages and product API agree. Repeat with a second assignment to a public category.
3. Hide a different item's price. Inspect the rendered source, Open Graph tags, product options, suggestions, comparison, recommendations, structured data and client-side requests. Confirm the shopper API omits the price-protected item.
4. Restrict purchases for a third SKU. Verify that its price remains visible, that a direct REST or GraphQL add fails and that another SKU succeeds. Retest the stored cart after changing the rule.
5. Test the same URLs with the authorized buyer, then revisit the guest profile without clearing caches. Check the reverse proxy separately. Disable and restore enforcement on one view only.
6. Try a stale save from another editor and confirm that the newer definition survives. Restore the staging rules, clear caches and repeat the baseline.

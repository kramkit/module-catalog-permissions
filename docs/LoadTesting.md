# Production-mode load testing

This suite measures a complete Magento Open Source storefront under concurrent traffic. It compares a store with enforcement paused to the same store with active, indexed permissions. Each response is checked against the expected buyer outcome. A fast page that exposes a protected product fails the run.

Run the suite on an isolated clone with synthetic data. The runner accepts a loopback origin and a separate database with a name starting with `kkload`. It creates synthetic accounts, carts, groups, memberships and rules. It changes the store override and clears Magento caches. Keep email, cron, payment integrations, outgoing webhooks, imports and fulfillment disconnected. Give the clone its own application files, search index prefix, cache storage and sessions. Dispose of the clone after the exercise. Do not point this suite at a live store.

## Prepare the clone

1. Install the tested module and the matching storefront components. Run Magento in production mode with generated dependency injection code, deployed en_US assets, OPcache, a static PHP-FPM pool and Nginx. Enable the built-in full page cache. Use the same store view for the local storefront, REST and GraphQL. The standard example uses Luma on `http://127.0.0.1:19265/`.
2. Set the OpenSearch index prefix to the exact disposable database name. Rebuild the catalog, stock, price, category and search indexes. Make sure Magento's unsecure base web URL matches the test origin, with the trailing slash in Magento. Keep existing shared search indexes and application databases outside the clone.
3. Use a clean customer table, empty permission library, no permission configuration overrides, customer group 1 and the standard customer tax class 3. Have at least 20 website products. The seed creates enough additional test groups to reach the configured group count. Active buyers use group 1 and guests use group 0. The remaining groups exercise rule selection. The test does not simulate an authenticated buyer in every group.
4. Copy `Test/Performance/Load/example.json` outside the web root and adapt it to the clone. Supply four distinct, salable, individually visible simple SKUs. The first and fourth must be orderable without options. The first two must appear as direct links in the specified category and search results before restrictions. The product and hidden paths must correspond to the first and second SKUs. Choose a price marker that is present on the first unrestricted product and absent when price is hidden. Use a plain English notice. The preflight checks all expectations twice before each timed window.
5. Provide Python 3.10 or later with the standard library and a matching PHP CLI. Use an isolated PHP-FPM master if collecting worker metrics. The optional Unix sampler reads only child PID, CPU time and RSS through `pgrep` and `ps`. Measure the load generator separately when qualifying server capacity.

### Check the PHP-FPM pool

Capture OPcache statistics from the dedicated PHP-FPM pool before and after warming all routes. PHP CLI has a separate cache. Use an existing protected diagnostic mechanism and keep this information off public storefront URLs. Record the memory allowance, free bytes, cached script count, key limit, cache-full flag, miss count and restarts. A full cache can increase response times even with enforcement paused.

For a comparison, keep the same pool configuration throughout both states. If you change memory or key limits, warm the new pool and start a separate series. Keep results from the original configuration. Select capacity for the entire installation and its deployment process. The memory used on the local fixture is specific to its installed modules.

### Check guest page reuse

Record the actual FastCGI run type and code. A store view outside the default website can add a store value to the HTTP context after the first guest cache lookup. In this case the saved page and the next request without cookies can use different native identifiers. An enabled cache and a successful response cannot confirm a hit.

For a dedicated test host that serves exactly one view, select the intended store code explicitly. For example, the Luma fixture uses the following values in the FastCGI parameters passed to the Magento entry point.

```nginx
fastcgi_param MAGE_RUN_TYPE store;
fastcgi_param MAGE_RUN_CODE luma;
```

Replace any existing definitions in the isolated host. Check the resolved store, currency, links, REST and GraphQL scope before replay. Keep website routing when a host requires store switching. Do not force a view globally, remove cache variations or override protected response headers. If routing changes, warm the new configuration and keep the original run for comparison.

## Run the checks

From the disposable Magento root, use a private temporary directory outside the application. Set the actual disposable database name and profile path. Generate a fresh temporary customer password in the same shell. Keep it for repeats on this fixture.

```sh
suite="$PWD/app/code/KramKit/CatalogPermissions/Test/Performance/Load"
results=$(mktemp -d)
export PERMISSIONS_TEST_DB=kkload_staging01
export PERMISSIONS_TEST_PASSWORD="$(php -r 'echo bin2hex(random_bytes(24));')"
profile=/path/to/staging-profile.json
python3 -B -m unittest discover -s "$suite" -p 'test_*.py'
python3 -B "$suite/run.py" "$PWD" --profile "$profile" --output "$results/smoke" --seed --quick
```

Use `--seed` exactly once per fresh clone. The smoke run checks sign-in, cart preparation, assertions, role changes and recovery at reduced volume. It cannot qualify a release. A repeated run uses the existing synthetic accounts and restores missing fixture lines before timing.

```sh
python3 -B "$suite/run.py" "$PWD" --profile "$profile" --output "$results/measured" \
  --rate 32 --workers 24 --seconds 30 --soak 90 --step 10
python3 -B "$suite/audit.py" "$results/measured"
python3 -B "$suite/render.py" "$results/measured/report.json" "$results/summary"
python3 -B "$suite/cache_check.py" "$PWD" --profile "$profile"
unset PERMISSIONS_TEST_PASSWORD PERMISSIONS_TEST_DB
```

Append `--fpm-pid` with the dedicated PHP-FPM master PID for optional stage metrics. Use a new output directory per run. An exit status of 0 means the selected check passed. Status 1 means a completed run missed a target. Status 2 means the run aborted. Render a completed run even when it misses a target. Keep the JSON and CSV data for diagnosis. The audit command recomputes stage metrics and paired p95 changes, checks the replay schedule and confirms that all eight role probes ran. A report marked `restored` confirms the role and temporary store override were restored. Synthetic rules, test accounts, history and cart records remain in the disposable database. Delete that installation, its database and grants, its exact private search indexes and temporary credentials after archiving results.

### Saved cart checks

Run this separate check on a seeded clone while the fixture environment variables are set. It requires one currency, unit quantities, two simple physical products and zero discounts, taxes and shipping fees. Use separate targeted tests for adjusted carts.

```sh
python3 -B "$suite/cart_check.py" "$PWD" --profile "$profile"
```

The test signs in once per account. It compares the REST cart and totals for each buyer with enforcement paused and active, then revokes and restores a role and a rule exception. A final paused read verifies that both original lines are still present with the same IDs. The 42 responses cover quote ownership, item IDs, quantities, shipping assignments, line prices, subtotal and grand total segments. The timed playlist remains unchanged. The 32 RPS limit refers to total mixed traffic. With four 30-second windows the cart route contributes 270 samples per state.

### Full-rate REST cart test

Use `--cart-only` to direct every scheduled arrival to `GET /V1/carts/mine`. The default mixed run above still uses the original route weights. Run them sequentially. Both modes use the same clock, worker limit, response checks, paired windows, role changes, stress steps and recovery.

```sh
python3 -B "$suite/run.py" "$PWD" --profile "$profile" --output "$results/carts" \
  --cart-only --rate 32 --workers 24 --seconds 30 --soak 90 --step 10
python3 -B "$suite/audit.py" "$results/carts"
python3 -B "$suite/render.py" "$results/carts/report.json" "$results/cart-summary"
```

The three authenticated shoppers rotate equally through the paired windows. Each state has 1,920 cart reads, 640 per shopper. During sustained traffic the two unaffected accounts keep reading their restricted carts while the North buyer changes role. Functional probes still cover all channels. The audit checks each arrival against the expected route, shopper and offset. Use the mixed and cart-only reports together. The focused test cannot qualify other routes.

### Warm-cache rule checks

Run `cache_check.py` separately on the seeded clone with no other load runner active. It uses the same three accounts, session cookies and bearer tokens throughout. Each native GraphQL GET carries the same client cache ID across all four audiences. After warm-up the script changes the North buyer exception from Allow to Hide and restores Allow through the normal rule repository. Between these writes the test does not manually clear caches or sign in again. Each state checks all 18 cases in forward and reverse order for 108 checks. Another 12 requests use GraphQL aliases and a fragment to check titles, card order and storefront paths for all four audiences. The full suite runs 120 checks. The script restores the original synthetic exception and clears the temporary store override on exit. It leaves rule history in the disposable database.

For Magento's built-in cache, add the optional page checks while the same fixture environment variables are set. Supply the actual FastCGI run type and code. Use `--page-cache website luma` only if the pool is configured with that website code.

```sh
python3 -B "$suite/cache_check.py" "$PWD" --profile "$profile" --page-cache store luma
```

After each of the three HTTP rounds a new CLI process per route asks Magento's page cache to load the guest product and category with the same host, path, query and store selection. It checks the returned content for the guest restriction without invoking page rendering or printing cached HTML. These six checks bring the total to 126. A miss fails this optional check. The probe requires shared cache storage and matching application configuration between CLI and PHP-FPM. It tests availability under the expected key and does not measure hit rates. Check custom routing, design context and intentionally uncacheable layouts separately.

### Profile service calls

Run this optional probe separately after seeding. The fixture must have the North buyer in the buyer role and enforcement enabled. From the clone root, keep the same environment variables as the HTTP suite and restore the override afterwards.

```sh
php "$suite/Fixture.php" "$PWD" active < "$profile"
php -d memory_limit=1G "$suite/profile.php" "$PWD" "$profile" > "$results/profile.json"
php "$suite/Fixture.php" "$PWD" restore < "$profile"
```

The CLI probe uses the GraphQL area and an anonymous storefront context. It compares full cards to Magento's per-product URL lookup and checks the same fields on a shorter selection. Four fixture SKUs and up to 46 more products exercise small and large lists. Each of 11 samples counts SQL statements and URL rewrite reads through the Magento database profiler. Only counts, elapsed times and response digests are emitted. Compare digests only on identical catalogs with matching store origins. The probe also measures the signed-in group and membership lookup and a loop of 1,000 permission, cache variation and price checks. These measurements exclude HTTP dispatch and serialization.

## Traffic and expected behavior

The default fixture creates five scenario rules and 495 additional active rules. Each additional rule covers 16 SKUs outside the four probes. Rule selection rotates across the configured groups. All rules use exact SKU targeting. The test checks a sampled catalog of up to 50,000 website SKUs. The database benchmark covers a separate one-million-row workload.

| Persona | First SKU | Second SKU | Third SKU | Fourth SKU |
| --- | --- | --- | --- | --- |
| Guest | Price hidden, notice, no purchase | Hidden | Purchase blocked | Allowed |
| North buyer | Allowed | Allowed | Allowed | Allowed |
| South buyer | Hidden | Allowed | Allowed | Allowed |
| North viewer | Hidden | Allowed | Allowed | Allowed |

With enforcement paused, all four SKUs are unrestricted. Each signed-in account starts with the first and fourth products in a cart. REST reads must omit the first product for restricted accounts. Customer tokens and storefront session cookies are kept in memory. No order is placed. HTTP redirects during sign-in must stay on the configured loopback origin. The traffic generator follows no redirects during timed samples.

| Route | Paired mix | Validation |
| --- | ---: | --- |
| Product detail | 24% | Alternate guest and authorized buyer on the same URL. Check price marker, notice, structured price metadata and cache-control directives. |
| Category | 16% | Check the first product link and guest notice. The second product link must disappear. |
| Search | 14% | Check the same conditions in OpenSearch results. |
| Native GraphQL products | 16% | Exact SKU set and total count for all four audiences. Omit protected prices and check `no-store` under enforcement. |
| GraphQL catalog cards | 16% | Exact product actions, visibility, purchase flags and a null description for protected prices. |
| REST cart | 14% | Exact saved item set and count for each signed-in buyer. |

## Stages and thresholds

1. Run four paired windows in paused, active, active, paused order. Each pair replays the same seeded schedule and audience order. Warm-up and sign-in are outside the timed windows. The client sends evenly spaced arrivals independently of response completion. Each request uses a fresh HTTP connection, an uncompressed response and a ten-second socket timeout.
2. Keep traffic running while the North buyer becomes a viewer and then a buyer again. Background requests use the other three personas. Check the same North session and token after each committed update on the product page, both GraphQL routes and REST cart. In-flight requests never have to guess which policy applies.
3. Increase the offered rate to 1, 1.5, 2 and 3 times the paired rate, capped at 300 per second. Stress rotates through all 18 cases, including expected 404 pages. It has a different request mix. Stop increasing load after a validation error or more than 1% errors in a step. Return to the paired rate, then check recovery.
4. The default acceptance rule requires zero errors and at least 100 samples per route and state, with p95 overhead at most 10% overall and for every paired route. The local p95 budgets are 300 ms for product pages, 500 ms for category, search and GraphQL, and 750 ms for carts and negative probes. These are engineering targets. The active aggregate, sustained stage, first stress step and recovery must pass their budgets. Additional stress steps explore capacity. Any invalid response prevents qualification, even above the base rate. A dropped arrival above the base rate indicates saturation at that step.
5. Repeat at the merchant's representative rate with the actual audience and product distribution. Run longer soak windows, for example `--soak 3600`, on dedicated hardware with application, database, search, FPM and cache monitoring. Verify token and session lifetimes cover the entire run. Repeat cold-cache and external proxy tests separately. Do not extrapolate a single-host result to a production cluster.

## Reading the artifacts

The portable HTML comparison and summary CSV are generated from `report.json`. Each stage also writes one row per scheduled arrival, including route, synthetic persona, status, delay, latency and validation outcome. Bodies, URLs, customer credentials, cookies and tokens are excluded. Response time starts at the planned arrival and ends after reading the body. Validation time occupies a worker but is excluded from the recorded response time. Percentiles use nearest rank. The client records a dropped arrival when no worker is available, with no latency sample. A timeout retains its elapsed time. Goodput counts validated responses divided by the elapsed window including any drain time. Missing Magento cache-debug headers are recorded as unknown. Production mode normally suppresses those headers.

Compare both windows, the p99 tail and errors before interpreting p95. A paired run with dropped arrivals cannot establish the overhead target. Pool CPU is measured across matching workers at the start and end of a stage. A changed process set makes CPU cost unavailable. The RSS metric is the largest individual worker at the end of a stage. Shared OPcache pages can appear in several processes.

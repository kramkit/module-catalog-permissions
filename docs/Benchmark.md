# Catalog permission performance

## Version 2.0.3

The last mixed run recorded 270 cart reads per state. Cart p95 moved from 47.85 to 49.53 ms with enforcement active (+3.50%, pass). The dedicated workload recorded 1,920 cart reads per state. Cart p95 moved from 46.35 to 48.34 ms with enforcement active (+4.29%, pass). The last mixed run exceeded 10% for GraphQL cards (+10.06%), Product page (+11.46%). The aggregate p95 change was -0.24%. The two earlier mixed runs missed the cart target at +30.70% and +41.97%. The mixed results varied across runs.

The 25 December 2026 tests ran on an isolated production-mode Magento Open Source 2.4.9 clone with PHP 8.4.18, Nginx, six static PHP-FPM workers, 384 MiB OPcache, Luma store routing and native OpenSearch. There were 500 active rules, 50 groups and 2,059 website products. The generator used 24 client slots. See the [load test guide](LoadTesting.md) for the commands, fixture and response checks.

### REST cart at 32 RPS

The original workload assigns a 14% weight to REST carts and covers six storefront routes. The dedicated workload sends every arrival to GET /V1/carts/mine. Both offer 32 requests per second across four 30-second windows, with enforcement paused, active, active and paused. Both pairs replay the same shoppers and planned offsets. The dedicated workload rotates the three authenticated accounts equally. The generator measures from planned arrival through response body receipt. The relative target permits a maximum increase of 10% in nearest-rank p95, with at least 100 samples and zero errors per state. Percent changes use unrounded values. All latency columns use milliseconds.

| Build | Cart reads per state | Off p50 | On p50 | Off p95 | On p95 | Change | Errors | Cart gate |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 2.0.2 repeat | 270 | 43.84 | 49.37 | 51.29 | 60.70 | +18.34% | 0 | Fail |
| Address reads only | 270 | 44.55 | 49.58 | 52.87 | 62.03 | +17.32% | 0 | Fail |
| 2.0.3 first mix | 270 | 58.32 | 64.30 | 79.23 | 103.56 | +30.70% | 0 | Fail |
| 2.0.3 repeat mix | 270 | 43.66 | 49.18 | 51.28 | 72.79 | +41.97% | 0 | Fail |
| 2.0.3 cart only | 1920 | 43.97 | 45.52 | 46.35 | 48.34 | +4.29% | 0 | Pass |
| 2.0.3 third mix | 270 | 42.65 | 44.34 | 47.85 | 49.53 | +3.50% | 0 | Pass |

The 2.0.2 repeat exceeded the cart target. Reusing missing address lookups alone reduced repeated payment-profile reads from 15 to 3 during one filtered cart calculation on this installation, but still exceeded the target. The final build uses Magento quantity and price collectors for eligible simple item reads. It retains full totals calculation for the totals service, adjusted carts, writes and checkout. The experiment did not place an order or submit a payment.

The first two mixed runs of 2.0.3 missed the relative limit on all six routes. During the first run the shared host was also running other PHP and database jobs. These tests cannot isolate the effect of that activity. The repeats kept the build, routing, PHP pool and arrival schedule unchanged. All attempts are shown. Shared-host measurements are sensitive to other jobs. Repeat on dedicated hardware with realistic promotions, taxes, customer addresses and custom collectors before sizing production.

### Shopper distribution

North keeps both lines. The South buyer and the North viewer lose one line under active permissions. Persona percentiles are diagnostic. The mixed run contains only 90 observations per buyer and state. The cart-only run has 640 per buyer and state.

| Build | Buyer | Per state | Off p50 | On p50 | Off p95 | On p95 | Change | Off p99 | On p99 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 2.0.2 repeat | North | 90 | 43.42 | 45.14 | 51.29 | 50.36 | -1.82% | 70.42 | 73.70 |
| 2.0.2 repeat | South | 90 | 43.57 | 52.58 | 50.98 | 60.95 | +19.57% | 64.26 | 158.54 |
| 2.0.2 repeat | Viewer | 90 | 44.57 | 52.32 | 52.32 | 63.27 | +20.93% | 115.17 | 165.35 |
| Address reads only | North | 90 | 44.66 | 44.89 | 51.03 | 57.46 | +12.60% | 85.50 | 96.37 |
| Address reads only | South | 90 | 44.55 | 53.39 | 53.40 | 69.87 | +30.84% | 64.55 | 267.97 |
| Address reads only | Viewer | 90 | 44.07 | 50.90 | 52.87 | 60.43 | +14.30% | 118.30 | 85.42 |
| 2.0.3 first mix | North | 90 | 56.85 | 63.65 | 79.69 | 101.68 | +27.59% | 127.17 | 110.72 |
| 2.0.3 first mix | South | 90 | 58.65 | 65.23 | 81.75 | 107.47 | +31.47% | 162.87 | 168.25 |
| 2.0.3 first mix | Viewer | 90 | 59.63 | 61.10 | 77.26 | 101.78 | +31.75% | 81.43 | 111.66 |
| 2.0.3 repeat mix | North | 90 | 43.94 | 48.72 | 51.57 | 70.96 | +37.61% | 91.75 | 81.41 |
| 2.0.3 repeat mix | South | 90 | 44.85 | 49.18 | 53.98 | 71.04 | +31.59% | 69.10 | 88.19 |
| 2.0.3 repeat mix | Viewer | 90 | 43.23 | 49.16 | 50.79 | 76.16 | +49.94% | 88.68 | 86.27 |
| 2.0.3 cart only | North | 640 | 43.94 | 45.12 | 46.37 | 47.80 | +3.07% | 47.80 | 51.03 |
| 2.0.3 cart only | South | 640 | 44.09 | 45.94 | 46.40 | 48.40 | +4.31% | 47.72 | 50.74 |
| 2.0.3 cart only | Viewer | 640 | 43.86 | 45.66 | 46.12 | 48.46 | +5.07% | 47.98 | 50.37 |
| 2.0.3 third mix | North | 90 | 43.35 | 43.63 | 47.71 | 48.99 | +2.68% | 57.58 | 59.11 |
| 2.0.3 third mix | South | 90 | 42.42 | 44.88 | 47.45 | 49.57 | +4.46% | 50.82 | 52.38 |
| 2.0.3 third mix | Viewer | 90 | 42.55 | 44.62 | 48.33 | 49.53 | +2.48% | 51.46 | 105.57 |

### Qualification and capacity

Every run has a 90-second sustained stage, followed by 10-second stress steps at 32, 48, 64 and 96 RPS and a 10-second recovery at 32 RPS. The suite gate covers paired comparisons, response validation, sustained traffic, the initial stress step and recovery. Higher steps explore saturation. Dropped arrivals never reached Magento. A short peak cannot establish sustainable capacity.

The dedicated test completed all 2,880 sustained reads at 32 RPS with p95 of 48.71 ms. At 48 and 64 RPS all scheduled reads succeeded. At 96 RPS the 24 client slots filled and 21 of 960 arrivals went unsent. The 939 responses returned HTTP 200 and passed validation. At 32 RPS after the peak, all 320 reads succeeded with p95 of 48.18 ms.

| Build | Scheduled | Completed | Dropped | Transport | Incorrect | On p95 | Soak p95 | Recovery p95 | Suite |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 2.0.2 repeat | 9440 | 9246 | 194 | 0 | 0 | 138.31 | 140.42 | 138.94 | Fail |
| Address reads only | 9440 | 9300 | 140 | 0 | 0 | 144.25 | 142.36 | 200.52 | Fail |
| 2.0.3 first mix | 9440 | 9440 | 0 | 0 | 0 | 260.80 | 168.23 | 137.20 | Fail |
| 2.0.3 repeat mix | 9440 | 9440 | 0 | 0 | 0 | 163.72 | 137.43 | 138.23 | Fail |
| 2.0.3 cart only | 9440 | 9419 | 21 | 0 | 0 | 48.34 | 48.71 | 48.18 | Pass |
| 2.0.3 third mix | 9440 | 9421 | 19 | 0 | 0 | 137.01 | 136.97 | 136.95 | Fail |

| Workload | Stage | RPS | Scheduled | Completed | Dropped | Transport | Incorrect | p95 | p99 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 2.0.3 repeat mix | sustained | 32 | 2880 | 2880 | 0 | 0 | 0 | 137.43 | 148.86 |
| 2.0.3 repeat mix | stress-1 | 32 | 320 | 320 | 0 | 0 | 0 | 128.78 | 144.97 |
| 2.0.3 repeat mix | stress-2 | 48 | 480 | 480 | 0 | 0 | 0 | 134.29 | 142.61 |
| 2.0.3 repeat mix | stress-3 | 64 | 640 | 640 | 0 | 0 | 0 | 132.57 | 147.01 |
| 2.0.3 repeat mix | stress-4 | 96 | 960 | 960 | 0 | 0 | 0 | 141.08 | 156.91 |
| 2.0.3 repeat mix | recovery | 32 | 320 | 320 | 0 | 0 | 0 | 138.23 | 144.78 |
| 2.0.3 cart only | sustained | 32 | 2880 | 2880 | 0 | 0 | 0 | 48.71 | 52.17 |
| 2.0.3 cart only | stress-1 | 32 | 320 | 320 | 0 | 0 | 0 | 47.83 | 48.97 |
| 2.0.3 cart only | stress-2 | 48 | 480 | 480 | 0 | 0 | 0 | 46.79 | 47.94 |
| 2.0.3 cart only | stress-3 | 64 | 640 | 640 | 0 | 0 | 0 | 45.74 | 47.21 |
| 2.0.3 cart only | stress-4 | 96 | 960 | 939 | 21 | 0 | 0 | 208.14 | 390.42 |
| 2.0.3 cart only | recovery | 32 | 320 | 320 | 0 | 0 | 0 | 48.18 | 49.27 |
| 2.0.3 third mix | sustained | 32 | 2880 | 2880 | 0 | 0 | 0 | 136.97 | 142.57 |
| 2.0.3 third mix | stress-1 | 32 | 320 | 320 | 0 | 0 | 0 | 129.97 | 136.17 |
| 2.0.3 third mix | stress-2 | 48 | 480 | 480 | 0 | 0 | 0 | 136.49 | 141.90 |
| 2.0.3 third mix | stress-3 | 64 | 640 | 640 | 0 | 0 | 0 | 131.56 | 144.18 |
| 2.0.3 third mix | stress-4 | 96 | 960 | 941 | 19 | 0 | 0 | 184.63 | 421.70 |
| 2.0.3 third mix | recovery | 32 | 320 | 320 | 0 | 0 | 0 | 136.95 | 140.73 |

A cart pass applies to that route and workload. The suite also applies the other route and stage limits. Check the [integration constraints](Integration.md) before using the optimized read on a store with custom totals.

## Version 2.0.2

The 25 December 2026 runs used the same 500 active rules, 50 customer groups, 2,059 website SKUs, 2,056 search documents and four test audiences. The local production-mode Magento 2.4.9 clone ran PHP 8.4.18 with six PHP-FPM workers, Nginx, Luma, native OpenSearch and built-in page caching. The generator used 24 client slots. The [load test guide](LoadTesting.md) describes the fixture, service probe and timing controls.

### Card and buyer lookup costs

With the 50-SKU list, 49 visible cards had identical output digests across builds. The full selection reduced URL rewrite reads from 49 to 1. The shorter selection skipped URL lookups entirely. The buyer group and website membership required 1 query instead of 2. The median for 1,000 calls each to action, cache variation and hidden-price checks changed from 6.869 to 3.387 ms.

| Card request | Returned | Old SQL | New SQL | Old p50 ms | New p50 ms | Change |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 4 SKUs, full | 3 | 5 | 3 | 2.842 | 2.533 | -10.9% |
| 4 SKUs, selected | 3 | 5 | 2 | 2.823 | 2.033 | -28.0% |
| 50 SKUs, full | 49 | 51 | 3 | 16.844 | 10.073 | -40.2% |
| 50 SKUs, selected | 49 | 51 | 2 | 16.414 | 7.228 | -56.0% |

The CLI probe ran 11 samples per selection. It measured warm Magento services and SQL counts in one process. Full cards include names, descriptions, images and URLs. Selected fields cover SKU, action, price visibility, purchase permission and description. Only buyer-visible fields enter the comparison. The HTTP suite also includes Magento bootstrap, rendering and network overhead.

### Request latency and limits

The two store-scoped runs with a 384 MiB pool scheduled 12,848 arrivals. They recorded 12,848 responses, 0 dropped arrivals, 0 transport errors and 0 failed response checks. The qualification results were 16 RPS (pass) and 32 RPS (fail). A dropped arrival never reached the storefront. The stress steps above the base rate are exploratory.

Under store routing at 16 RPS all six routes and aggregate p95 met the paired target. At 32 RPS under store routing the paired p95 target was missed for REST cart.

| Build | Run type | OPcache | RPS | Scheduled | Drops | Transport | Failed checks | On p50 | On p95 | Soak p95 | Recovery p95 | Gate |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 2.0.1 archive | Unknown | Unrecorded | 16 | 3408 | 0 | 0 | 0 | 26.3 | 146.8 | 142.4 | 200.7 | Fail |
| 2.0.1 archive | Unknown | Unrecorded | 32 | 8480 | 42 | 0 | 0 | 51.9 | 360.2 | 171.1 | 141.1 | Fail |
| 2.0.1 repeat | Website | 128 MiB | 16 | 3408 | 26 | 0 | 0 | 123.4 | 459.3 | 182.8 | 190.4 | Fail |
| 2.0.2 | Website | 128 MiB | 16 | 3408 | 39 | 0 | 0 | 110.0 | 237.9 | 299.5 | 232.0 | Pass |
| 2.0.2 | Website | 384 MiB | 16 | 3408 | 0 | 0 | 0 | 56.3 | 166.5 | 161.4 | 145.2 | Fail |
| 2.0.2 | Website | 384 MiB | 32 | 9440 | 295 | 0 | 0 | 59.6 | 179.8 | 225.4 | 219.7 | Fail |
| 2.0.2 | Store | 384 MiB | 16 | 3408 | 0 | 0 | 0 | 30.2 | 155.8 | 144.0 | 137.4 | Pass |
| 2.0.2 | Store | 384 MiB | 32 | 9440 | 0 | 0 | 0 | 26.4 | 136.7 | 137.9 | 143.5 | Fail |

All latency columns are in milliseconds. All 16 RPS runs used 25 seconds per window, 45 seconds of sustained traffic and 8 seconds per stress step. The 32 RPS schedule used 30, 90 and 10 seconds, respectively. The archived, repeated and optimized pairs replayed the same routes, audiences and offsets at each base rate. The qualification applies to paired response times, functional checks, sustained traffic, the first stress step and recovery. The higher stress rates explore saturation separately.

The original 2.0.1 archive did not record OPcache limits or the FastCGI run type. The 2.0.1 repeat had a latency spike in its second window. The initial 2.0.2 run filled the 128 MiB pool. For the next series the dedicated PHP-FPM pool used 384 MiB and a maximum accelerated file setting of 40,000. This change only applied to the isolated clone. Do not attribute differences between those configurations to the module alone. All runs shared host resources with other processes. Repeat on dedicated staging before sizing a production installation.

| PHP-FPM pool | Full | Used MiB | Free MiB | Scripts | Keys | Max keys | Hit rate |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 128 MiB after 16 RPS | Yes | 128.0 | 0.0 | 5670 | 11227 | 16229 | 93.02% |
| 384 MiB after first window | No | 160.4 | 223.6 | 6786 | 13389 | 65407 | 99.79% |
| 384 MiB after 32 RPS | No | 161.6 | 222.4 | 6891 | 13599 | 65407 | 99.98% |
| 384 MiB after 16 RPS | No | 161.6 | 222.4 | 6891 | 13599 | 65407 | 99.98% |
| 384 MiB store · 32 RPS | No | 161.6 | 222.4 | 6891 | 13599 | 65407 | 99.97% |
| 384 MiB store · 16 RPS | No | 161.6 | 222.4 | 6891 | 13599 | 65407 | 99.98% |

### Store routing and page reuse

Each pair compares active enforcement on the same 2.0.2 build with 384 MiB OPcache. Values are p95 in milliseconds. The first series routed the isolated host by website. Its Luma store was outside the default website. For a guest without cookies Magento added a store value between the initial lookup and the cache write. The native identifiers differed with rules both paused and active. The permission variation stayed constant within each request. The second series selected the same Luma store view directly on its dedicated host. After HTTP warm-up, a separate Magento process found the guest product and category under the expected keys in all three rule states. The same checks missed both pages with website routing. The PHP pool was reloaded and warmed after removing diagnostic instrumentation. These series include normal host variability. A shared host with multiple store views needs its own routing checks. Preserve the native context and all privacy controls.

With active rules at 32 RPS the category p95 changed from 190.0 to 24.7 ms and product p95 changed from 121.2 to 25.6 ms. The 96 RPS step dropped 295 of 960 arrivals before the change and 0 afterwards. It lasted ten seconds. It does not establish sustained capacity.

| Route | 16 RPS website / store | Change | 32 RPS website / store | Change |
| --- | ---: | ---: | ---: | ---: |
| Product page | 116.4 / 39.1 | -66.4% | 121.2 / 25.6 | -78.9% |
| Category | 196.8 / 32.0 | -83.8% | 190.0 / 24.7 | -87.0% |
| Search results | 184.0 / 351.3 | +90.9% | 204.5 / 142.0 | -30.6% |
| GraphQL products | 34.6 / 36.1 | +4.2% | 37.3 / 28.8 | -22.8% |
| GraphQL cards | 59.2 / 71.9 | +21.5% | 61.6 / 47.6 | -22.7% |
| REST cart | 92.5 / 112.1 | +21.1% | 77.1 / 57.3 | -25.7% |
| All routes | 166.5 / 155.8 | -6.4% | 179.8 / 136.7 | -24.0% |

### Paired p95 by route with a 384 MiB pool

Each cell shows paused enforcement followed by active rules. The four windows ran in paused, active, active and paused order. The target requires at least 100 requests per route and state, zero errors and a p95 increase of at most 10% per route and overall.

#### Website routing

| Route | 16 RPS off / on ms | Change | Gate | 32 RPS off / on ms | Change | Gate |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Product page | 125.2 / 116.4 | -7.0% | Pass | 124.9 / 121.2 | -2.9% | Pass |
| Category | 172.6 / 196.8 | +14.0% | Fail | 184.9 / 190.0 | +2.7% | Pass |
| Search results | 209.8 / 184.0 | -12.3% | Pass | 209.7 / 204.5 | -2.4% | Pass |
| GraphQL products | 34.1 / 34.6 | +1.4% | Pass | 36.9 / 37.3 | +1.0% | Pass |
| GraphQL cards | 58.5 / 59.2 | +1.2% | Pass | 60.7 / 61.6 | +1.6% | Pass |
| REST cart | 67.6 / 92.5 | +37.0% | Fail | 66.9 / 77.1 | +15.3% | Fail |
| All routes | 178.4 / 166.5 | -6.7% | Pass | 174.9 / 179.8 | +2.8% | Pass |

#### Store routing

| Route | 16 RPS off / on ms | Change | Gate | 32 RPS off / on ms | Change | Gate |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Product page | 46.3 / 39.1 | -15.5% | Pass | 23.7 / 25.6 | +7.8% | Pass |
| Category | 38.8 / 32.0 | -17.5% | Pass | 24.1 / 24.7 | +2.4% | Pass |
| Search results | 546.2 / 351.3 | -35.7% | Pass | 150.4 / 142.0 | -5.6% | Pass |
| GraphQL products | 41.4 / 36.1 | -12.8% | Pass | 28.0 / 28.8 | +2.9% | Pass |
| GraphQL cards | 98.9 / 71.9 | -27.2% | Pass | 48.7 / 47.6 | -2.1% | Pass |
| REST cart | 107.9 / 112.1 | +3.9% | Pass | 49.5 / 57.3 | +15.8% | Fail |
| All routes | 148.1 / 155.8 | +5.2% | Pass | 138.0 / 136.7 | -1.0% | Pass |

### Cart reads by shopper with store routing

The North buyer keeps both lines. The other shoppers lose one line and Magento recalculates their totals under active rules. Returning an old total could expose a restricted amount. Times describe completed REST reads in the paired windows. Each shopper subgroup is smaller than the full route sample.

| Base RPS | Shopper | Cart outcome | Off p50 | On p50 | Off p95 | On p95 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 16 | North | Both lines retained | 44.2 | 45.6 | 108.8 | 74.2 |
| 16 | South | One line excluded | 46.2 | 52.8 | 107.9 | 161.6 |
| 16 | Viewer | One line excluded | 45.6 | 52.6 | 148.2 | 143.8 |
| 32 | North | Both lines retained | 44.1 | 44.1 | 51.6 | 50.4 |
| 32 | South | One line excluded | 42.9 | 50.3 | 49.3 | 57.9 |
| 32 | Viewer | One line excluded | 41.7 | 52.7 | 48.7 | 59.8 |

### Stress and recovery with store routing and a 384 MiB pool

| Base RPS | Stage | RPS | Scheduled | Dropped | p95 ms | p99 ms | Over budget |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 16 | sustained | 16 | 720 | 0 | 144.0 | 158.7 | — |
| 16 | stress-1 | 16 | 128 | 0 | 129.7 | 141.4 | — |
| 16 | stress-2 | 24 | 192 | 0 | 132.3 | 136.6 | — |
| 16 | stress-3 | 32 | 256 | 0 | 129.9 | 139.5 | — |
| 16 | stress-4 | 48 | 384 | 0 | 134.0 | 143.7 | — |
| 16 | recovery | 16 | 128 | 0 | 137.4 | 143.1 | — |
| 32 | sustained | 32 | 2880 | 0 | 137.9 | 145.3 | — |
| 32 | stress-1 | 32 | 320 | 0 | 128.9 | 140.8 | — |
| 32 | stress-2 | 48 | 480 | 0 | 136.6 | 143.2 | — |
| 32 | stress-3 | 64 | 640 | 0 | 142.3 | 206.2 | — |
| 32 | stress-4 | 96 | 960 | 0 | 202.7 | 327.4 | — |
| 32 | recovery | 32 | 320 | 0 | 143.5 | 168.6 | — |

The workload used the same 24 client slots in every run. A busy generator can drop scheduled traffic without receiving any HTTP error. The evidence archive retains all runs, including the initial saturated pool. The next section records the earlier version on the same catalog.

## Version 2.0.1

The 25 December 2026 comparison used an isolated production-mode Magento Open Source 2.4.9 installation, PHP 8.4.18, Luma, Nginx, six PHP-FPM workers, the built-in page cache and native OpenSearch. The catalog contained 2,059 sampled website SKUs, 500 active rules and 50 groups. All runs used synthetic buyers and a local load generator. The host also ran other workloads.

### Same traffic with active rules

Both versions used the same 16 RPS schedule with 24 client slots. The table uses the original archived 2.0.0 run and the final 2.0.1 build. Each state contains two 25-second windows. The raw request traces match by offset, route and audience. The timings are observations from separate runs on a shared host.

| Route | Samples per build | Old p50 ms | New p50 ms | Old p95 ms | New p95 ms | p95 change |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Product page | 192 | 26.1 | 20.3 | 32.0 | 30.0 | -6.0% |
| Category | 128 | 25.2 | 20.2 | 31.4 | 27.9 | -11.0% |
| Search results | 112 | 141.6 | 140.0 | 179.3 | 237.2 | +32.3% |
| GraphQL products | 128 | 49.3 | 23.8 | 62.0 | 32.1 | -48.3% |
| GraphQL cards | 128 | 47.5 | 43.6 | 60.0 | 74.4 | +24.0% |
| REST cart | 112 | 53.0 | 49.0 | 63.3 | 96.1 | +51.7% |
| All routes | 800 | 45.8 | 26.3 | 144.7 | 146.8 | +1.4% |

The median fell on all six routes. The largest gain was the native GraphQL products query. The aggregate p95 remained close to the earlier value. Search, REST cart and GraphQL card p95 increased. The third window was slower across all six routes. A restricted cart still recalculates totals when an item is excluded. The product page and native GraphQL cache can skip target expansion on a hit.

### Paused versus active enforcement on the final build

The relative limit is 10% for p95 on each route and across all routes. Each comparison requires zero errors and at least 100 samples per state. A comparison affected by drops or failed checks cannot establish the relative overhead. Results use unrounded times.

| Route | 16 RPS off / on ms | 16 RPS change | Gate | 32 RPS off / on ms | 32 RPS change | Gate |
| --- | ---: | ---: | --- | ---: | ---: | --- |
| Product page | 22.0 / 30.0 | +36.2% | Review | 36.4 / 146.6 | Inconclusive | Review |
| Category | 22.5 / 27.9 | +24.3% | Review | 43.5 / 265.4 | Inconclusive | Review |
| Search results | 163.0 / 237.2 | +45.5% | Review | 306.2 / 818.2 | Inconclusive | Review |
| GraphQL products | 27.1 / 32.1 | +18.4% | Review | 46.0 / 198.3 | +331.5% | Review |
| GraphQL cards | 47.0 / 74.4 | +58.3% | Review | 91.7 / 225.6 | Inconclusive | Review |
| REST cart | 48.2 / 96.1 | +99.3% | Review | 101.0 / 274.4 | +171.5% | Review |
| All routes | 136.6 / 146.8 | +7.4% | Pass | 213.1 / 360.2 | Inconclusive | Review |

| RPS | Scheduled | Dropped | Transport errors | Failed response checks | Soak p95 ms | Recovery p95 ms | Overall |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| 16 | 3408 | 0 | 0 | 0 | 142.4 | 200.7 | Review |
| 32 | 8480 | 42 | 0 | 0 | 171.1 | 141.1 | Review |

- At 16 RPS the sustained window lasted 45 seconds. Each stress step lasted 8 seconds. The measured steps were 16 RPS (0 errors), 24 RPS (0 errors), 32 RPS (0 errors), 48 RPS (0 errors). Stages above their p95 budgets include stress-4 (Search results).
- At 32 RPS the sustained window lasted 90 seconds. Each stress step lasted 10 seconds. The measured steps were 32 RPS (0 errors), 48 RPS (0 errors), 64 RPS (36 errors). Stages above their p95 budgets include pair-3-active (Search results), stress-3 (Product page, Search results).

Both runs checked the original shopper session and token after revoking and restoring a role. All 412 untimed checks passed. The supplementary 2.0.0 repeat and first optimization pass had large spikes in different windows. They are retained separately in the evidence archive. A passing intermediate result does not qualify a later build. Apply the [load test guide](LoadTesting.md) on dedicated staging with representative data and sustained traffic before choosing capacity.

### Database and policy checks

The database benchmark used one million synthetic SKU rows and 500 rules. Policy timing includes explicit target expansion, even with lazy loading. The benchmark constructs the policy factory without the shared rule cache to isolate the target index. Both paths checked 58,000 decisions. The rebuild took 0.577 seconds, a second pass rebuilt zero entries and the test dropped all 7 temporary tables.

| Operation | Samples | p50 | p95 |
| --- | ---: | ---: | ---: |
| Direct policy build | 100 | 161.840 ms | 186.133 ms |
| Indexed policy build | 100 | 4.986 ms | 5.116 ms |
| Customer conditions individually | 10 | 25.877 ms | 34.765 ms |
| Customer conditions in batches | 10 | 0.324 ms | 0.348 ms |
| In-memory policy build | 520 | 8.736 ms | 9.754 ms |
| Three collection filters | 520 | 9.418 ms | 10.704 ms |
| Mean action time in a batch | 520 | 159.607 ns | 192.896 ns |

The customer test alternated the evaluation order each round. It repeated 19 group predicates across 500 rules. Both implementations returned the same 27 matches per round. The batch path issued two customer queries. A merchant with hundreds of distinct EAV conditions should measure those separately. The in-memory scenario checked the same product and category probes as the archived benchmark. The production-mode CLI process peaked at 75.3 MiB. Magento bootstrap alone reached the same peak on this installation.

## Running the policy benchmark

Run the standalone benchmark from the module directory with PHP 8.2 or later.

```sh
php -d opcache.enable_cli=0 -d memory_limit=256M -d max_execution_time=120 Test/Performance/Policy.php
```

The script loads the module's current `Policy` and uses an in-memory `Catalog` implementation. It models one million logical product IDs, 500 rules, 50 customer groups, 128 categories and two store views. The 104 buyer and store combinations include guests, registered buyers with and without company assignments, and buyers in the same group with different roles. Rules cover allow, hide, price-only and purchase-only actions. They include overlapping targets, early exceptions, a late catalog-wide fall-through, group and store scopes, inactive rules and rules outside their activation windows.

Sparse targets contain a narrow SKU range or a wider category-style range plus a shared range that makes rules overlap. The catalog-wide rules cover the logical universe without materializing one million IDs. Each timed round builds one policy per buyer and store, calculates the three collection filters, then looks up 8,192 fixed product IDs. One quarter of those positions target the shared range. The script discards each policy before building the next one. Reported lookup time is the batch mean per action and includes updating a decision counter. Percentiles use the nearest rank across the timed samples.

The reference evaluator ranks the applicable rules independently and checks the first matching rule for each sample. Product probes cover both sides of sparse target boundaries, 1,024 dispersed IDs, and the first and last IDs in the universe. The check compares winning rule IDs, actions, storefront visibility, shopper API visibility, category visibility and filtering, and the hidden-price flag. A mismatch aborts the run.

This is a policy evaluator benchmark. Sparse target expansion happens in PHP from in-memory fixtures. Results measure that work, policy construction, collection-filter list generation and action lookups. Magento request bootstrapping, database queries and indexed target retrieval, EAV and category tree resolution, real customer and company reads, SQL and OpenSearch filter execution, rendering, API transport, and cache invalidation require measurement on the target installation. Wide product predicates or large category branches can produce much larger target sets.

## Original in-memory benchmark for 2.0.0

The 25 December 2026 run used PHP 8.4.18 on macOS arm64 with an Apple M2 and CLI OPcache disabled. Five rounds produced 520 policy builds, 520 filter batches and 4,259,840 action lookups.

| Operation | p50 | p95 |
| --- | ---: | ---: |
| Build one policy | 10.105 ms | 13.919 ms |
| Build storefront, shopper API and category filters for one policy | 10.721 ms | 14.854 ms |
| Mean time per action in an 8,192-lookup batch | 188.293 ns | 318.939 ns |

Timed rounds took 12.231 seconds. Reference validation took 15.022 seconds. Total measured time was 27.254 seconds, with 24.434 MiB of peak PHP memory in use and 26.5 MiB allocated by PHP.

The 318,656 product cases and 13,312 category cases had zero mismatches. The product cases included 170,872 allow, 9,995 purchase-only, 58,456 hide and 79,333 price-only decisions. Each buyer and store combination checked the same 3,064 product probes.

## Database-backed target index and 2.0.0 reference

From the root of a disposable Magento installation, use a database account that can create temporary tables. The script checks the supplied name against the configured database and the live connection. Version 2.0.1 creates seven temporary tables on a dedicated connection, validates the results, drops the tables and closes the connection.

```sh
PERMISSIONS_TEST_DB=permissions_test php -d memory_limit=512M app/code/KramKit/CatalogPermissions/Test/Performance/Database.php "$PWD"
```

The 25 December 2026 run used PHP 8.4.18, MySQL 8.4.8, one million ID and SKU rows, 500 rules and 50 simulated groups on one synthetic store. Each rule targeted 72 SKUs with overlapping ranges. Some included related product IDs. The test used the Magento database adapter, target resolver, rebuild service and policy factory. Database caches were left warm.

| Policy build | Samples | p50 | p95 | Verified decisions |
| --- | ---: | ---: | ---: | ---: |
| Direct lookup | 100 | 159.594 ms | 204.360 ms | 58,000 |
| Indexed lookup | 100 | 5.142 ms | 5.629 ms | 58,000 |

All checked decisions matched. The initial rebuild took 0.625 seconds. The next pass skipped all 500 current entries. PHP allocated up to 34 MiB. The run confirmed cleanup of all six tables. The scope excludes EAV, dense category trees, prices, stock, customer retrieval, search and HTTP rendering.

## Warm storefront sample for 2.0.0

A separate local test requested one guest Luma product page on the 2,059-entity Magento fixture. It alternated five active rules and the same rules disabled. Each of three rounds per state discarded four warm-up requests and timed 40 sequential HTTP requests on loopback. Each sample required status 200, a Magento cache hit and the expected presence or absence of the trade-price notice. The module remained installed throughout.

| Rule state | Requests | p50 | p95 |
| --- | ---: | ---: | ---: |
| Disabled | 120 | 15.025 ms | 17.796 ms |
| Active | 120 | 15.544 ms | 18.170 ms |

The measured p95 increase was 2.1% for this page. This is a small local sample. The concurrent application runs below use more rules, different permission states and a broader request mix. Their p95 values answer a different question from this warm single-page measurement.

## Archived concurrent runs for 2.0.0

The [load suite](LoadTesting.md) was run on 25 December 2026. An isolated production-mode Magento Open Source 2.4.9 clone ran behind Nginx with OPcache and six PHP-FPM workers. The store had 2,059 website product rows, 2,056 indexed search documents, 500 active exact-SKU rules and 50 customer groups. Guests and three synthetic accounts in group 1 exercised four buyer profiles. The host was an Apple M2 with 16 GiB of RAM. Other local projects shared its resources. No live customer traffic or payment processing was involved.

| RPS | Workers | Paired arrivals | Off drops | On drops | Off p95 ms | On p95 ms | Paired result |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 32 | 12 | 3840 | 70 | 1 | 368.1 | 177.7 | Paired comparison affected by missing or failed samples |
| 32 | 24 | 3840 | 11 | 0 | 524.1 | 478.7 | Paired comparison affected by missing or failed samples |
| 16 | 24 | 1600 | 0 | 0 | 156.7 | 144.7 | Paired target missed |

Across all timed stages, the generator scheduled 19,728 arrivals and received 19,310 HTTP responses. It recorded 0 failed response checks, 0 transport errors and 418 dropped arrivals. An additional 618 untimed checks covered sign-in context, catalog behavior, direct denials, warm-up and post-change behavior. The smoke run is excluded from these totals.

| Base RPS | Client slots | Sustained p95 ms | Sustained drops | Stress steps in RPS | Recovery p95 ms | Recovery drops | Overall |
| ---: | ---: | ---: | ---: | --- | ---: | ---: | --- |
| 32 | 12 | 279.4 | 4 | 32 (0 errors), 48 (198 errors) | 933.2 | 60 | Below target |
| 32 | 24 | 662.5 | 14 | 32 (0 errors), 48 (0 errors), 64 (60 errors) | 313.6 | 0 | Below target |
| 16 | 24 | 179.6 | 0 | 16 (0 errors), 24 (0 errors), 32 (0 errors), 48 (0 errors) | 213.7 | 0 | Below target |

For each run, the North buyer became a viewer and then a buyer again during sustained traffic. Four post-commit checks after each change confirmed the expected product page, GraphQL products, GraphQL cards and saved cart outcome with the original session and token. The client accounts for arrivals that could not be sent. These have no measured response duration. A p95 improvement in a lossy comparison is inconclusive.

### Lower-rate comparison

| Route | Samples per state | Off p95 ms | On p95 ms | Change | Target |
| --- | ---: | ---: | ---: | ---: | --- |
| Product page | 192 | 27.4 | 32.0 | 16.8% | Review |
| Category | 128 | 27.6 | 31.4 | 13.8% | Review |
| Search results | 112 | 180.3 | 179.3 | -0.5% | Pass |
| GraphQL products | 128 | 36.7 | 62.0 | 68.9% | Review |
| GraphQL cards | 128 | 61.8 | 60.0 | -3.0% | Pass |
| REST cart | 112 | 65.2 | 63.3 | -2.8% | Pass |
| All routes | 800 | 156.7 | 144.7 | -7.6% | Pass |

The 32 RPS runs use 30 seconds per paired window, 90 seconds of sustained traffic and 10 seconds per stress step and recovery. The 16 RPS run uses 25, 45 and 8 seconds, respectively. The two larger runs have different limits on in-flight requests. Worker counts refer to the load generator. Each run uses the same application build and catalogue. A dedicated environment with representative traffic is required to set production capacity.

### Interpretation and limits

The test used Magento Open Source in production mode on a local clone. Sessions, the product catalog, search prefix and application caches were isolated. Other processes shared CPU, memory and local database and search services. The paired request schedules were identical, but the machine was under variable background load. The limits on in-flight requests are client settings. A dropped arrival did not reach Magento and has no status code. Server capacity cannot be inferred from those missing requests.

The tested storefront used Luma, the built-in page cache and native OpenSearch. Magento did not provide developer cache-debug headers in this mode. The clone logged an unconfigured Braintree merchant ID during account-related activity and temporary-table memory warnings during indexing. Payment submission was outside this workload. No checkout or order was submitted. The test does not cover a production CDN, Hyvä traffic, third-party payment scripts, a million-product HTTP storefront or simultaneous database replicas.

To qualify a store, use an isolated load generator and dedicated staging infrastructure, then repeat with representative buyer traffic and merchant-approved thresholds.

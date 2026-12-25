# Integration and limits

## Decision model

Store views inherit **Enforce Active Rules** from the website and default configuration. The configuration path is `catalog/kramkit_catalogpermissions/enabled`. It defaults to on, with an empty rule table. A scoped pause bypasses the policy for that storefront. The Admin library and simulator remain available.

The runtime builds a request-local policy from active rules for the current store, group, customer and website membership. Rules are ordered by ascending priority and ID. Products use the first applicable action. Category visibility considers only **Hide Product** and **Allow** on branch or whole-catalog targets. An earlier SKU exception can make a product accessible while the branch remains hidden. Allowing a child category does not create a path through a hidden ancestor. Select the necessary ancestors separately and check the actual menu.

The target index stores one entry per active targeted rule and store view. It is shared across audience types. A version mismatch or a changed catalog generation immediately falls back to current assignments. Unsaved drafts always bypass stored targets. Native bulk attribute updates, product and category events and supported imports invalidate catalog targets. An incremental refresh skips unchanged rule versions. A catalog-wide invalidation rebuilds the affected rule snapshots together. Check large overlapping category branches against database packet limits, PHP memory and search payload size.

The default cron group refreshes missing targets and scheduled boundaries every minute. UTC start times are inclusive and end times are exclusive. Live requests evaluate time directly. For externally served static files, allow for cron latency and purge upstream copies. Run the following after direct SQL imports or changes that bypass Magento events.

```sh
php bin/magento kramkit:catalog-permissions:verify --full
```

## Company assignments and contract prices

One customer can have one company and one employee role per website. The authenticated account determines membership. Group, company, role and customer restrictions on one rule all have to match. Values within each list are alternatives. Use an earlier company-specific Allow exception and a later general Hide Product rule to restrict an assortment to approved companies. A missing or revoked membership then loses access automatically. Account creation, approval and role ownership stay with the merchant's identity system.

A separate pricing extension can inject `KramKit\CatalogPermissions\Api\BuyerContextInterface` in a storefront request. Call `forProduct($productId)` to obtain the trusted store, customer, company, role, winning action, `price_visible` and `can_buy`. Only present an offer if price visibility permits it. Apply the pricing module's own authorization, tax, currency, cache and quote rules. The interface does not provide monetary values or choose a price. For batch work use explicit customer and store IDs and resolve the group with `Catalog::groupForCustomer`. Never pass an untrusted group or company from a storefront form.

## CLI inspection

Run this command from the Magento root with a store view ID, a group ID and a real SKU.

```sh
php bin/magento store:list
php bin/magento kramkit:catalog-permissions:explain 2 0 'SAMPLE-100'
php bin/magento kramkit:catalog-permissions:explain 2 1 'SAMPLE-100' 101
php bin/magento kramkit:catalog-permissions:verify --reindex
```

The result is a JSON object. The `matches` array contains internal rule IDs, labels, priorities and actions in evaluation order. The `action` field is the first match, or `allow`. The `effective_action` also accounts for a scoped pause. An unknown store, group or SKU returns a failing status. Restrict shell access to trusted operators.

## Storefront, search and caching

The module filters Magento product and category collections before loading, counting and reading IDs. Product and category page checks apply to rewritten and direct catalog URLs. The native OpenSearch mapper receives an ID filter before it calculates result totals, pagination and aggregations. Inclusion lists are used for a private catalog with public exceptions. These changes do not rewrite the shared search index.

The standard price renderer, price-related detail blocks, Open Graph markup and applicable price attributes honor hidden prices. The native price facet and price sort are omitted when price restrictions apply. The module sets Magento's price display flag for consumers such as KramKit search suggestions. Recent-product widgets backed by browser storage are suppressed in restricted contexts. Existing third-party browser data is outside Magento's server cache.

Built-in storefront page keys, block entries and GraphQL resolver entries vary by store, verified group, applicable rule revisions, company membership and cache generation. When Magento marks a successful GraphQL GET as cacheable, the built-in page cache also varies by verified user type and customer ID, request URI, store and requested currency. The group is resolved before the cache lookup. Bearer tokens and client cache IDs do not establish a permission context. Requests with bodies, non-GET requests, unresolved authorization headers and administrative contexts bypass the protected page cache. Responses with GraphQL errors cannot populate it. Protected responses still leave Magento with `Cache-Control: no-store`.

The application cache stores active rule definitions per store and group for at most one hour. The rule transaction replaces the revision in the scope-zero state row. A missing revision, open transaction or cache failure falls back to database reads. The cache contains no final buyer decisions. The next request evaluates customer conditions, company membership and the current UTC minute. For each buyer, identical attribute conditions share one evaluation. One SQL query evaluates up to 16 distinct condition trees. The policy resolves product and category assignments on demand and skips targets already covered by a higher-priority catalog rule. The target index fetches matching rule IDs in a batch and checks versions before use. Update rules through the repository or supported import paths. After a direct database restore, clear caches and run a full rebuild.

Scoped writes rotate store keys. Global or configured Varnish changes request broader purges. Live edits queue a refresh in the rule transaction. A failed sitemap preflight rolls the edit back. A failed post-commit refresh remains pending for the next scheduled run or the verify command with `--reindex`. Check Admin history before retrying an edit.

The native OpenSearch and optional ElasticSuite mappers apply permission filters to queries before aggregation. The optional Hyvä Checkout order service checks the current quote before handing it to a payment service. The native submit and place checks remain active. Use exact targeting for a single option and linked targeting for a private product family. Verify price ranges from custom parent price providers independently.

For an external reverse proxy, CDN or headless cache, verify that a restricted response cannot be reused by another group. Use a trusted audience key or bypass shared caching for protected requests. Purge old entries on activation, login, group changes and policy updates. The PHP checks cannot change a response served upstream before Magento runs.

## Private storefront and reverse proxies

The **Require sign-in on storefront pages** template blocks guest catalog access and redirects guest storefront page requests to sign-in. Login, registration, recovery and session bootstrap routes stay reachable. The redirect excludes POSTs. Shopper catalog and purchase checks run separately. This template does not turn Magento into a private network. Protect arbitrary media, custom endpoints, forms and uploaded files at their respective origins.

For stores with active rules the module marks storefront responses as non-cacheable for shared proxies. Magento can still serve a built-in page hit for an eligible audience. Honor the origin cache headers, purge pre-existing copies before activation, and test both cold and warm traffic. Never force cache storage of these responses at a CDN.

On a dedicated host for a single store view, verify that requests without cookies use the same Magento context when looking up and saving a page. The [load test guide](LoadTesting.md) includes a check for guest product and category entries. A host that supports store switching must retain that behavior. Verify each view, currency and buyer group independently.

## API and purchase boundaries

Shopper reads use the authenticated customer account or guest group 0. The module does not accept a customer-group override in the request. Magento's native ACL still controls each service. Authorized Admin and integration catalog requests keep their existing access. Automated order code that calls the protected Magento quote and order services is checked against the buyer attached to the transaction.

- The native GraphQL product search, category collection and URL resolvers apply catalog visibility. A price-protected product is omitted from shopper catalog APIs because the GraphQL product price range is non-nullable. The same conservative policy applies to REST product repositories and render information.
- A purchase-only restriction keeps product prices visible. A headless app can still receive normal stock information. Displaying salable stock does not guarantee permission to purchase. Handle cart mutation errors and check the returned cart.
- Quote additions, cart item persistence, quote submission and order placement use the current buyer's group. Product and component lines are checked. The module never creates a price, reservation or inventory adjustment.
- If a previously saved line becomes hidden or price-protected, the shopper cart load omits the line and refreshes totals when affected. A subsequent cart save can remove unavailable lines. A purchase-only restriction leaves the item visible but blocks submission. Review a changed cart before attempting checkout again.

### Reading a saved cart after a permission change

The REST item view at `GET /V1/carts/mine` can use a smaller calculation when a restricted line disappears. The remaining lines must be simple, physical products in an unaddressed cart with one currency, no selected shipping or payment method, no adjustments and no custom prices. Any active cart price rule, configured tax rule or enabled fixed product tax switches the read back to the full process. The checks include saved rows omitted by Magento's initial product filter.

For eligible reads Magento's quantity, subtotal and grand total collectors operate on the remaining lines. The read leaves the totals flag unset. It never saves the quote or stores totals between requests. For other affected reads the native totals pipeline still runs. Repeated lookups of missing default addresses are reused only for the same customer during a single REST item-view calculation. Existing addresses are always read from Magento.

Use `GET /V1/carts/mine/totals` for the financial breakdown. This endpoint, writes, GraphQL and checkout retain their regular calculation paths. A missing option on a saved configurable or bundle can remove the whole parent. A changed quote still requires review before submission.

An extension that adds fields exclusively during full totals collection may omit optional fields on an eligible item read, such as a zero payment fee or an empty list of discounts. Test custom fees, automatic gifts, external tax providers and other collectors separately. If a storefront requires those callbacks on every changed cart, set this argument in the integration module's `etc/webapi_rest/di.xml` and rebuild dependency injection.

```xml
<type name="KramKit\CatalogPermissions\Model\Api\CartSummary">
    <arguments>
        <argument name="enabled" xsi:type="boolean">false</argument>
    </arguments>
</type>
```

## Boundaries for deployment

The target is Magento Open Source. Company membership mapping does not provision companies or maintain price lists. Adobe Commerce Shared Catalog, SaaS Live Search, other search adapters, external feeds, sitemaps, previously generated static files, custom API resolvers, third-party price widgets and headless rendering require separate checks. Existing order history and documents remain unchanged. Audit any extension that reads SQL directly, renders raw product data, exports offers, or bypasses Magento quote and order services.

Price hiding controls the supported display and purchase paths. It does not remove prices from the database, secure media URLs, revoke prior downloads or guarantee that prices cannot be inferred from related products or external data. Test custom product types, option renderers, related-item links and tax displays against the actual installation.

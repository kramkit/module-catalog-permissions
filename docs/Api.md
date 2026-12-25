# Catalog permissions API

## Storefront GraphQL cards

Use the standard Magento `/graphql` endpoint with the storefront's `Store` header and, for a signed-in shopper, the customer's Magento bearer token.

```graphql
query ProductCards($skus: [String!]!) {
  catalogPermissionProducts(skus: $skus) {
    sku
    name
    description
    image_url
    url
    action
    price_visible
    purchase_allowed
    cta
    cta_path
  }
}
```

For example, pass `{"skus":["PUBLIC-101","TRADE-102"]}`. A request accepts 1 to 50 exact SKUs. Duplicate SKUs are returned once, in the order first requested. The result omits unknown SKUs, hidden products, disabled products, products outside the current website, and products set to **Not Visible Individually**. Product name, description and image come from the selected store view. A product with action `PRICE` retains its card with `description: null`, `price_visible: false` and `purchase_allowed: false`. Treat names and descriptions as text.

`CART` keeps price visibility and blocks purchase under the catalog policy. With `ALLOW`, Magento still validates stock, options, quantity and cart state. Use Magento's standard `products` query for pricing when the buyer is allowed to see it. The card contains no monetary values, option data, raw attributes, internal rule IDs or buyer identifiers. Use the `cta` value to choose a storefront action. For `QUOTE`, `WHOLESALE` and `CUSTOM`, resolve `cta_path` against the current store's base URL.

For a permission check, select only the fields the client uses. The following query skips product descriptions, images and URL lookups. The resolver uses the schema field names even when the client uses aliases or fragments.

```graphql
query PurchaseOptions($skus: [String!]!) {
  catalogPermissionProducts(skus: $skus) {
    sku
    action
    price_visible
    purchase_allowed
  }
}
```

When a selection includes `url`, the module looks up direct product paths for the store in a batch. The Magento product URL model still builds the final links. If you have a custom URL provider, compare batched and individual URLs for your store after installation.

Magento marks this query uncached. Configure any external CDN or headless cache to avoid sharing results across buyers or store views.

## Administrative REST

Use an authenticated Magento administrator or integration with **Manage Catalog Permissions**. All routes use `KramKit_CatalogPermissions::manage`. Use HTTPS and Magento's configured authentication for the integration. In the paths below, prepend `/rest/<store-code>/V1/kramkit/catalog-permissions`. Rule and membership administration uses the supplied IDs across the installation.

| Method | Suffix | Behavior |
| --- | --- | --- |
| GET | `/rules?page=1&pageSize=100` | List by ascending priority and rule ID. Page size supports 1 to 500. |
| GET | `/rules/{ruleId}` | Read the complete rule and its edit version. |
| POST | `/rules` | Create or replace the rule from the `rule` object. To edit, include `rule_id` and the current `version`. |
| DELETE | `/rules/{ruleId}?version=3` | Remove the version read by the caller. Reload if another editor already changed it. |
| POST | `/sync` | Synchronize 1 to 500 rules using the `rules` array and each rule's `external_id`. |
| GET | `/csv` | Export the rule library in a JSON-encoded CSV string. |
| POST | `/csv` | Import a JSON object with the CSV string in `csv`. Returns the number of accepted rule records. |
| GET | `/memberships` | List website-scoped customer company and role assignments. |
| PUT | `/memberships` | Assign the company and role using the `membership` object. |
| DELETE | `/memberships/{websiteId}/{customerId}` | Remove the website/customer mapping. |

Use this shape to assign a buyer to a company and role on a website.

```json
{
  "membership": {
    "website_id": 1,
    "customer_id": 42,
    "company": "north-distribution",
    "role": "buyer"
  }
}
```

Company and role codes contain up to 64 letters, digits, dots, underscores or hyphens. Existing Magento customer and website IDs are required. Use the same codes when defining rule scopes.

### ERP and PIM synchronization

Send your source's desired definitions with stable external IDs, such as a PIM namespace and an immutable source key. External references are matched case-insensitively. Each record is a full rule definition. Empty audience lists cover all buyers for that scope. Use `group_ids: [0]` to target guests. An omitted status creates a draft definition.

```json
{
  "rules": [
    {
      "external_id": "pim:catalog-visibility-102",
      "name": "Trade product awaiting public pricing",
      "status": "draft",
      "priority": 50,
      "store_ids": [1],
      "group_ids": [0],
      "target": "skus",
      "skus": ["TRADE-102"],
      "variants": "exact",
      "action": "price",
      "cta": "login"
    }
  ]
}
```

Synchronization commits the batch together. Replaying the same definitions reuses their rule IDs and edit versions. A batch applies the records present. To retire an external rule through sync, send its full definition with `status: "disabled"`. Serialize writes to the same key in the source system. If an overlapping write conflicts, re-read the rule and retry the current desired definition. Send the latest approved snapshot when recovering interrupted deliveries.

Optional fields include `customer_ids`, `companies`, `roles`, `category_ids`, `starts_at`, `ends_at`, `message`, `path`, `conditions` and `customer_conditions`. Use UTC `YYYY-MM-DD HH:mm` timestamps with an inclusive start and exclusive end. The following example sends a condition tree as a JSON string.

```json
{
  "conditions": "{\"join\":\"all\",\"items\":[{\"field\":\"product.type_id\",\"op\":\"eq\",\"value\":\"simple\"}]}"
}
```

Rule status choices are `draft`, `active` and `disabled`. Targets are `all`, `categories` and `skus`. Actions are `allow`, `hide`, `price` and `cart`. Variant modes are `linked` and `exact`. Calls to action support `default`, `login`, `quote`, `wholesale`, `custom` and `private`. For `quote`, `wholesale` and `custom`, set `path` to an existing store-relative destination such as `trade/request-quote`. The destination supplies the form or workflow. Private storefront mode requires `target=all`, `action=hide`, priority 0, group IDs [0] and no additional criteria. Review equal-priority rules before activation.

## CSV import, export and migration

Native CSV uses UTF-8, comma delimiters and standard double-quote escaping. Import up to 500 rows and 16 MiB per file. Begin with an export to get all supported column headers. The `name`, `target` and `action` columns are required. For list cells, write JSON arrays such as `[0,2]` or `["TRADE-102"]`. Optional condition cells contain JSON objects. Native exports escape spreadsheet formula prefixes with a leading apostrophe, and native import reverses that encoding.

An externally keyed export contains the external ID for portable upserts. Verify that store, customer, group and category IDs refer to the intended records on the destination before importing. A rule without an external ID exports its local ID and edit version for re-import on the same installation. For cross-installation copies, assign a unique external ID and clear the local ID and version. Active definitions take effect after a successful import.

For a legacy file, an integration can use the PHP `KramKit\CatalogPermissions\Model\Transfer::convertLegacyCsv()` helper. Pass CSV text, a map from native names to input headers and any fixed values. This example assumes `Source SKU List` already contains JSON list values.

```php
$nativeCsv = $transfer->convertLegacyCsv(
    $legacyCsv,
    [
        'external_id' => 'Source Reference',
        'name' => 'Policy Title',
        'skus' => 'Source SKU List',
    ],
    ['target' => 'skus', 'action' => 'price']
);
```

The helper produces draft rows for review. Supply unique source references for new rules. Map source group, store and category IDs to destination IDs before import and translate source actions into the native action codes. Import the reviewed CSV, preview the drafts for the intended audiences, and activate the approved rules.

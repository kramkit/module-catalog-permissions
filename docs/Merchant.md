# Merchant guide

## Assign access to the team

In **System → Permissions → User Roles**, grant **View Catalog Permissions** to reviewers and **Manage Catalog Permissions** to editors. The separate **Configure Catalog Permissions** resource controls the configuration section. Review effective permissions after role inheritance and sign in again to test the role. Viewing a rule and checking a live scenario do not require permission to save changes.

## Build a rule

Open **Catalog → Catalog Permissions**. The library lists rules in execution order. Each row shows the audience, the first few target values, status and action. Use **Add New Rule** for a blank draft or **Copy as Draft** to experiment without changing the original.

| Field | Meaning |
| --- | --- |
| Rule name | An internal label of up to 150 characters. Use the purpose and audience. |
| Status | Draft and Disabled are ignored during shopping. Active takes effect after saving. |
| Priority | Lowest number wins, from 0 to 99999. The lower saved rule ID wins a tie. |
| Store views | An empty selection applies to all store views, including future views. Select every intended view of a website. |
| Customer groups | An empty selection applies to everyone. Guest group 0 must be selected explicitly for guests alone. |
| Products | Target the entire catalog, a category branch or a list of SKUs. |
| Action | Choose one complete outcome. A later rule cannot add another restriction to the same product. |

For category targets, choose a named path and click **Add Category**. Review the comma-separated IDs. The picker shows up to 500 paths using default catalog names. You can enter other category IDs directly. A category rule includes products assigned to any selected category or descendant, even when a product is also assigned to a public category. Category assignment is independent of the path the buyer used to arrive at a product.

For SKU targets, enter one existing SKU per line. Use the catalog spelling and case. Each field accepts up to 5,000 entries. Rules store SKUs, so update them as part of a SKU rename. Review targets again after category moves, deletion, imports or changes to product relationships.

In linked mode, product targets include directly linked parents and children in Magento's catalog relation table. A rule targeting one variant can affect its parent. Targeting a parent can affect every directly linked option. This expansion also applies to **Allow**. Test the parent and its other options before activating an exception.

## Compare a draft

Enter a SKU, store view and customer group in the editor. **Compare Rules** runs the saved policy and the proposed rule side by side. An existing rule replaces the same ID for the comparison. A new rule comes after saved rules with the same priority. No customer record or live cart is required. A preview does not persist edits.

**Preview Current Rules** evaluates only saved active rules. A disabled store view reports that enforcement is paused. The trace still explains which rule would win after activation. The result describes permission only. Confirm stock, website assignment, visibility, price and tax on the actual store.

If another editor changed the rule, saving or deleting an older version fails. Reopen the saved version and reconcile your changes. Deletion retires the ID. Restore a deleted revision from History as a new draft. Prefer **Disabled** when you may need the definition again.

## Three setups to try

### Reserve a branch for wholesalers

Create an **Allow** rule at priority 10 for the Wholesale group and a specific category. Then add **Hide Product** at priority 20 for the same category and all groups. Future customer groups inherit the restriction. Test a descendant and a product that also appears in a second category. Check the menu, a bookmarked URL and the next search page.

### Publish descriptions without guest prices

Start from the guest prices template. Limit the store views and leave the target at **All Products**. Add an earlier SKU-specific **Allow** rule for public samples if needed. Guests see a login link. A signed-in buyer who also matches a price rule sees an account notice. Standard shopper REST and GraphQL catalog reads omit price-protected products. Use the dedicated GraphQL cards for a headless sign-in experience.

### Put ordering on hold

Choose **Block Purchase**, enter the affected SKUs and select the groups that cannot order. The price remains visible. Check a direct cart request and a cart that existed before the change. This action leaves Magento inventory and normal price calculations intact.

## Safe rollout and recovery

Start with one store view. Alternate between separate guest and signed-in sessions to test the cache. Check the search suggestions, product page source, filters, cart, API and actual checkout path. Inspect related products and custom widgets. Disable the specific rule to roll it back. If a whole scope needs to be paused, use its configuration switch, clear caches and retest. The native catalog becomes available wherever no other control restricts it.

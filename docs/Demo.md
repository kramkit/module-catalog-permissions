# Storefront demo and pilot checklist

## Try the demo on an isolated store

Use a staging store with en_US, a working search index, two visible simple products, and three synthetic customers in the same group. Keep email, external exports and payment providers disconnected. Install the module and keep enforcement enabled. Start with no active rules. Replace the example IDs and SKU throughout this guide with values from the staging store.

1. In **Catalog → Catalog Permissions → Company Memberships**, assign customers 101, 102 and 103 on website 1. Use North / buyer, South / buyer and North / viewer respectively.
2. Import the CSV below. All three rows start as drafts. Store view 1 and website 1 are separate settings. Check that the store view belongs to the selected website.
3. Compare each rule using a guest and the three customer IDs. For a complete demonstration activate the price restriction first, the purchase hold second and the exception last. Confirm each change in **History**.
4. Use an independent browser profile for each buyer. Visit the same product URL, repeat with a warm cache, search for the product and try to add it to a cart. Repeat for an unrelated SKU.
5. Create four saved tests using the table below. Change the first buyer's role to viewer. The saved buyer test must fail and a previously saved line must no longer be orderable. Restore the role and rerun the checks.
6. Review **Compare Catalog Impact** before widening the exception. Restore the last verified revision from **History**. Remove the synthetic data or dispose of the test environment after the exercise.

```csv
external_id,name,status,priority,store_ids,group_ids,companies,roles,target,skus,variants,action,cta
demo-login,Trade sign-in,draft,10,[1],[0],,,skus,"[""SAMPLE-100""]",exact,price,login
demo-contract,North buyers,draft,20,[1],,"[""North""]","[""buyer""]",skus,"[""SAMPLE-100""]",exact,allow,default
demo-hold,Contract purchase hold,draft,30,[1],,,,"skus","[""SAMPLE-100""]",exact,cart,default
```

| Buyer | Product | Price | Purchase | Saved result |
| --- | --- | --- | --- | --- |
| Guest | Visible | Sign-in link | Blocked | price |
| North buyer | Visible | Magento price | Normal native checks | allow |
| South buyer | Visible | Magento price | Blocked | cart |
| North viewer | Visible | Magento price | Blocked | cart |

Use the authenticated GraphQL product card query to check the same outcomes. The standard product query omits the guest offer. Admin rule changes are auditable and the demo does not require a real transaction.

## Public demonstration

Use an isolated hostname and database with synthetic content, dedicated search aliases and separate session storage. Disable actual checkout providers, outbound integrations and email. Grant visitors only the minimum demonstration permissions. Use read-only access for a shared instance or disposable per-visitor instances for edits. Never expose a production Admin account, customer list or API token. Reset writable demos from a verified baseline. Test guest and buyer isolation before opening access.

## Pilot acceptance

Record the store's Magento, PHP, theme, search, reverse proxy, identity and checkout versions. Obtain the merchant's approved test SKUs, roles, expected outcomes and rollout window. Capture baseline page, search and cart p95, cache hits and index time on the same data and hardware. Test direct URLs, redirects, linked products, facets, mobile and desktop rendering, saved carts, order checks, scheduled changes and exports. Verify a guest after a buyer, two companies in the same group, imports and a role revocation. Run the saved checks after each deployment.

Require zero incorrect access decisions in the agreed test matrix. Investigate p95 overhead above 10 percent, stale public URLs, unavailable payment or search adapters and inconsistent pricing before rollout. Prepare a known-good rule export and test recovery on staging. Pausing enforcement can make private items public.

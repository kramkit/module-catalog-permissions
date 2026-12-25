# Public catalog output

Public catalog generators use the guest policy for the store view being exported. The policy is independent of the account that starts a run, and a feed's access token does not change the catalog policy.

| Channel | Hide Product | Hide Price | Disable Purchase |
| --- | --- | --- | --- |
| Magento XML and SEO Suite XML and HTML sitemaps | Omit the product URL | Keep the product URL | Keep the product URL |
| KramKit Product Feed | Omit the offer | Omit the offer | Omit the offer |
| SEO Suite structured product data | Omit product markup | Omit product markup | Keep product details without offers |
| SEO Suite LLMS documents | Omit the product | Omit the product | Keep public product details |

Sitemaps and LLMS documents omit hidden categories. A product feed variant is eligible only when both the variant and its selected parent allow purchase. SEO Suite excludes protected configurable variants from structured data and aggregates only the remaining offers.

## Refreshing published output

Active rule changes remove Magento's registered sitemap files and SEO Suite's rich sitemap files for affected store views, including their generated parts. Rebuild native and rich sitemaps through their existing schedules or generation controls. A previously published feed becomes unavailable when its guest policy changes. Generate a new feed using the same profile to restore its current fetch URL. If a profile has no eligible offers, fix the profile or its policy and generate again. LLMS documents become unavailable when their policy changes and resume after SEO Suite publishes a new snapshot.

When upgrading a store with existing active rules, verify that old sitemap parts are unavailable and generate fresh sitemap files before restoring any external sitemap cache. Purge copies held by a CDN, proxy or external publishing service. Previously downloaded copies and independently hosted exports are outside Magento's publication controls.

This integration covers Magento's registered sitemap generators, KramKit Product Feed and SEO Suite. Verify custom exporters, externally authored files and manually embedded product data before exposing them. The structured data integration requires the accompanying SEO Suite code with public catalog hooks.

## Verification

Build each installed output in an unrestricted store view and in a restricted one. Include a guest-hidden category, a hidden product, a price-protected product, a purchase-disabled product and a configurable variant with a restricted parent. Check exact product URLs, feed offers, structured markup, text and manifest responses. Change an active restriction, request the previous publication URLs, then rebuild and request them again. Repeat the fresh checks while signed in as a buyer with broader access.

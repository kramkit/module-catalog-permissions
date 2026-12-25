# Catalog Permissions Admin guide

Open **Catalog → Catalog Permissions** to view the rule list. **View Catalog Permissions** grants access to saved rule details and group-level simulation. **Manage Catalog Permissions** grants editing, draft previews, customer-specific simulations, company memberships, saved tests, history and CSV transfer. The module's store-view enablement has its own configuration permission.

## Create or update a rule

1. Choose **Add New Rule** or start with **Rule Templates**. Templates open an unsaved draft. Edit an existing rule to update it, or choose **Copy as Draft** to create a separate rule with its own external ID.
2. Select the store views and customer groups. Empty selections include all store views or all groups. For a narrower audience, enter customer IDs, company codes, or company role codes. Every populated field must match, and any listed value in that field can match. Company and role codes come from the customer's membership on that website.
3. Select **All Products**, **Categories**, or **Product SKUs**. Category targets include descendant categories. Enter one SKU per line. **Cover matched products and linked products** includes linked items. **Cover directly matched products only** lets you target a specific variant SKU.
4. To refine the target or audience, use **Advanced Conditions**. Use **All conditions (AND)** when each condition must match, or **Any condition (OR)** when one match suffices. Add a group for nested logic. Product and customer trees apply together with the other selections. Use Magento option IDs for select values and commas for lists. A blank tree leaves that condition filter open. A tree accepts 64 entries including nested groups, with five subgroup levels.
5. Choose **Hide Product**, **Hide Price and Block Purchase**, **Block Purchase**, or **Allow**. The first matching active rule wins. Rules run by ascending priority, then ascending rule ID. A blanket Hide Product rule also hides the category catalog when its target is all products and it has no product conditions.
6. Add a plain-text storefront notice, if needed. A visible restricted product can offer a sign-in, quote, wholesale or custom link. Use a store-relative path such as `request-quote` for quote, wholesale and custom links.
7. Enter UTC dates for scheduling. Start is inclusive, and end is exclusive. An empty start or end leaves that end of the schedule open. Only rules with **Active** status can apply.
8. Run **Compare Rules** or **Compare Catalog Impact** before saving. Set the rule's status and save when ready. If another administrator saves a new version first, reload the rule before reapplying your changes.

**Private catalog for signed-in customers** starts with an all-products Hide Product rule for the guest group. Review the target store views and precedence before activating it. Other earlier matching rules can take priority. Test both guest and signed-in outcomes in the Simulator.

**Require sign-in on storefront pages** also redirects anonymous storefront page visits to the sign-in form. This template requires Guests only, all products, Hide Product, priority zero and no extra buyer or product conditions. The page gate allows account, session, captcha and store-switch routes. It leaves POST callbacks and other application areas to their own authorization. Product restrictions still apply to shopper APIs and purchase services. Test custom login routes before activation. This does not make arbitrary CMS APIs, media or downloadable files private.

## Preview and test rules

**Simulator** accepts a product SKU, store view and customer group. Add a customer ID for buyer-specific rules. Use the customer's current group. **Compare Store Views and Groups** shows group-level outcomes across store views for the SKU.

The rule editor compares current rules with the unsaved rule active. **Compare Catalog Impact** inspects the selected store view's website products, counts outcome changes and affected active carts, and shows sample SKU changes. Without a customer ID the affected cart count estimates changes for the selected group using its generic policy. Choose a specific customer for company and role comparisons. A conflicting match has a different outcome from the draft for the same SKU and audience. A draft is shadowed when it matches products but wins on none of them. When the module is paused for a store view, the impact figures show how the policies would compare if enabled.

In **Test Cases**, save a store view, customer group, SKU and expected outcome. Add a customer ID for a specific buyer. **Run Saved Test Cases** evaluates them against the current rules and reports the actual outcome and pass or fail. **Allow** also covers the absence of a matching restriction.

## Manage memberships, history and transfers

- **Company Memberships** stores one company code and role code per customer and website. Enter the Magento customer ID. Codes accept up to 64 letters, digits, dots, underscores and hyphens. Saving a membership for the same customer and website replaces its codes.
- Select rules in the list and use **Change Selected Rules To** for a bulk status change. The update checks the versions shown in your current list.
- **History** shows recent rule revisions, their actor and the recorded time in UTC. Restoring a revision of an existing rule creates a new version with the revision's settings and status. Restoring a deleted rule creates a new draft. Review restored rules before activation.
- **Export CSV** produces the native UTF-8 format. Use it for the import column names and the JSON list and condition formats. Import accepts up to 500 rows and 16 MB. To match a rule by a stable reference, enter an **External ID**. To update using a local rule ID, include its edit version. New rules require an external ID. The import applies the status supplied in each row, so set new or unfamiliar rules to `draft` before uploading.

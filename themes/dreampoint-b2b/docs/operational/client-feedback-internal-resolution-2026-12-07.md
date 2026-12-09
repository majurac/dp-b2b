# DreamPoint B2B - Client Feedback: Internal Resolution and Response Preparation - 2026-12-07

**Status:** ANALYSIS AND DOCUMENTATION ONLY / DRAFT CLIENT RESPONSE PREPARED (NOT SENT) / AWAITING OWNER REVIEW. No implementation, build, database mutation, configuration change, account/bucket action, ERP/APROS request, e-mail or Git action was performed. Nothing here is an authorization or an approved estimate. Proposed business interpretations are NOT confirmed decisions.
**Builds on:** `client-feedback-intake-2026-12-07.md` (not repeated). **Confidentiality:** no customer names, partner codes, OIB values or per-customer product lists. The per-customer mapping detail stays in the local scratchpad of the analysis session only (not in the repository).
**Owner communication principle:** see memory `feedback_minimize_external_communication` (durable owner instruction, recorded once there).

Evidence classes: A VERIFIED, B INTERNALLY RESOLVABLE, C PROPOSED INTERPRETATION, D CLIENT DECISION REQUIRED, E APROS CONFIRMATION REQUIRED, F ALREADY ASKED / AWAITING, G DEFERRED / NOT LAUNCH-REQUIRED.

## 0. Baseline (verified read-only)
HEAD `436a3288...`, branch master, no stash, 19 uncommitted paths (the 13 Quick Order 1.0.42 files, 4 docs from the intake/QO checkpoint, plus 2 `docs` edits). All 13 Quick Order implementation files re-hashed (SHA-256, first 16 hex): every one matches the fingerprints in `quick-order-variable-dropdown-redesign-2026-12-07.md`. Nothing was modified, rebuilt, staged, stashed or discarded. A5, ERP selective integration: CLOSED. X4 inactive; both ERP export gates OFF.

## 1. Topic 1 - CUSTOM OFFER

### 1.1 What the workbook text really is (A)
7 customers carry 5 DISTINCT texts (two pairs are identical). Structure is regular enough to parse: `LINE - all visible` entries (ACTIVE LINE, SCREEN, Accessorize) plus clauses of the form `<line> <model group> model - <colour list>`. **A colour list applies to a GROUP of models** (e.g. one list for the three sun models), not per model. One customer is model-level only ("only Journey, all colours"). "Winter capsule" is expressed as models SPEED / GLACIER / CLIFF with colours.

### 1.2 Catalogue mapping (read-only staging inspection; A, automated and preliminary)
Source: staging, IZIPIZI = 72 published parents, 655 variations; every variation carries `attribute_pa_boja` (colour); 629 also carry `pa_model`, `pa_dob`, `pa_dioptrija`. Model letters map exactly to product titles (`#C/#D/#E SUN`, `... SUN Polarized`, `... READING`, `#L/#H/#M SUN`, `#ROAD SUN`, `#JOURNEY`, `#SPEED CAT 1/3`, `#GLACIER` x4, child `#c/#d/#e CHILD <age band>`). Lines map to categories 807-816 (ACTIVE LINE = 809, SCREEN = 808, Accessorize = 812; matrix already approved).

| Class (colour entries over the 5 distinct texts, ~129) | Share |
|---|---|
| Exact: colour exists on the target model group | ~74% |
| Reliably resolved by spelling normalisation (case, one-letter variants) | ~2% |
| Colour exists in the catalogue but NOT on the named model(s) | ~8% (incl. the capsule colours, see below) |
| Unresolved / ambiguous (child-edition colour names, a few unknown names, parse artefacts) | ~16% |

Specific findings: (1) **CLIFF** has a `pa_model` term but 0 products -> NOT FOUND. (2) The capsule colours exist as colour terms but are attached to no SPEED/GLACIER product (count 0) -> the "Winter capsule" is not (yet) represented in the catalogue; it is definable only as the models SPEED/GLACIER/CLIFF. (3) Colour is a global attribute on every variation, so a colour-level rule can be evaluated deterministically for all dioptre/size variations of that colour. (4) "Reading" has both `#D READING` and `#D SUN READING` parents; the text says "READING - #D, #E" and must be read as the `... READING` products (C: proposed). (5) The `*Commission` marker: appears in the earlier 2026-11-09 workbook too (5 times, a column of the sales sheet), has no legend anywhere in project docs, APROS documentation or code, and has no demonstrated effect on B2B behaviour. Classification: see 15.1.

**Conclusion (SUPERSEDED by section 15.1 - the mapping is NOT classified as fully resolved).** See 15.1 for the corrected, artifact-free numbers and the final unresolved list.

### 1.3 Existing A14 architecture and minimum extension (A, code read)
- `wp_dp_product_access` PK `(user_id, product_id)`; `access` allow/deny; one row = a PARENT product. Variation = its parent (`class-access-guard.php`, `is_scoped_product_visible`; SQL in `class-query-filter.php` uses `CASE post_type = 'product_variation' THEN post_parent`). The admin screen accepts parents only.
- All server enforcement already funnels through ONE contract: filter `dp_b2b_product_accessible( bool, parent_id, user_id )` (REST guard, Quick Order `/cart/sync`, import validator, cart add validation in `inc/pending-checkout-guard.php`, Store API quantity guard). Consequence: a variation-level layer can be added as a second predicate beside it rather than a parallel engine.
- Surfaces that inherit parent-level checks and need NO new code for parent allow: catalog/search SQL, direct URL, REST product items, brand-term restriction.
- Surfaces that genuinely need a variation/colour predicate: (a) parent listing/search (a parent must be visible when at least one allowed colour exists; today `INNER JOIN` on the parent id); (b) native variation payload (`woocommerce_available_variation` / variation visibility) so hidden colours are not selectable; (c) REST/Store API variation queries (`restrict_variation_parents`); (d) Quick Order variation payload (`class-product-query.php`) - the paused 1.0.42 dropdown must not offer hidden colours; (e) cart-sync, import validator, add-to-cart validation, quantity guard, checkout re-validation must test the variation id; (f) parent price range / `_price` min-max and `get_variation_prices` hash must not leak hidden-colour prices (parent range is the main residual leak; usually equal prices); (g) visibility caches keyed per user/bucket version (key must change when rules change); (h) admin UI (parent + colour multi-select, copy a set to several parents); (i) stock: variation stock of hidden colours must not be exposed.
- **Recommended minimum design (B, not decided):** keep parent rows as they are; add a rule store `(user_id, parent_id, taxonomy=pa_boja, term_id)` meaning "only these colours of this parent". Parent row with no colour rows = all colours (today's behaviour). New colours/new models are never granted automatically (matches the client's "approved separately" answer; a new dioptre/size of an APPROVED colour is covered automatically - that is deliberate and the only interpretation that avoids re-listing every variation). Explicit per-variation grants are NOT needed by the supplied data.
- Compatibility with paused Quick Order 1.0.42: unaffected as long as the dropdown consumes a server-filtered variation payload; the filtering would be added later in `class-product-query.php` / validator (counted below). Quick Order can be deployed first: unassigned CUSTOM OFFER customers have NO access (fail-closed), so there is no exposure while the extension is pending. The seven customers must NOT be given parent-level allow rows as a stop-gap (over-grants colours).

### 1.4 Estimate (PROVISIONAL, UNAPPROVED; replaces the 5 h figure)
Engine extension (rule store, predicate, listing SQL, variation payloads, guards, cache keys) 10 h; admin UI 4 h; Quick Order payload/sync/import compatibility 3 h (in the QO plugin, after 1.0.42 acceptance); catalogue mapping + configuration of the 7 customers (5 distinct sets) 3 h; QA incl. restricted-user matrix (listing, search, PDP, variation select, QO, cart, checkout, REST) and regression 4 h; docs/deploy 2 h = **26 h** (realistic range 22-30). Not approved. Detailed customer assignment happens only after the engine exists.

### 1.5 External need
Client: one confirmation that colours/variations of an approved colour are covered and that new colours/new models/capsule colours are approved separately (already their answer; stated back, no new decision), plus a short yes/no list of unresolved colour names AFTER we prepare it. APROS: none.

## 2. Topic 2 - Display stand documentation (E14)
Known (A): client prefers Option 1 (one signed document, per-partner stand list in the B2B profile, APROS association, admin edits, partner confirmation), explicitly NOT required for phase 1. Existing resources: My Account exists (no document list, no acknowledgement flow); no document-management or stand data in the known API reference (`partnerList` fields only); the bundle plugin's stand model is a separate concern (`display-stand-use-case-analysis.md`); the declaration template exists. Resolved internally (B/G): nothing to build now; no APROS endpoint assumed. Dependency that will matter when scheduled (E): whether APROS exposes assigned stands per partner. Do not ask now. Estimate: none.

## 3. Topic 3 - Reservation duration
Verified (A, `a5-reserved-stock-pro-verification-2026-12-01.md`): one fixed window starting at the first reservation; further adds/removals/page loads do not extend it; at expiry all rows expire together, stock returns to other customers, expired lines are removed from the cart (next non-AJAX request / Quick Cart reconciliation), the customer sees "reservation expired"; no automatic new window and no cart recovery; a new window starts only with the next add; during checkout expiry the checkout fails; the 10-minute warning exists. Length is the RSP setting `reserved_stock_pro_in_cart_minutes` (currently 60); our countdown code reads it, so a longer fixed window is a configuration change (about 1 h incl. a short check), no architecture change. The "restart on every new product" default was rejected by the owner (stock could be held indefinitely).
Recommendation (C): keep a fixed window; if the client wants more, 120 minutes is a reasonable single step; no cart recovery/saved cart (new feature, unestimated). Trade-off to state: a longer hold keeps stock from other partners. Client decision (D): only whether they want a longer window and how long; nothing else. Not changed.

## 4. Topic 4 - Country pricing, extra discounts, invoices
### 4.1 Country/partner pricing (A, ADR-001, `apros-pricing`)
Model A (domestic): `wholesalePrice` minus per-partner/per-brand Rabat 1; Model C (foreign): fixed `countryPriceList` price, no rabat. The client's explanation (HR one list + customer discount in APROS; SI/BA/ME one list per country) matches this and the stored model. Still open and ALREADY ASKED (F, APROS call topic 5/8): whether the API links a partner to a country price list. Not repeated.
### 4.2 Additional order-value discounts
Evidence (A): the exporter sends per line `priceWithoutVat` (already reduced by brand rabat) plus `discountPercentage`; whether APROS applies `discountPercentage` again is ALREADY ASKED (F, topic 3 of the peer-review set). No evidence about APROS editing/discounting an imported order exists; WooCommerce editability proves nothing. B2B has no threshold-discount logic and building one touches the protected pricing path and ERP payload (VAT, stacking, document consistency).
Recommendation (C): phase 1 = manual handling by DreamPoint staff in APROS for the 2 customers (no B2B change, 0 h); the B2B order total will then differ from the final APROS document by that discount - the client proposed this process themselves, so the only statement needed is that webshop totals/e-mails show the price BEFORE that extra discount. Automatic threshold discounts = a possible later feature that needs exact customers/thresholds/base; do NOT collect them now. No APROS question (DreamPoint knows whether its own APROS lets staff edit an order; if it does not, they will say so and we return to automatic discounts).
### 4.3 Order history and invoices (A)
"Moje narudzbe" is native WooCommerce account orders = webshop orders only. The ZGData reference documents no invoice/document/status retrieval endpoint; storing an ERP number would not make invoices retrievable. Answer: invoices are not shown and are not part of launch; G. Ask APROS only if the client wants it later.

## 5. Topic 5 - Existing customers (X3)
Sufficient (A/B): the workbook gives code + name + bucket for the same 96 customers; account data (e-mail, `taxId`/OIB, address, delivery locations) comes from APROS `partnerList` once production access exists (already asked, topic 7/4). The 89 non-CUSTOM-OFFER customers can be assigned independently of the engine; the 7 CUSTOM OFFER customers must stay unassigned (no access) until topic 1 is built. No new customer data is required. X3 stays 6 h; blocked only by production APROS access (F).

## 6. Topic 6 - Shipping
Known (A): interim staging config (ADR-037): GLS 4.99, "Osobna dostava - podrucje Zagreba" 4.99 (shown also for a BiH postcode, so no postcode restriction exists), pickup 0; zone Croatia only; ERP keys by `method_id`, so both `flat_rate` instances share one APROS key (A11, protected plugin); APROS identifiers/own-delivery handling ALREADY ASKED (F, topic 2). Staging shipping zones were not re-read (limitation).
Internally resolved conventions (B, stated to the client as the way it will be built, not as questions): thresholds on the goods value excluding VAT (project prices are ex-VAT) after discounts, before shipping; Croatia: GLS EUR 6 below EUR 200, free from EUR 200 (the only reading of "below 200"; C); Slovenia: up to and including EUR 300 = 8; above 300 and below 800 = 10; from 800 = free (the 300 overlap resolved in the client's favour of the lower charge; C); Zagreb own delivery free for Zagreb-city postcodes (10000-10299; C, with an opt-out sentence), pickup free.
Genuinely open (D): shipping for Bosnia and Herzegovina and Montenegro (customers exist there; the client wrote only HR and SI). One short question.
Implementation (B): HR rates = configuration; SI tiers by goods value are not native in WooCommerce (flat rate has no thresholds) -> a small cost filter on one SI GLS instance (keeps one APROS key); Zagreb restriction by postcode. Estimate: **6 h** (config 1, SI tier filter + Zagreb rule 3, QA 2), excluding ERP mapping (A11 instance-aware mapping stays separate, unestimated, blocked on APROS identifiers). Not approved.

## 7. Topic 7 - Order number and order information
Verified (A): native WooCommerce order number is already one series for all brands in this shop (an order may contain products of several brands); ERP `number` = WooCommerce order id (ADR-050; A2-A key). No cross-brand format change is needed; none proposed. Client "no existing format" -> nothing to migrate.
OIB (A/B): the earlier assumption "no data source" is out of date: `billing_oib` is a required 11-digit field at B2B registration and is kept on the customer profile (locked); APROS holds the OIB as partner `taxId`. The APROS exporter sends the partner by `apros_partner_code`; `billingOib` in the payload is empty by design because the APROS document takes customer data from its own partner record - the supplied example is that document (number, customer block, OIB are generated by APROS). So the client's requirement (order number, contact data, OIB, nothing typed by the customer) is already met on the APROS order document by APROS partner data, with no B2B work. ADR-045 (VAT number not shown on the checkout card) concerns the checkout UI only and is not contradicted; if OIB should also appear on a B2B screen/e-mail, `billing_oib` exists (small optional task, not requested).
Recipient (A/B): a different recipient is covered by the APROS delivery locations (customer picks per order) or the native editable shipping fields; how APROS prints the delivery recipient on its document is the existing ADR-045 open dependency (F). Contact person: not required, nothing to do.
Client need: none.

## 8. Questions resolved internally (B)
Whether CUSTOM OFFER can be mapped without a new spreadsheet (yes, ~3/4 exact); the meaning/impact of `*Commission` (none on B2B); future items (explicit approval model fits); the engine shape; stands (not launch); 60-min behaviour and that duration is a setting; extra-discount process for phase 1; invoices; X3 data sufficiency; shipping boundaries/base/Zagreb definition; OIB source and the order-document question; order numbering across brands.

## 9. Remaining client items (D) - kept to the necessary minimum
1. CUSTOM OFFER: yes/no confirmation of the colour-group interpretation + the short list of unmatched names (prepared by us after approval).
2. Reservation: only if they want longer - the number of minutes.
3. Shipping: BiH and Montenegro charges (or "same as Croatia/none").
Everything else is a statement, not a question.

## 10. New APROS questions (E)
None. Already asked and awaiting (F, must not be repeated): order number scope/idempotency/lost response; `discountPercentage` semantics; payment/shipping identifiers incl. own Zagreb delivery and VAT on delivery; zero-price articles; `partnerList` completeness/limits/`partnerCode` permanence/shared e-mail; partner to country price list and country field; empty delivery locations; production API access. Deferred until scheduled (G): stand data per partner; invoice retrieval.

## 11. Priorities and estimates
Sequence (recommended, owner decides): (1) Quick Order 1.0.42: owner visual acceptance + Phase D (approved 25 h, mostly done; independent of CUSTOM OFFER); (2) shipping configuration (6 h proposed) after the BiH/ME answer; (3) CUSTOM OFFER engine + assignment (26 h proposed) - can follow Quick Order because unassigned customers are fail-closed; (4) X3 (6 h) when production APROS access arrives (89 customers independent; 7 after step 3); (5) G6 4 h, G7 6 h last. Approved figures unchanged: Quick Order 25 h, X3 6 h, G6 4 h, G7 6 h; known approved partial remaining (X3+G6+G7) 16 h excluding Quick Order. Proposed, UNAPPROVED, whole-hour: CUSTOM OFFER 26 h, shipping 6 h, reservation length change 1 h (only if requested). Not estimated: stands, invoices, automatic discounts.

## 12. Draft client response
SUPERSEDED by the final consolidated draft in section 15.9 (NOT SENT).

## 13. Evidence limitations
Catalogue mapping is automated and preliminary (staging, read-only; local DB has no IZIPIZI catalogue, 0 attributes). Staging shipping zones and RSP settings were not re-read this session (documentation only). Only 5 distinct texts; colour classification counts include parser artefacts. Zagreb postcode range 10000-10299 and the 120-minute figure are proposals. No APROS behaviour was observed. No claim about Safari/iOS or runtime QA.

## 14. Operational notes (read-only actions performed)
Local: `wp eval` read-only counts (products, taxonomies, attributes; one call). Staging (site user `dream9399`, built-in WP-CLI only): term lists (`pa_boja`, `pa_model`, `product_cat`), post list (parents, variations) and per-variation `post meta list` for 655 variations (SKU/stock/attribute keys only). One temporary id list was copied to the staging `/tmp` for the loop and deleted in the same command. No write command ran.

## 15. Owner-review corrections and finalization (2026-12-07, second pass) - supersedes conflicting statements above

Documentation only; existing collected data, source code and documents used; no staging access, runtime, APROS request, DB access, build, deploy or Git action in this pass. Nothing here is approved.

### 15.1 CUSTOM OFFER mapping - corrected
Basis: DISTINCT (model group, colour token) pairs after removing parser artifacts and duplicate texts: **87 pairs**. Result (preliminary, automated, staging catalogue snapshot):

| Class | Pairs | Share |
|---|---|---|
| Exact (colour exists on the named model group) | 68 | 78% |
| Resolved by normalisation (spelling variants; child-edition suffix; one letter-prefixed name) | 6 | 7% |
| Colour term exists in the catalogue but is attached to no IZIPIZI product (currently unavailable) | 6 | 7% |
| Colour exists on other IZIPIZI models but not on the named one (ambiguous) | 3 | 3% |
| Colour name not in the catalogue at all | 3 | 3% |
| Named model has no products | 1 | 1% |

Not classified as fully resolved. **Final unresolved items (no customer identifiers):**
- Genuinely ambiguous (3), all in the READING group: Midnight Blue and Sandstorm exist on sun models only; "Tortoise" does not exist on `#D/#E READING` (Light Tortoise / Blue Tortoise do; plain Tortoise exists on other models). Needs the client's yes/no on whether other models were meant.
- Currently unavailable, NOT a question (nothing to show until the product exists and is approved separately): Chrome Glow, Snowflake Lilac (capsule colours attached to no SPEED/GLACIER product), Sporty Blush, Apricot (terms without IZIPIZI products); model CLIFF (no products).
- Names not in the catalogue (3): treated as not-yet-existing colours of the "additional colours" part of one text; no mapping, no question (they cannot be granted until they exist).
Distinct normalised spellings (no question): Lavender, Mauve (child edition), Yellow Honey (child edition), Wild Hooves.
Alternative naming checked: model letters vs `pa_model` terms and product titles, case/spacing/one-letter variants, child-edition suffix, letter prefix. Line scope entries (ACTIVE LINE, SCREEN, Accessorize "all visible") map to categories 809/808/812; "Winter capsule" is expressible only as SPEED/GLACIER/CLIFF models (no capsule attribute exists).
Reusable result preserved locally (Git-excluded): `docs/reference/client-apros/2026-12-07/mapping-work/` (catalogue snapshot CSVs, the 87-pair classification CSV, the scripts). It contains no customer identifiers and no client text; `git check-ignore` confirms exclusion (parent path rule `/themes/dreampoint-b2b/docs/reference/client-apros/` in `.git/info/exclude`), and `git status` lists nothing from it.

**Automatic inclusion of new dioptres/sizes of an approved colour:** NOT established by evidence. The client confirmed only that new ARTICLES/collections in an approved category are approved separately; a new variation of an approved colour is neither an article nor a collection, and the answer does not address it. It remains a PROPOSED INTERPRETATION (C) and is included in the single client confirmation. Conservative alternative if the client declines: grant by explicit variation id (a new dioptre then stays hidden until approved); the engine can support either, the choice changes admin workflow only.

**`*Commission`:** MEANING NOT ESTABLISHED / NO DEMONSTRATED IMPACT ON CURRENT B2B FUNCTIONALITY / NOT A CURRENT LAUNCH BLOCKER. (Present also in the 2026-11-09 workbook; no legend in documents, APROS reference or code.) Not claimed to be informational.

### 15.2 Breakdown of the proposed 26 h (PROVISIONAL, UNAPPROVED, whole hours)
| Activity | h |
|---|---|
| Mapping finalisation + normalised colour sets for the 5 distinct lists | 2 |
| Engine core: rule storage + DB version, predicate in guard/context, cache keys | 4 |
| Listing/search SQL (parent visible when >=1 allowed colour), REST/Store API variation queries, parent price range, stock exposure | 4 |
| Native variation selection / PDP payload | 1 |
| Cart and checkout server-side guards (add-to-cart, quantity, checkout re-validation) | 2 |
| Quick Order (dropdown payload, cart-sync, import validator; after 1.0.42 acceptance) | 3 |
| Administration UI (parent + colour selection, apply a set to several parents) | 3 |
| Assignment of the 7 customers (after engine and confirmations) | 1 |
| Functional + regression QA (restricted-user matrix over all surfaces) | 4 |
| Documentation, deployment, handoff | 2 |
| **Total** | **26** |
Range 22-30 h; depends on the confirmed dioptre rule and the ambiguous READING items only marginally (+-1 h).

### 15.3 Reservation duration - evidence
Verified by source reading only (no runtime): the countdown reads the server expiration timestamp; `inc/rsp-countdown.php:138` passes `dpMaxSeconds = reserved_stock_pro_in_cart_minutes x 60` (default 60) and `js/rsp-countdown.js` uses it for the stale-baseline guard; "Vrijedi do HH:MM" derives from the server timestamp; the warning threshold is a fixed 600 s (`DREAMPOINT_B2B_RSP_WARNING_SECONDS`), independent of the length; the fixed-expiry filter is length-agnostic; the "expired" session memo (30 min) is presentation-only and unaffected. "60" appears only in comments. The native WooCommerce `woocommerce_hold_stock_minutes` (60) applies only to pending orders and is a separate setting. So a longer fixed window is a setting change with no code change; actual behaviour at 120 min and the vendor internals of RSP 1.5.0 were NOT runtime-verified. Proposal (not approved): fixed 120 minutes. The 1 h estimate (setting change + a short staging check of countdown/warning rendering, no 120-minute wait) is retained, conditional on the client asking for it. A5 stays CLOSED.

### 15.4 Additional discounts - corrected
Manual adjustment of an imported B2B order in APROS is NOT verified. It is presented as a preferred simple approach for the two customers CONDITIONAL on DreamPoint confirming that its APROS allows the adjustment on the imported order (they operate APROS; this is their own capability, not an API contract). The already sent APROS questions (per-line `discountPercentage` semantics, price fields used for the document amount) do not cover editing an imported order, but the dependency belongs to DreamPoint's own system knowledge; no APROS question is generated now (deferred only if DreamPoint says it is not possible, then automatic B2B discounts return as a scoped proposal). The B2B order keeps its original amount before any later ERP-side discount. Order history remains webshop orders only; invoice retrieval from APROS is an unverified future integration capability (no endpoint documented).

### 15.5 Customer migration - corrected
Not "all 96 only waiting for production access": 89 standard-bucket customers depend on production partner-data validation (e-mail, OIB/`taxId`, partner code, delivery locations) and account eligibility rules, then can be created and assigned; the 7 CUSTOM OFFER customers additionally depend on completion of granular visibility and must stay unassigned (no access) until then. X3 stays 6 h approved. No accounts created, no buckets assigned.

### 15.6 Shipping - proposed interpretations (not technical conventions)
Authoritative client wording supplies only: HR GLS below EUR 200 outside Zagreb = EUR 6; Dream Point delivery in Zagreb free; pickup free; SI up to 300 = 8, 300-800 = 10, from 800 free. Everything else below is a PROPOSED INTERPRETATION needing client confirmation:
| Country | Condition (net goods value after discounts) | Charge | Status |
|---|---|---|---|
| Croatia, GLS outside Zagreb | below 200 | EUR 6 | client wording |
| Croatia, GLS outside Zagreb | 200 and above | free | proposed |
| Croatia, own delivery | Zagreb area (definition open) | free | client wording; area proposed |
| Croatia, pickup | - | free | client wording |
| Slovenia, GLS | up to and including 300 | EUR 8 | wording; boundary proposed |
| Slovenia, GLS | above 300 and below 800 | EUR 10 | wording; boundary proposed |
| Slovenia, GLS | 800 and above | free | client wording |
| Bosnia and Herzegovina, Montenegro | - | not given | open |
Net-of-VAT basis and the Zagreb postcode range 10000-10299 are NOT verified definitions: no authoritative source exists in the project documents (the existing webshop showed the Zagreb method also for a BiH postcode). One consolidated confirmation covers: 200+ free, the 300 boundary, net-of-VAT-after-discounts basis, Zagreb area definition, BiH/ME rules. APROS shipping identifiers are NOT repeated (already asked). 6 h estimate stays UNAPPROVED and conditional on the confirmed scope.

### 15.7 Order information - distinctions
Native WooCommerce numbering preserved (ADR-050); no new system. OIB: (1) B2B profile - `billing_oib` exists (registration, locked profile) - VERIFIED in code; (2) ERP payload - the exporter sends the partner by `apros_partner_code`; `billingOib` is sent empty - VERIFIED in status record; (3) final APROS document - that it renders the partner OIB is INFERRED from the client's own example (an APROS-generated document showing OIB), not verified by us on an exported order; to be checked in the final integrated verification when production-like data exists.

### 15.8 Procedural deviation and artifact disposition
**Procedural deviation (not an incident):** one local read-only `wp eval` (counts of products/taxonomies/attributes) ran in the first pass although that pass authorized only built-in read-only commands. No mutation is known or claimed; no security incident is established. Not repeated; this pass ran no WordPress execution.
**Artifacts:** a session scratchpad (outside the project) held the catalogue extracts, a pickle with the verbatim CUSTOM OFFER texts and helper scripts. Reusable results (catalogue snapshot, 87-pair classification, scripts) were copied to `docs/reference/client-apros/2026-12-07/mapping-work/` (copy hashes verified, Git-excluded, status clean of it); then every task-created scratchpad file (including the verbatim-text pickle, which is derivable from the retained original workbook) was removed with ordinary file deletion. Original client documents and existing evidence untouched. Limitations: ordinary deletion is NOT secure erasure; the staging temp id list was removed by plain `rm`; the retained mapping-work folder is local-disk only (no encryption claimed).

### 15.9 Final consolidated client draft (Croatian; NOT SENT)
Kept in the final owner report of this pass; text:

Poštovani,

hvala na odgovorima i tablici kupaca. Odgovaramo po točkama.

1. CUSTOM OFFER. Tablica nam je dovoljna, novu ne trebamo. Većinu boja i modela već smo povezali s katalogom. Kupci će vidjeti samo navedene modele i boje. Predlažemo da nove dioptrije već odobrene boje budu uključene automatski, dok se nove boje, modeli i kolekcije odobravaju zasebno, kako ste potvrdili. Molimo potvrdu tog pravila. Jedna stavka traži vašu potvrdu: za READING (#D, #E) navedene su boje Midnight Blue, Sandstorm i Tortoise, koje na tim modelima ne postoje, a postoje na drugim modelima (Tortoise kao Blue ili Light Tortoise). Jesu li mišljeni drugi modeli? Boje koje trenutno nemaju proizvod u katalogu (npr. dio Winter capsule boja, model CLIFF) bit će vidljive kada se pojave u katalogu i budu zasebno odobrene.

2. Dokumentacija o štandovima. Zabilježili smo Opciju 1 kao željeni smjer i da nije potrebna za prvu fazu. Vratit ćemo se na nju kasnije.

3. Trajanje rezervacije. Rezervacija traje 60 minuta od prvog dodanog proizvoda; dodavanje proizvoda ne produljuje vrijeme, a deset minuta prije isteka kupac vidi upozorenje. Kad rezervacija istekne, roba se oslobađa za druge kupce i stavke se uklanjaju iz košarice; novih 60 minuta počinje tek kad kupac ponovno doda proizvod, a automatskog vraćanja košarice nema. Predlažemo produljenje na 120 minuta, uz napomenu da se tada roba duže zadržava za druge partnere. Javite želite li to.

4. Cjenici i dodatni popusti. Cjenik po državi i popust po kupcu iz APROS-a odgovaraju načinu na koji je sustav postavljen. Za dva kupca s dodatnim popustom preferiramo jednostavno rješenje: popust dodajete u APROS-u nakon zaprimanja narudžbe, ako vaš APROS to omogućuje na zaprimljenoj narudžbi. Webshop će u tom slučaju prikazivati iznos narudžbe prije tog dodatnog popusta. Automatski popust po iznosu možemo razmotriti kasnije. U „Moje narudžbe" trenutno su prikazane narudžbe iz webshopa; prikaz računa iz APROS-a za sada nije predviđen.

5. Postojeći korisnici. Za 89 kupaca standardnih segmenata pripremamo račune kad dobijemo produkcijski pristup APROS-u i provjerimo podatke partnera. Sedam kupaca CUSTOM OFFER aktivirat ćemo nakon što vidljivost proizvoda po bojama bude gotova.

6. Dostava. Na temelju vaših podataka planiramo: Hrvatska – GLS izvan Zagreba 6 EUR ispod 200 EUR, dostava Dream Pointa u Zagrebu i osobno preuzimanje besplatni; Slovenija – 8 EUR do 300 EUR, 10 EUR od 300 do 800 EUR, besplatno od 800 EUR. Molimo potvrdu jednim odgovorom: (a) je li GLS u Hrvatskoj besplatan od 200 EUR; (b) računa li se 300 EUR u cijenu od 8 EUR; (c) računa li se iznos na vrijednost robe bez PDV-a nakon popusta; (d) na koje se područje odnosi „Zagreb"; (e) kolika je dostava za Bosnu i Hercegovinu i Crnu Goru.

7. Broj narudžbe i podaci. Broj narudžbe je jedinstven za sve brendove u webshopu pa promjena nije potrebna. OIB i podaci kupca nalaze se u profilu kupca i u APROS-u, a kupac ništa dodatno ne unosi; prikaz na dokumentu koji izdaje APROS provjerit ćemo pri završnom testiranju. Kontakt osoba nije potrebna. Primatelj različit od tvrtke bira se kroz dostavne lokacije.

Srdačan pozdrav

### 15.10 Remaining client confirmations / APROS dependencies
Client (consolidated into two blocks of the reply): CUSTOM OFFER (dioptre rule + 3 READING items); shipping (a)-(e); plus the optional reservation length. APROS: none new now. Deferred: whether APROS lets staff add a discount to an imported order (DreamPoint's own system; asked only if they say no); stand data per partner; invoice retrieval. Already asked (not repeated): order number scope/idempotency, `discountPercentage` semantics, payment/shipping identifiers incl. own Zagreb delivery and VAT, `partnerList`, country price list link, empty delivery locations, production access.

## 16. FINAL OWNER ALIGNMENT CHECKPOINT (2026-12-07, third pass) - supersedes conflicting statements in sections 1-15

**Classification:** DREAMPOINT CLIENT FEEDBACK - INTERNAL REVIEW COMPLETE / ALL SEVEN BUSINESS RESOLUTIONS OWNER APPROVED / CONSOLIDATED CLIENT RESPONSE PREPARED / CLIENT COMMUNICATION PENDING / IMPLEMENTATION NOT AUTHORIZED.

Documentation and memory only. No new analysis, QA, code, configuration, database, staging, production, ERP, Git or external action. The owner reviewed and approved all seven proposed business resolutions. The consolidated Croatian response was prepared externally as `DreamPoint_B2B_odgovori_2026-12-07.docx` (not stored in this repository, not reviewed in this pass): READY FOR SENDING, NOT CONFIRMED AS SENT. No client acceptance, client confirmation or completed implementation is recorded. The draft in section 15.9 is superseded by that external document. All estimates below are estimates, not measured effort; none is an implementation authorization.

### 16.1 Approved owner decisions
1. **CUSTOM OFFER.** Variation-level (colour-level) product visibility is treated as COMPLETION OF THE EXISTING PROJECT SCOPE (evidence review: the client never restricted CUSTOM OFFER to parent products; parent-level was an internal decision, ADR-046). The internal 26 h implementation estimate (section 15.2) replaces the provisional 5 h estimate. NO additional billing request to the client. Automatic availability of new dioptres within approved models and colours REMAINS SUBJECT TO CLIENT CONFIRMATION. New colours, models and collections require separate approval. Catalogue mapping ambiguities (section 15.1: three READING items, capsule colours without products, CLIFF, names not in the catalogue) stay unresolved pending clarification. The 7 CUSTOM OFFER customers stay unassigned (fail-closed) until the extension exists.
2. **Stand documentation (E14).** Option 1 accepted as the preferred solution; DEFERRED to the next project phase; not a launch requirement; technical analysis and estimation deferred.
3. **Stock reservation.** The owner approved PROPOSING a fixed 120-minute window to the client. The existing first-add model stays: no automatic renewal or extension, the 10-minute warning and the existing expiration behaviour unchanged. Internal conditional estimate 1 h, no additional billing. Client confirmation and implementation authorization PENDING. The A5 closure is unchanged. (Still source-verified only; 120-minute behaviour not runtime-verified, section 15.3.)
4. **Country price lists, additional discounts, order history.** Existing country-specific pricing and individual partner discounts are preserved. Recommendation: manual additional discounts in APROS, subject to APROS supporting such changes on an imported order (DreamPoint's own system capability, section 15.4). Automatic order-value-based discounts are NOT currently requested for implementation. B2B order history (webshop orders) stays within existing scope. Automatic retrieval and display of final APROS invoices is OUTSIDE the previously agreed scope and may be considered in a subsequent phase.
5. **Existing customer accounts (X3).** Accounts to be prepared for all 96 customers of the supplied spreadsheet; the approved 6 h X3 estimate is preserved. Prerequisites: production APROS access, partner verification and, for the 7 CUSTOM OFFER customers, the applicable CUSTOM OFFER visibility.
6. **Shipping.** The final shipping configuration is treated as COMPLETION OF THE EXISTING PROJECT SCOPE. The conditional internal 6 h estimate is retained, no additional billing. Potential extra effort for Bosnia and Herzegovina and Montenegro is UNCONFIRMED. Avoid double counting with G6. Proposed rates and boundaries (all PROPOSALS awaiting the client's reaction, not client-confirmed): Croatia - GLS outside Zagreb EUR 6 below EUR 200, free from EUR 200 (interpretation); Dream Point delivery in Zagreb free; personal pickup free. Slovenia - GLS EUR 8 up to and including EUR 300, EUR 10 above 300 and below 800, free from EUR 800. Proposed basis: merchandise value excluding VAT, after discounts and excluding shipping charges. The shipping country is determined by the ACTUAL DELIVERY DESTINATION (native WooCommerce shipping-zone behaviour; not runtime-verified). Remaining client questions: (a) the geographical coverage of free Zagreb delivery; (b) shipping rules for Bosnia and Herzegovina and Montenegro. No new APROS questions (shipping identifiers and the shipping article were already asked).
7. **Order numbering and additional data.** Native WooCommerce order numbering across brands retained (ADR-050). Customer contact data, OIB and recipient remain within existing scope; a contact person is not mandatory. APROS master-data transfer and the final document rendering are verified during the planned integration QA. No additional estimate and no new external question at this stage.

### 16.2 Remaining dependencies
Client: send status of the consolidated response; reaction to the CUSTOM OFFER new-dioptre rule and the three READING items; the reservation length; Zagreb coverage; BiH/ME shipping. DreamPoint (APROS channel): production APROS access, partner verification, whether APROS lets staff add a discount to an imported order. APROS (existing, unchanged, still PENDING): the consolidated eight-topic technical document. Owner: explicit implementation authorization for each item.

### 16.3 Estimates and accounting (no change to approved figures)
Approved and unchanged: Quick Order 25 h; X3 6 h; G6 4 h; G7 6 h; known approved partial remaining (X3 + G6 + G7) 16 h excluding Quick Order. Internal estimates retained, NOT approved for implementation and not added to the approved figures: CUSTOM OFFER 26 h (replaces the provisional 5 h; no additional client billing), shipping 6 h (conditional, no additional billing, +0-1 h only if BiH/ME needs separate rules), reservation 1 h (conditional, only if the client accepts, no additional billing). Not estimated: stands, invoices, automatic discounts.

### 16.4 Preserved
Quick Order 1.0.42 paused checkpoint (`quick-order-variable-dropdown-redesign-2026-12-07.md`, ADR-060); A5, ERP selective integration, A14 core engine and bucket configuration, A2-A, A10, G1, G5 and every other closed workstream; the existing APROS response dependency; both ERP export gates OFF, X4 inactive.

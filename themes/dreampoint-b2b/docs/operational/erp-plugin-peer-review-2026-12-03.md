# ERP Plugin Peer Review — Staging vs Developer Candidate (2026-12-03)

**Classification (owner, 2026-12-03):** ERP PLUGIN PEER REVIEW — COMPARISON COMPLETE / SELECTIVE INTEGRATION RECOMMENDED / IMPLEMENTATION NOT AUTHORIZED.

Separate follow-up workstream of the APROS question review (ADR-054, not reopened). Decision record: `docs/decisions.md` ADR-055. No billing classification is assigned. No scope, estimate approval or launch criterion changed. A5 stays paused.

## 1. Scope and evidence

The original ERP importer developer supplied updated `uncle-dev-importer.zip` and `apros-pricing.zip` (he did not access staging). Compared offline against the deployed DreamPoint B2B staging plugin sources (read-only, site user, source files only: no `vendor`, database, credentials or configuration).

| Item | Value |
|---|---|
| Candidate `uncle-dev-importer.zip` SHA-256 | `F6151662C9AE486423F28516FD0C233C294F3EC694E3FCAE59C2F017E734F5A4` |
| Candidate `apros-pricing.zip` SHA-256 | `B5B35345795FB68E90824418C2D2675A6D9F85B9B59542B9A1D4B6EAA6F87970` |
| Archive location | `backups/` of the theme (untracked in Git; originals unchanged, hashes re-verified) |
| Staging baseline | `uncle-dev-importer/order.php` 32584 B, sha256 prefix `05917e6b90c17004` (equals the protected A2-A artifact); `apros-pricing/apros-pricing.php` 37447 B, sha256 prefix `c62cadd57928cf4f` (X4, 2026-11-27) |

**Result:** 3 of 20 compared files differ: `order.php`, `src/Importer.php`, `apros-pricing.php`. The other 17 are byte-identical. The candidate is built on the older (Aug 2026) base: it contains neither A2-A nor X4.

**Lost by full replacement (rejected):** per-order atomic export lock; SENT / FAILED / AMBIGUOUS states and diagnostics; successful-export protection; controlled manual resend (acknowledged AMBIGUOUS resend); exception protection; FAILED record for missing endpoint; the whole X4 gate (`dp_x4_mode`), connection-bound lock, response validation, report, admin notification, no-account-creation rule. `Importer.php` and `apros-pricing.php` are mutually dependent (X4) and must never be mixed with candidate files.

## 2. Integration decisions (owner, 2026-12-03)

Baseline = our deployed staging implementations. Full replacement of either plugin rejected.

| Class | Items |
|---|---|
| **Accepted for integration planning** (not implementation) | VAT rate for VAT-exempt orders; shipping article code lookup; variable product price range filters (`woocommerce_variation_prices_*`); classic checkout delivery-location ownership validation; protection against destructive empty API responses |
| **Conditional** | ERP document number extraction from the duplicate response; the `prod` response field; the additional `on-hold` export trigger |
| **Rejected** | automatic account creation (candidate `partners()` / `apros_pricing_sync_partners`); removal of A2-A or X4 safeguards; duplicate Store API ownership of `_apros_delivery_location_id` (theme `inc/checkout-delivery-location.php` owns it, AP-07 / ADR-010) |

### 2.1 Corrections to the first assessment

**Empty API responses.** Not every empty response is invalid. `apros_pricing_replace_table()` runs `DELETE FROM table` inside a transaction and then inserts; with an empty list it commits an empty table (rollback happens only on a failed INSERT). HTTP 200 + `[]` cannot be told apart from an erroneous response; authoritative semantics are unknown. Plausibility per dataset (inference, not evidence): `partnerBrandDiscountList` and `partnerDeliveryLocationList` can legitimately be empty (no discounts / no locations defined); an empty `countryPriceList` is implausible. Risks: wiping = all partners lose brand discounts and country prices at once (price jump, wrong VAT-exempt/price context) and checkout is blocked by the zero-location rule; skipping = withdrawn discounts, prices or locations survive indefinitely (orders at stale prices or to removed locations). The candidate also lets any non-empty non-list JSON (e.g. an error object) through. Smallest safe approach: never silently wipe on an empty or non-list body; keep the previous data; record a visible persistent marker/report (not only a log line); clearing stays an explicit, manual, owner-visible step. Do not claim that empty is always an error. The uncertainty goes to APROS (question 9 of the email).

**Duplicate response.** A duplicate-response ERP number does not necessarily belong to the current WooCommerce order. Both shops send the WooCommerce order ID as `number`; whether JekaaStore B2C and DreamPoint B2B share the APROS database/tenant is unverified (ADR-054), so a B2C/B2B number collision is possible. Existing exporter already maps "already been imported" to SENT without identity evidence (latent false-SENT risk; unchanged by this review). ERP number extraction stays CONDITIONAL on (a) evidence of order identity in the duplicate response and (b) APROS duplicate-recognition semantics and uniqueness scope. The comment "idempotentan po number" appears identically in the candidate, so the developer is the probable origin (inference, not a verified contract).

**`prod` field.** Changed from ADOPT to CLARIFY. Not to be mapped to `warehouseId` without evidence that they are the same concept.

**Debug export action (source analysis only; never executed).** `woocommerce_order_action_sync_to_erp_debug` → `my_sync_order_to_erp($id, true, true)` → `dp_erp_export_execute(..., debug=true)` is called before the manual-refusal check, lock acquisition and any state meta write. Inside, the partner check is skipped, the payload is built from reads only (user meta, `apros_get_partner_delivery_locations()` SELECT, `wc_erp_id_*`), then `echo print_r(...)` + `die` executes before the endpoint option is read, the request, `record_outcome`, `save()` and `dp_erp_export_outcome`. Conclusion: by source it does not transmit and the plugin code writes no order meta, note or status. Caveats: (1) it runs inside the WooCommerce order-edit submit, so other changes submitted in the same form are WooCommerce's, not the plugin's; the `die` aborts the rest of the request (raw page); (2) the output is unescaped `print_r` of billing/shipping PII and the customer note (customer-controlled text) into an admin response — a stored-XSS/PII exposure to be fixed or avoided before the action is recommended for routine use; (3) use only on synthetic test orders. Not recommended as a future test instrument until (2) is resolved or a safe escaped preview is provided.

**VAT exemption.** Core WooCommerce writes the `is_vat_exempt` order meta (`class-wc-checkout.php:561-562` and Store API `OrderController.php:143`, local source read; staging WC version not re-checked). The flag alone is not financial verification. Future verification must establish (a) the actual order tax state (line taxes and tax items = 0, totals, billing/shipping country, prices-include-tax setting, shipping tax) AND (b) the expected ERP tax treatment (`vatRate` 0 with `priceWithVat == priceWithoutVat`, or APROS deriving exemption from the partner) — (b) is currently unknown and is asked in the email (question 4).

### 2.2 Corrected decision matrix

| File / function | Decision | Note |
|---|---|---|
| `order.php` entry / A2-A layer | KEEP ours | candidate guard is non-atomic, no states |
| `order.php` VAT-exempt `vatRate` | ADOPT (planning) | verify real tax state + ERP expectation (above) |
| `order.php` shipping article `code` | ADOPT (planning) | `_ARTICLE_CODE` by `_ARTICLE_ID`; empty when article not in catalog; whether `code` is required is asked of APROS |
| `order.php` number extraction from duplicate | CONDITIONAL | needs order-identity evidence |
| `order.php` `prod` | CLARIFY | no mapping to `warehouseId` |
| `order.php` `on-hold` trigger | CONDITIONAL | fires on any transition to on-hold (admin/pay-route, e.g. #23554 would have exported); existing triggers exported BACS orders; which trigger did so was not established |
| `order.php` missing-endpoint handling | KEEP ours | candidate returns silently |
| `Importer.php` empty-response guard | ADOPT (planning), corrected | see 2.1; add non-list structure check and visible report |
| `Importer.php` / pricing `partners()`, sync | REJECT | account creation, fake e-mail, no gate/lock; our X4 stays |
| `apros-pricing.php` `woocommerce_variation_prices_*` | ADOPT (planning) | after test: ranges bypass `get_price` filters; hash filter already partner/country aware |
| `apros-pricing.php` location helper (classic checkout) | ADOPT helper only | classic POST path has no ownership check |
| `apros-pricing.php` Store API extension `apros` | REJECT | theme owns the meta |

## 3. Remaining regression tests (planning)

Payload preview without transmission (only after the debug-output issue is resolved or via code-level review); A2-A suite (busy/stale lock, SENT refusal, AMBIGUOUS without acknowledgement, acknowledged resend, interruption before/after dispatch); simulated duplicate response with and without a number and with a foreign order number; simulated `[]` / non-list / error-object responses for all three tables; variable product price range vs cart price for base, brand-discount and country partners (plus performance on the product with most variations); classic checkout with a foreign `recipient_code`, block checkout with 0/1/2+ locations unchanged; actual order tax state for an exempt partner; A14 restricted users; X4 mode `off` (no scheduled job).

## 4. Estimate (preliminary, NOT APPROVED)

11 working hours preliminary (owner-recorded): implementation 6 (order.php 2, importer guard 1, pricing 3), verification 4, documentation/Git/deploy 1. Limitations: composition changed after the corrections (conditional items excluded; empty-response visibility and fuller VAT verification added); +1 h if a new admin notification mechanism is needed instead of reusing an existing one; sandbox API requests are not included and need separate authorisation; estimate depends on developer and APROS answers. No billing classification.

## 5. Outstanding clarifications

**Developer (via owner):** provenance, stability and scope of the "already been imported … with number N" message; semantics of `priceWithoutVat` vs `discountPercentage`; whether the shipping line needs `code`; meaning of `prod`; scenario behind the `on-hold` trigger and whether his frontend uses the `apros` Store API extension; what empty-response situations he met ("cleared manually" comment); basis of legal-form codes 106 / 111 = foreign partners; whether the archives contain anything beyond the three differing files and, going forward, patches against our staging files instead of full archives.

**APROS (via DreamPoint):** see the draft below (not sent; DreamPoint coordinates all APROS contact, ADR-041).

## 6. Consolidated APROS e-mail — DRAFT, NOT SENT (Croatian, for DreamPoint)

> **Superseded 2026-12-03 (EOD):** replaced by the owner's consolidated eight-topic document (reference in `docs/operational/apros-question-validation-and-knowledge-reuse-2026-12-03.md` § 17). The 13-point draft below is kept as history only; it was never sent.

Subject: DreamPoint B2B – tehnička pitanja o API-ju (narudžbe, cijene, partneri, produkcijski pristup)

Poštovani,

pripremamo povezivanje B2B webshopa DreamPoint s APROS-om. Molimo pisani odgovor uz svaku numeriranu točku (dovoljno je „DA/NE" uz kratku napomenu).

**A. Potrebno prije puštanja u produkciju**

1. **Broj narudžbe.** U polju `number` šaljemo broj WooCommerce narudžbe. (a) U kojem je opsegu `number` jedinstven (cijela APROS baza, partner, godina, skladište)? (b) Koriste li druge web trgovine (npr. Jekaa B2C) istu APROS bazu i mogu li imati isti broj? (c) Što APROS vraća ako zaprimi narudžbu s već postojećim brojem? U odgovoru smo vidjeli poruku „already been imported … with number N": je li to službeno, stabilno ponašanje i odnosi li se N uvijek na istu narudžbu (isti partner i sadržaj)?
2. **Izgubljen odgovor.** Ako APROS zaprimi narudžbu, a webshop ne dobije odgovor (prekid veze, istek 20 s), smijemo li je ponovno poslati s istim brojem i prepoznaje li je APROS tada kao duplikat? Koji postupak preporučujete?
3. **Cijena i rabat na stavci.** Za svaku stavku šaljemo `priceWithoutVat` (već umanjen za rabat brenda), `priceWithVat` i `discountPercentage`. Primjenjuje li APROS `discountPercentage` još jednom na `priceWithoutVat`? Treba li `priceWithoutVat` biti cijena prije ili poslije rabata i koja polja APROS koristi za iznos dokumenta?
4. **PDV za strane partnere.** Za partnere izuzete od PDV-a planiramo slati `vatRate` 0 i `priceWithVat` jednak `priceWithoutVat`. Je li to ispravan zapis ili APROS izuzeće određuje prema partneru?
5. **Plaćanje i dostava.** Iz Jekaa produkcije (zasebna trgovina) znamo: virman `paymentTypeId` 1; GLS `shippingMethodId` 2 s artiklom dostave `productId` 200 (paketomat / paket shop `productId` 57238); osobno preuzimanje `shippingMethodId` 1 bez artikla dostave. (a) Vrijede li isti identifikatori za DreamPoint B2B? (b) Kako evidentirati vlastitu dostavu DreamPointa na području Zagreba (metoda i artikl naplate dostave)? (c) Treba li uz `productId` artikla dostave slati i `code`, ili je dovoljan `productId`? (d) Kako se PDV na dostavu zapisuje u dokumentu?
6. **Artikli 53084 (53528N) i 53085 (53535N).** Sandbox API (03.12.2026.) vraća `wholesalePrice` = 0. Je li nula stvarna, namjerna cijena ili cijena nije definirana, i vrijedi li isto u produkciji?
7. **Popis B2B partnera (`partnerList/get`).** (a) Vraća li uvijek kompletan popis aktivnih B2B partnera; postoji li ograničenje broja rezultata ili straničenje? (b) Je li `partnerCode` trajan i nikad se ne dodjeljuje drugom partneru, uključujući deaktivaciju i ponovnu aktivaciju B2B statusa? (c) Može li ista B2B e-mail adresa pripadati većem broju partnera?
8. **Država i cjenik partnera.** U `partnerList/get` nema države ni cjenika. Postoji li u API-ju (bilo kojem endpointu) podatak o državi partnera ili cjeniku koji se na njega primjenjuje? Ako ne, potvrdite da tu vezu definiramo mi. Označava li `partnerLegalFormCode` (npr. 106, 111) strane partnere i smije li se koristiti za određivanje cjenika ili PDV izuzeća?
9. **Prazni odgovori.** Smije li aktivni B2B partner nemati nijednu dostavnu lokaciju i je li prazan odgovor `partnerDeliveryLocationList` valjano stanje? Mogu li `countryPriceList` i `partnerBrandDiscountList` legitimno vratiti prazan popis i kako razlikujemo prazan od neispravnog odgovora?
10. **Polje `prod`.** U odgovoru na `order/create` u sandboxu vidimo polje `prod` (dokumentacija navodi `warehouseId`). Što označava `prod` i je li to isto što i skladište? *(Izbaciti ako se razriješi s razvojnim programerom prije slanja.)*
11. **Produkcijski API.** Molimo adresu produkcijskog B2B API-ja i pristupne podatke putem sigurnog kanala, za početak samo za čitanje (provjera podataka kupaca i povezivanje partnera). Koriste li Jekaa B2C i DreamPoint B2B istu APROS bazu i konfiguraciju?

**B. Relevantno tek za kasniju automatizaciju (ne blokira puštanje u rad)**

12. Kako `partnerList/get` signalizira grešku ili nepotpun odgovor (osim HTTP statusa)?
13. Postoji li ograničenje učestalosti poziva ako popis partnera osvježavamo automatski (npr. svakih 30 minuta)?

Hvala unaprijed.

### Differences

Milenko's proposed e-mail was **not available** in this session, so a point-by-point comparison with it was not possible; owner to supply the text. Material differences against the earlier 7-topic set and the 2026-12-03 revised call questions: new question 3 (discount semantics); question 1 widened to uniqueness scope across shops and to identity of the number in a duplicate response; new question 4 (exempt-partner tax representation); question 5 adds shipping `code` and delivery VAT; question 8 no longer assumes a country field and adds `partnerLegalFormCode`; question 9 generalises to empty-dataset semantics; new `prod` question (conditional); deferred automation moved to a separate block; redundant sub-questions removed (returned order identifier, example response).

## 7. Housekeeping

Temporary extractions from the comparison remain in the Claude session scratchpad (`…\Temp\claude\s\576094443453\scratchpad\milenko\` and `…\staging\`). They contain source copies only (no secrets, no database or credentials) and need no cleanup action beyond optional deletion. The archives in `backups/` are untracked in Git and preserved unchanged.

## 8. End-of-day note (2026-12-03)

Classification unchanged. Comparison not repeated. Estimate (implementation 6 h, verification 4 h, documentation / controlled deployment / Git 1 h = 11 h) remains preliminary and NOT approved, not completed, not billable; conditional changes and any additional work are outside it unless included in a later approved scope. Clarify internally with the developer: meaning and applicability of `prod`, the basis for the partner legal-form code assumptions (106 / 111), and the original motivation and evidence for the conditional changes (duplicate-number extraction, `on-hold` trigger). The latent order-identity collision risk and the debug-output PII / unescaped-output concern remain documented and unremediated. Next step awaits explicit owner approval of scope and estimate; plugins are never replaced wholesale.

## 9. Implementation, deployment, verification and closure (2026-12-07)

**Classification:** ERP SELECTIVE INTEGRATION - IMPLEMENTATION COMPLETE / STAGING DEPLOYED / FUNCTIONAL AND REGRESSION QA VERIFIED WITH DOCUMENTED LIMITATIONS / OWNER ACCEPTANCE APPROVED / ADMINISTRATIVELY CLOSED. Applies only to the approved 11-hour selective integration scope (ADR-055 addendum); it does not imply completion of all ERP/APROS integration requirements. Staging only; no production environment exists.

**Approval and estimate.** Owner approved the 11 working hours on 2026-12-07 (estimate, not measured effort): `order.php` 2 h, `Importer.php` 1 h, `apros-pricing.php` 3 h, functional/integration/regression QA 4 h, documentation/deployment/Git 1 h. Increase 0 h.

**Phases.** A (read-only preflight) PASS. B (offline implementation + hermetic synthetic QA, 158/158 checks) PASS. C (staging deployment + integrated QA) PASS WITH LIMITATIONS. C.1 (targeted browser QA, importer classification, reconnect review) PASS WITH LIMITATIONS. Owner accepted C.1 and the limitations below.

**Manifest (three files, exactly; developer candidates were NOT used as a base - full replacement stays rejected).**

| File (`wp-content/plugins/...`) | Original = staging baseline (SHA-256) | Deployed (SHA-256) |
|---|---|---|
| `apros-pricing/apros-pricing.php` | `c62cadd57928cf4fe3a2e623c99c0934d176426c298ab518d854f567f29e2d4d` | `5e2e24fddf437931224d39c816ef5ff6f342778615ac84e3f2edda67940d6730` |
| `uncle-dev-importer/src/Importer.php` | `0606d4ee6b8cd52be0cd05b4a9b70acd3ed2692dcd053609a198958565ea9d1d` | `f70b9f5afe3e3bed5c727dfbc6df88e16b9578e6f85186ea7dc01bfe7c74e036` |
| `uncle-dev-importer/order.php` | `05917e6b90c17004dd59771e0be1c2b1ce26afc2c20a451986728dd7a41be9f1` | `2d2bdd88148b8e4d9a1440d32d10f808a5247e245173c87752cfecdd1849ba78` |

Deployed 2026-12-07 as the site user (`dream9399`), file-by-file atomic replacement in the order pricing, Importer, order (three replacements are NOT one atomic transaction); ownership/permissions preserved (664). Protected plugins stay outside Git.

**Backup and rollback.** Backup (outside web root, mode 700): `/home/dreampoint.b2b/backups/erp-selective-20261207-100801/` (original files + SHA-256 manifest + ownership/permissions, SQL dump of the three `apros_*` dataset tables, option state before deploy). Protected offline workspace: `C:/Users/Korisnik/dreampoint-protected-artifacts/erp-selective-20261207/` (original/, work/, patches/, tests/, out/ evidence, notes/IMPLEMENTATION-AND-ROLLBACK.md, SHA256SUMS). Source rollback = restore the three originals from the backup and verify the baseline hashes; it does NOT restore any dataset (datasets only from the SQL dump, separate owner decision). Diagnostic options `dp_pricing_import_state` and `apros_pricing_data_rev` are harmless and were ABSENT before deploy.

**What changed.**
- *Importer safeguards (`Importer.php` `pricing()`):* every dataset is classified BEFORE the destructive replacement (TRANSPORT_FAILURE, DECODE_FAILURE, INVALID_STRUCTURE, EMPTY_LIST, VALID) and all rows are validated; anything other than VALID preserves existing data; outcomes REPLACED / REPLACE_FAILED / TRANSACTION_UNSAFE; bounded non-autoload diagnostic option `dp_pricing_import_state` (last success separate from last attempt); WP-CLI warning when data was preserved. Baseline hazard proven synthetically: the original wiped country prices on `[]` and on an error object and partially replaced on malformed rows. `partners()` and all `x4_*` are byte-identical.
- *Replacement (`apros_pricing_replace_table`):* proves InnoDB (otherwise returns -2 and touches nothing), checks START/DELETE/INSERT/COMMIT results, ROLLBACK on error or exception, bumps `apros_pricing_data_rev` only on success.
- *Pricing/cache:* `woocommerce_variation_prices_{price,regular_price,sale_price}` reuse the existing wrappers so variation ranges equal the cart price (baseline: country context range ignored country prices, 31 of 48 variations mismatched on product 10278); the revision is part of `woocommerce_get_variation_prices_hash`; A14 bucket independence unchanged.
- *Classic checkout:* `woocommerce_after_checkout_validation` plus an ownership check in `woocommerce_checkout_create_order`; a foreign, invalid or malformed `recipient_code` is rejected and never persisted; nothing posted = unchanged behaviour (no new mandatory selection). Blocks checkout and the theme Store API implementation are untouched.
- *Export gates (`order.php`, default OFF, option must equal exactly `yes`):* `dp_erp_vat_exempt_zero` (item `vatRate` 0 only for an exempt order whose line carries no tax) and `dp_erp_shipping_article_code` (shipping line `code` from `_ARTICLE_ID` to `_ARTICLE_CODE`, omitted when unresolved). Gate-OFF payload is byte-identical to the baseline (29 matrix cases). A2-A lock/state code untouched.

**Verification summary.**
- *Synthetic (offline, scratch MariaDB, mocked ERP):* importer 75/75, pricing and cache isolation 19/19, classic checkout 17/17, gate-OFF parity 29/29, gates ON 18/18.
- *Staging runtime (Phase C):* runtime loading and engines (all three dataset tables InnoDB); isolated importer/transaction test 15/15 on scratch tables only (shared tables unchanged, checksums equal); classic checkout hook test 20/20 (no order saved); existing A2-A harness 33/33 and multiprocess MP1-MP3 PASS (mocked transport, fixtures removed).
- *Phase C.1:* `pricing_classify` with correct response shape (`httpCode`, `response`) 37/37; browser QA as a synthetic user via User Switching: PDP 10278 and catalogue ranges equal (12.50-28.80 in the country context), cart prices equal PDP/catalogue, Quick Order row price and cart synchronisation correct, cart re-prices by context (no leakage), restricted A14 test users receive 404 for hidden products, Blocks checkout shows the delivery-location select for a multi-location partner (9 options) and no select for a partner without locations.
- *Quick Order quantity clarification:* the test cart already held variation 10036 x 1 (added by a product-form POST) before Quick Order synchronisation; `class-cart-sync.php` deliberately ADDS the requested quantity to an existing cart line ("never overwrite it"), so 1 + 1 = 2 x 12.50 = 25.00 is the expected, documented behaviour, not a regression.

**Accepted performance results (owner accepted; no optimisation authorised).** Product 10278, 48 variations, cold cache: partner about +6.4 ms, country about +11.9 ms, cold-cache SQL queries rise (12 to 62 partner, 13 to 111 country; per-variation resolution, once per transient); warm cache about 0.1 ms and 0 queries; anonymous unchanged. Catalogue sanity (country context, about 16 products): TTFB 469 ms, load 967 ms; no equivalent page-level before/after baseline exists, so page-level parity is NOT claimed.

**Accepted limitations.** Brand-discount browser verification unavailable (products of discounted brands 40/50 are unpublished); single-location Blocks checkout not verified (no such partner and shared datasets must not be changed); zero-location rejection verified by code and hook test, not by submission; actual APROS import/export and a full `pricing()` run against the configured endpoint intentionally excluded; A14 visibility verified in the current runtime without a complete before/after baseline; full CUSTOM OFFER purchase flow not established; no order was submitted; the hermetic and hook tests are not a substitute for production-like load.

**Inherited reconnect risk - INHERITED RESIDUAL DATA-INTEGRITY RISK / DOCUMENTED / MITIGATION DEFERRED.** The risk exists in the original implementation: WordPress `wpdb::query()` re-runs a statement on a new autocommit connection after a lost connection (error 2006), i.e. outside the original transaction. The new safeguards improve ordinary failure handling (checked results, rollback, InnoDB proof) but do not fully protect against transactional connection loss; theoretically a reconnect could leave mixed old and new dataset rows and an incorrect REPLACED outcome. No actual incident was established; the risk is not classified as eliminated. A `CONNECTION_ID()` comparison alone would not guarantee prevention or recovery of already committed operations. Any mitigation needs separate owner authorisation; none is implemented.

**Remaining APROS dependencies (consolidated eight-topic document sent through DreamPoint; response PENDING; DreamPoint remains the only APROS channel).** Unresolved topics, by actual topic name: VAT representation for exempt foreign partners (`PDV za strane partnere`), shipping method and shipping article code requirements (`Plaćanje i dostava`), empty-response semantics (`Prazni odgovori`), plus the existing conditional and deferred items (duplicate-response number extraction, `on-hold` export trigger, `prod` field meaning, discount semantics, payment/shipping mappings, X4 activation sync). Neither prepared gate is activated and none of the conditional changes is implemented.

**Final staging state.** Three deployed hashes as above; both gates and `dp_x4_mode`, `dp_pricing_import_state`, `apros_pricing_data_rev` ABSENT (gates OFF, X4 inactive, nothing scheduled); shared `apros_*` datasets unchanged (checksums equal before/after all tests); no ERP locks; synthetic fixtures (test orders 23795-23816, users 113-115, scratch tables, temporary user meta, test cart, reservations) removed; Quick Order 1.0.41 and Reserved Stock Pro 1.5.0 unchanged; A5 unchanged. No APROS request, ERP order, payment or e-mail occurred. Pre-existing notices `dp_erp_notice_23776/23777` (A10) are unrelated.

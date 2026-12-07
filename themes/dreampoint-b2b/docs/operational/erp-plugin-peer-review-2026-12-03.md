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

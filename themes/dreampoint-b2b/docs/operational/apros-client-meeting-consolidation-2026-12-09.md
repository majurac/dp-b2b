# APROS / client meeting consolidation, 2026-12-09, with API documentation v1.1

Status: ANALYSIS AND DOCUMENTATION ONLY. Not an implementation authorization. Nothing was sent, activated, deployed, queried (no API request), written to a database or committed. Estimates are internal, whole working hours, NOT measured effort, NOT approved, NOT added to any approved budget.

Related: `operational/apros-question-validation-and-knowledge-reuse-2026-12-03.md` (original questions, historical, unchanged), `operational/erp-plugin-peer-review-2026-12-03.md` (ADR-055), `active/master-roadmap.md` section 7i, ADR-064, `active/status.md` 2026-12-09.

## 1. Provenance and evidence quality

- **Meeting 2026-12-09** (DreamPoint / APROS; Leo is named only for point 8). Source = owner's informal notes (section 2). They are NOT a transcript and NOT a written API guarantee. Speakers are mostly NOT identified. Only (a) statements the note explicitly marks "Klijent" (points 6, 7) are client business statements and (b) point 8 (Leo, owner clarification) is an explicitly attributed APROS statement. Every other statement is labelled "meeting statement - speaker not independently established" and is NOT automatically attributed to APROS (owner review 2026-12-09).
- **Confirmed participants (owner, 2026-12-09):** Leo (APROS representative), Marin (DreamPoint representative and client), project owner / developer (DreamPoint B2B technical representative, author of the notes). Individual speaker attribution of the notes stays unestablished except where stated below; the meeting is concluded.
- **Eight-topic numbering** used here is the numbering of the consolidated document `DreamPoint_B2B_APROS_tehnicka_pitanja_2026-12-03.docx` (sent 2026-12-04, exact text NOT accessed; topic list known from `apros-question-validation...` section 17): (1) order identity, (2) item prices / discounts / VAT, (3) payment and shipping identifiers, (4) articles 53084 / 53085, (5) partner list completeness and identity, (6) partner to country price list, (7) empty / incomplete responses and delivery locations, (8) production API. The 2026-11-24 seven-question version stays historical.
- **API v1.1** read in full (15 pages) and compared by text diff with v1.0 (11 pages). SHA-256 (originals unchanged): v1.1 `89a908cb7d98d78f...`, v1.0 `45002526b3a130d8...`. Git status (observed, administrative follow-up only): v1.0 reportedly tracked, v1.1 reportedly untracked, neither covered by an existing exclusion rule. Nothing was changed (`.gitignore`, tracking, files); any repository publication or exclusion decision needs separate owner authorization.
- **Questionnaire source - VERIFIED (owner, 2026-12-09, evidence supplied by ChatGPT, NOT retrieved by Claude Code):** `https://docs.google.com/document/d/1ck0M8FohThON1Bj3juXyL1l1sNzN6xXv/edit`. The URL first supplied (`...FohON...`) contained a typo and returned HTTP 404; the identifier recorded on 2026-12-04 is the correct one (supersedes the "identifier differs / not established which is correct" note). Verified metadata: title `DreamPoint_B2B_APROS_tehnicka_pitanja_2026-12-03.docx`, created 2026-12-03, last modified 2026-12-09 12:08 CET, all eight numbered questions present, question 6 annotated "Done". ChatGPT compared the current content with the eight-topic resolution matrix and found no material discrepancy in question coverage. LIMITATION PRESERVED: the revision at the exact time of transmission to APROS is NOT independently verified. No further retrieval required.
- Unavailable: the exact text of the sent consolidated document, a transcript, production data. Not invented.

## 2. Original owner notes (preserved, informal)

1. Imaju istu bazu ali svi orderi dobiju jedinstveni identifikator, znaci u tom smislu je dp b2b nezavisan od jeke. Jednom kad dodje u sustav, APROS ne zna da li je doslo do prekida, sama komunikacija nije vratila broj erp narudzbi: nema pouzdanog sistema, moze se implementirati na nivou erpa po potrebi ali za sada nece biti implementirana osim ako se u buducnosti ne pojavi vise takvih edge caseova.
2. Uvek ima jedinicna cena bez pdv-a, ona nikad ne sme ukljucivati rabat, jer se rabat dodatno iskazuje, ta cena nije sa ukljucenim rabatom. Koje vrste partnera postoje: podaci u endpointu partnerList + partner legal form, a zatim drugi koji kupi podatke iz legal form.
3. Jeka je sama za sebe po ovim pitanjima, iz jeke ne smemo koristiti. Oni interno znaju popis partnera za slanje; mi trebamo odrediti prag nakon koga se placa dostava; sifra ista kao za sve ostale dostave, nema razlika u odnosu na b2b, sve ide preko jedne sifre.
4. Problem na nivou klijenta (dreampoint), APROS nema veze s tim; poslati klijentu koja su ta dva artikla pa ce on srediti.
5. Nema stranicenja, sve odjednom se uvek salje. Partner novi OIB = potpuno novi ID ("ukljucen"), i history; ako se samo aktivira/deaktivira ostaje sve isto, vidjet ce i stari history. Svet medija ima svoje ducane, produznice, nema dostavnu lokaciju; nema niti jednog primatelja, sve saljemo na jednog primatelja; ako nema delivery location onda se delivery location smatra adresa od partnera; na webu isprogramirati sa partner da povuku podaci umesto partner delivery.
6. Klijent: edge case, za sve drzave imamo vec napravljene cjenike, a ako se desi to cemo svakako iskomunicirati.
7. Klijent: postoji mogucnost za brand rabat kupcu po brendovima; kupcu damo generalni rabat za sve artikle, ne na brand discount listu, vec na stavci rabat, rucni unos s nase strane poslovni partner, ima opcija rabat.
8. (Owner clarification, Leo) Sandbox and production use the same API URL; the same API key stays valid; no webshop-side configuration change; APROS separates sandbox/production databases internally; on request via DreamPoint, APROS activates production DB access on their side. NOT requested, NOT authorized.

Interpretation notes: point 5 mixes topic 5 (partner list) and topic 7 (delivery locations); point 2 second sentence concerns partner classification (VAT); point 7 is a general-discount business topic, not the original topic 7.

## 3. API v1.0 to v1.1 difference matrix

Method: normalized text diff of both PDFs. Everything else is byte-for-byte equal in content.

| Item | v1.0 | v1.1 | Class |
|---|---|---|---|
| Cover / version | "Verzija 1.0" (p. 1) | "Verzija 1.1" (p. 1) | documentation |
| Intro (p. 2) | all endpoints GET, no extra headers | GET for catalogues; `order/create` POST with `Content-Type: application/json` | newly documented existing capability (already used since 2026-09-22, order #23358 ERP 4244) |
| 13 catalogue / partner GET endpoints (pp. 2-11) | present | present, identical fields and examples (articleList table only re-flowed, p. 3) | unchanged; no pagination, query or error contract added |
| `paymentTypeList/get` (p. 12) | absent | `paymentTypeId` int, `title`; examples 1 "Transakcijski racun", 2 "Karticno placanje" | newly documented dictionary; example IDs, NOT configuration |
| `shippingMethodList/get` (p. 12) | absent | `shippingMethodId` int, `title`; examples 1 "Dostava na adresu", 2 "Preuzimanje u poslovnici" | newly documented dictionary; example IDs, NOT configuration |
| `order/create` request head (p. 13) | absent | `number` int unique, "used for duplicate control"; `date` YYYY-MM-DD; `partnerCode`; `partnerDeliveryLocationId` int = `recipientCode`; `paymentTypeId`; `shippingMethodId`; `shippingNote` optional; `items` | newly documented; billing*/shipping* address fields sent by the exporter are NOT in the document (undocumented, tolerated) |
| `order/create` items (pp. 13-14) | absent | `position`, `productId` (article or variation), `code`, `title`, `note` optional, `priceWithoutVat` "unit price without VAT", `vatRate`, `priceWithVat` "unit price with VAT", `discountPercentage` "discount on the item in percent", `quantity`, `amount` "total item amount with VAT"; both examples have discount 0.0 | newly documented; discount arithmetic NOT specified |
| Idempotency (p. 12) | absent | "idempotent on `number`; re-transfer of an imported order returns an error and does not create a duplicate" | documented guarantee (duplicate prevention only) |
| Success response (p. 14) | absent | array, one record per created ERP document: `numberWeb`, `numberErp`, `warehouseId`; several records for several warehouses | documented; example has 4 documents |
| Error response (p. 15) | absent | `[ { "result": "Error", "message": "WEB order 99991 has already been imported into the ERP system with number 1168." } ]` | documented for the duplicate case only; one number although 4 documents exist in the p. 14 example |
| HTTP status codes, other error cases, timeouts, rate limits, GET error contract | absent | absent | still undocumented |
| Production vs sandbox | absent | absent; base URL still `tockasna-b2b-api.zgdata.hr` (template name of another partner, API key as path parameter) | still undocumented; resolved only by meeting point 8 |

## 4. Resolution matrix, eight original topics

Classes as defined by the owner's task. "R" = responsible party.

| # | Topic / sub-question | Evidence | Reconstructed answer | Class | R / next |
|---|---|---|---|---|---|
| 1a | Does APROS recognise a resubmission; which value | v1.1 p. 12-13, p. 15; meeting 1; code `order.php:601` sends `(int) $order->get_id()` | by `number`; duplicate returns an Error and creates nothing | ANSWERED BY API DOCUMENTATION V1.1 | none |
| 1b | Uniqueness scope vs JekaaStore (same DB) | meeting 1 ("unique identifier; independent of Jeka"); peer review 2.1 (collision risk) | APROS states the two shops are independent; the exact namespace rule (per API key / source or global) is stated informally only | ANSWERED - MEETING STATEMENT, SPEAKER NOT INDEPENDENTLY ESTABLISHED (scope not documented in writing) | residual: observe at first production verification; no question (owner rule) |
| 1c | What the API returns on duplicate | v1.1 p. 15 | Error + message containing ONE ERP number | ANSWERED BY API DOCUMENTATION V1.1 | multi-document completeness NOT proven by it |
| 1d | Does the API return the ERP number | v1.1 p. 14; ERP 4244 (2026-09-22) | yes, on success, per document | ANSWERED, COMBINED EVIDENCE | none |
| 1e | Safe recovery after a lost response | meeting 1: no reliable mechanism; ERP-side recovery possible but DEFERRED | no recovery of the original response | DEFERRED BY APROS | A2-B stays manual-only; not to be requested again unless owner changes scope |
| 2a | Unit price vs discount | meeting 2 (APROS technical statement); v1.1 p. 13 field table | `priceWithoutVat` = unit price WITHOUT VAT and WITHOUT discount; discount is shown separately | ANSWERED - MEETING STATEMENT, SPEAKER NOT INDEPENDENTLY ESTABLISHED + DOCUMENT (field names) | INTERNAL IMPLEMENTATION REQUIRED (7.2) |
| 2b | Gross price / `amount` semantics with discount | v1.1 examples have discount 0 only | NOT established whether `priceWithVat` and `amount` are before or after discount | PARTIALLY ANSWERED | PRODUCTION / SANDBOX VERIFICATION REQUIRED (one controlled order, needs authorization) |
| 2c | VAT 0 / exemption representation | meeting 2 (partner types via `partnerList` + legal form); v1.1 p. 10-11 | partner type comes from `partnerLegalFormCode` (1, 2, 8, 106 EU, 111 third countries are examples); how an exempt order line must look is NOT stated | PARTIALLY ANSWERED | gate `dp_erp_vat_exempt_zero` stays OFF; verify at QA |
| 3a | Jeka mappings reusable | meeting 3 | NO; JekaaStore identifiers must not be used | ANSWERED - MEETING STATEMENT, SPEAKER NOT INDEPENDENTLY ESTABLISHED | revokes "confirmation candidates" in section 2 of the 2026-12-03 document |
| 3b | Identifier set for payment / shipping | v1.1 p. 12 dictionaries | obtainable through `paymentTypeList/get` and `shippingMethodList/get` (read-only GET; not run) | ANSWERED BY API DOCUMENTATION V1.1 | A11 mapping after authorized GET |
| 3c | "Common code, everything through one code" | meeting 3 | AMBIGUOUS: could be `shippingMethodId`, a delivery-article `productId` (exporter uses a shipping article from the `id:productId` mapping, `order.php:588-592,704`), or an article `code` | AMBIGUOUS MEETING NOTE, NOT CONFIRMED | resolve from the dictionary and article catalogue during A11; do not invent |
| 3d | Free-shipping threshold | meeting 3: "we determine the threshold" | business decision stays with DreamPoint; 2026-12-07 client rates (HR below 200 EUR, SI tiers) NOT reversed | CLIENT DATA / DECISION (ADR-062 unchanged) | DreamPoint |
| 3e | Own Zagreb delivery handling | not addressed by the notes | unresolved | NOT ANSWERED | via 3c outcome |
| 4 | Zero wholesale price 53084 / 53085 | meeting 4; A12 RCA | DreamPoint data maintenance, not an API issue | ANSWERED - MEETING STATEMENT, SPEAKER NOT INDEPENDENTLY ESTABLISHED; CLIENT DATA CORRECTION REQUIRED | DreamPoint (message in section 9) |
| 5a | Complete list / pagination / limit | meeting 5 ("no pagination, always all at once"); v1.1 p. 10 | one response, no pagination | ANSWERED - MEETING STATEMENT, SPEAKER NOT INDEPENDENTLY ESTABLISHED + API DOCUMENTATION | none |
| 5b | Error / incomplete response signal | not addressed; v1.1 has none | undocumented | NOT ANSWERED | X4 fail-closed rules remain; HTTP/empty/abnormal-drop checks are internal |
| 5c | Partner identity | meeting 5 | DA to NE to DA keeps identity and history; new OIB = new partner with a new code; reuse of a code not mentioned | ANSWERED - MEETING STATEMENT, SPEAKER NOT INDEPENDENTLY ESTABLISHED (code reuse NOT explicitly ruled out) | X4-C may now be designed |
| 5d | Shared B2B e-mail | deferred 2026-12-03 | unchanged | DEFERRED | internal (X4 report-only) |
| 6 | Partner to country price list | owner decision 2026-12-09; meeting 6; targeted verification 2026-12-09 | WITHDRAWN. Client: price lists exist for all countries; exceptions will be communicated | WITHDRAWN, INTERNAL RESOLUTION | INTERNAL IMPLEMENTATION REQUIRED (7.7); never reopen externally |
| 7a | Empty `partnerDeliveryLocationList` valid | meeting 5 | yes, legitimate (example: a retailer with its own shops but no recipient) | ANSWERED - MEETING STATEMENT, SPEAKER NOT INDEPENDENTLY ESTABLISHED | INTERNAL IMPLEMENTATION REQUIRED (7.6) |
| 7b | Empty `countryPriceList` / `partnerBrandDiscountList` | not addressed | undocumented; importer protections exist (7.8) | NOT ANSWERED | internal, no external question |
| 7c | Distinguish empty from failed | v1.1 error example is `order/create` only | not generalizable | NOT ANSWERED | importer guards (7.8) |
| 8a | Production URL / key | meeting 8 (Leo) | same URL, same key, no change on our side | ANSWERED - MEETING STATEMENT, SPEAKER NOT INDEPENDENTLY ESTABLISHED | obsolete "send production URL/key" requirement SUPERSEDED |
| 8b | Production DB activation | meeting 8 | on request via DreamPoint, done on APROS side | ANSWERED; NOT REQUESTED | owner decision |
| 8c | Production data verification, customer migration, production order export | none | pending | PRODUCTION VERIFICATION REQUIRED; NOT AUTHORIZED | section 8 |

Chronology note: nothing in the 2026-12-03 document or its history is rewritten; withdrawn question 6 and answered question 8 are recorded here only.

## 5. General customer discount (separate topic, meeting point 7)

Establishes only: (a) a brand discount model exists (`partnerBrandDiscountList/get`, p. 8); (b) the client says a customer may instead receive one general discount for all articles, entered as a manual per-item discount (`discountPercentage`, p. 13) on the APROS side, not in the brand list. It does NOT state who enters it for web orders, the base, thresholds, stacking with brand/country prices, or customers.

Speaker: the note marks it "Klijent" (client business statement). Who performs the manual entry, where it is entered (APROS or webshop) and how it affects webshop orders is NOT established. Classification: CLARIFICATION OF AN EXISTING REQUIREMENT (the 2026-12-07 "additional discounts for two customers", `client-feedback-internal-resolution-2026-12-07.md`, still without customers / thresholds / base) combined with an APROS-side MANUAL business process. NOT a newly agreed webshop feature; NO implementation authorization; NO new estimate. Evidence-supported precedence only: country fixed price is final and takes no discount (ADR-001 Model C, `apros-pricing.php:928-953`); brand discount applies to the base price (`:955-973`). Order-value-based automatic discounts: not established.

## 6. Technical impact

### 6.1 Order numbering and recovery (A2-A / A2-B)
- `number` = WooCommerce order ID (`order.php:601`), native numbering (ADR-050) remains valid: APROS names the field a web order number used for duplicate control, and says shops are independent.
- A2-A lock, SENT / FAILED / AMBIGUOUS states and manual resend stay appropriate. `order.php:796` recognizes "already been imported" as success; v1.1 shows that message carries ONE ERP number while an order can have several documents (p. 14). A duplicate answer therefore proves "APROS holds this web order", not "all warehouse documents exist". Recommended: record it as "imported (duplicate), documents not reconciled" and not as full SENT; not a code change now.
- A2-B: duplicate protection is now documented, so a CONTROLLED MANUAL retry can be planned. Automatic retry is not requested (meeting: recovery deferred) and not authorized.

### 6.2 Pricing, discounts, VAT (current code, protected `uncle-dev-importer/order.php`, deployed copy in protected artifacts)
- `order.php:663` `priceWithoutVat = $line_total / $qty`, where the WooCommerce line total is already AFTER the `apros-pricing` brand discount; `order.php:640` then sends `discountPercentage = _apros_discount_percent` (and `:641-644` a coupon-derived fallback). Confirmed by code: the unit price is net of the discount and the discount is also sent, which contradicts the APROS statement (2a). Double-discounting risk is REAL unless APROS ignores the field (unverified).
- Example (EUR): base net 4.80, 15 %. Required by 2a: `priceWithoutVat` 4.80, `discountPercentage` 15. Current: 4.08 and 15 (would yield about 3.47 if APROS applies the discount).
- `priceWithVat` (`:664`, 674) is built from the discounted net plus tax; `amount` (`:677`) = discounted gross * quantity. How `priceWithVat` / `amount` must behave with a discount is NOT documented (2b) and must not be inferred. Foreign country price: fixed final net price, discount 0, nothing to separate. General customer discount: no webshop mechanism exists.
- VAT: `partnerLegalFormCode` is stored (`apros_legal_form_code`, `apros-pricing.php:615`) but NOT used in tax decisions. VAT exemption currently depends solely on a non-empty `apros_country_code` (`apros-pricing.php:1054-1063`) and, in the export, on gates OFF by default (`order.php:626-630`). Country of registration, price list and VAT eligibility are three distinct concepts; legal form alone is not sufficient (meeting 2 says the legal form decides the partner kind; the VAT consequence is not stated).
- Minimal corrective scope: split `priceWithoutVat` into pre-discount unit price + `discountPercentage`; resolve gross/amount semantics by one authorized sandbox order; tie VAT classification to legal form + country after DreamPoint confirms the rule; tests; QA on staging sandbox.

### 6.3 Payment and shipping (A11)
- Exporter defaults: `paymentTypeId` falls back to 1, `shippingMethodId` to 1 (`order.php:605-606`), mapping through `wc_erp_id_get_shipping()` / `wc_erp_id_get_payment()` (`:583-596`). These fallbacks are not confirmed identifiers. The 2026-12-03 Jeka candidates (payment 1, GLS 2, article 200, pickup 1) are NOT B2B configuration (3a). Example IDs on p. 12 are illustrative (note: v1.1 example "1 = Dostava na adresu, 2 = Preuzimanje u poslovnici" differs from the Jeka candidate "GLS 2, pickup 1"; therefore neither is trusted).
- Next: authorized read-only GET of both dictionaries on the sandbox, then owner-approved mapping. Two `flat_rate` instances still share one key (A11 limitation unchanged).

### 6.4 Zero-price articles (A12)
Closed RCA unchanged. Responsible party changes to DreamPoint (data). No price edited, no task reopened.

### 6.5 Partner sync (X4)
- Satisfied: no pagination / single snapshot; DA to NE to DA keeps identity; new OIB = new code. Together with the 2026-11-24 answers (only B2B = DA listed, disappearance = deactivation, e-mail = B2B e-mail) the identity prerequisites of X4-C are met.
- Not satisfied: no HTTP / incomplete-response contract, so completeness under failure is NOT guaranteed; an empty list can be valid only for a genuinely empty population. Keep fail-closed (never deactivate on a failed, empty, malformed or abnormally reduced response). Explicit "code is never reused" is not stated. A new identity is a new account; do not merge, do not move history; OIB change needs an administrative decision (report-only). X4 sync writes `apros_partner_code`, `apros_legal_form_code`, `_dp_x4_link_verified` only (`apros-pricing.php:614-616`), not address or country. Live and dry-run NOT authorized.

### 6.6 Delivery-location fallback
- Current checkout: zero locations BLOCK checkout with a message (`inc/checkout-delivery-location.php:124-132`; one location with no code also blocks, `:137-145`); 0/1 location shows no selector (`:60`). Exporter: falls back to the first location, else sends `partnerDeliveryLocationId = null` (`order.php:567-575,604`).
- Meeting: partner without locations legitimately exists; use the partner's address. Source of that address is not specified. Candidates: partner master data (`partnerList` address / city / postalCode, p. 10, not stored by X4) or the protected billing master address (X3 / registration). Recommended: billing master (already protected, `figma-alignment.md` section 53.7-53.9), no new data path; automatic application with a visible read-only address, no selectable duplicate.
- Export value when no `recipientCode` exists is NOT established (p. 13 only says the field equals `recipientCode`). Do not invent 0, null, empty or a synthetic code. Resolve by verifying the sandbox behavior of an omitted / null value with one authorized test order, or by the 2026-09-22 order evidence (order #23358 used a real location). Until then this half is BLOCKED.
- Impact: Classic and Blocks checkout validation, order-update hook, export payload; account address editing unchanged.

### 6.7 Country price lists
See the 2026-12-09 targeted verification (chat report; sources: `apros-pricing.php:270-324, 804-813, 928-981, 1054-1063, 1163-1207`, workbook 2026-11-09: HR 67, BA 15, SI 8, ME 6). Remaining: set `apros_country_code` for the 29 foreign customers and correct `billing_country` (importer sets `HR` unconditionally, `b2b-partner-importer.php:464`) as part of X3; no blind runtime fallback from unverified `billing_country`; VAT exemption coupling to be confirmed by DreamPoint as a statement. Location: X3 migration data step plus a small, separately authorized protected-plugin change only if the owner wants automation for future partners.

### 6.8 Empty and incomplete responses
The documented error object is `order/create` only. Existing protections from the ERP selective integration (ADR-055 addendum: transactional dataset replacement, shape validation, report-only on invalid records) are an INTERNAL RISK MITIGATION, not proof of an authoritative API completeness contract. The distinction between a legitimate empty response and an incomplete / failed one is NOT resolved (no documented GET error contract, no signal of incompleteness). X4 fail-closed behaviour and every activation gate stay as they are. No concrete importer deficiency was identified, importer not reopened.

## 7. Revised dependency matrix

| Task | Previous | New evidence | Revised | Remaining | Impl. possible | Authorized | Prod. activation needed | Estimate |
|---|---|---|---|---|---|---|---|---|
| A2-A | COMPLETE | v1.1 p. 12-15 | COMPLETE, unchanged | none | n/a | n/a | no | unchanged |
| A2-B | blocked on APROS idempotency | `number` idempotency documented; recovery deferred | PARTIALLY UNBLOCKED: manual controlled retry plannable; automatic retry not wanted | owner decision on manual retry scope | planning only | no | later | none new |
| A4 | PARTIAL / BLOCKED | empty locations legitimate; partner address fallback | UNCHANGED status; new requirement 6.6 | checkout fallback, export value | checkout part yes, export value no | no | no | in 7.9 |
| A11 | audit complete, inquiry deferred | dictionaries documented; Jeka reuse forbidden | BLOCKED to GET authorization | GET dictionaries, mapping, shipping article | after GET | no | no | existing (not re-estimated) |
| A12 | RCA complete | DreamPoint data | CLOSED investigation; client data correction pending | message to DreamPoint | n/a | n/a | no | none |
| X3 | conditional 6 h plan-only, blocked on production access | country source; same URL/key | BLOCKED on production data verification; adds country / `billing_country` step | export or production partnerList read | no | no | yes (read) | 6 h unchanged |
| X4-C | 3 h deferred | identity + no-pagination confirmed | PREREQUISITES SATISFIED for design; completeness contract still absent | fail-closed design | yes (design) | no | no | 3 h unchanged |
| X4-D | 1 h deferred | none | unchanged | none | n/a | no | no | 1 h unchanged |
| G2 | ERP/APROS QA, unknown scope | v1.1 payload fields | scope now includes payload semantics QA | after corrections | later | no | partly | unestimated |
| Pricing / order payload | unresolved API semantics | meeting 2 | corrective work identified | 6.2 | yes (code); 2b needs sandbox order | no | no | in 7.9 |
| Production readiness | blocked on URL/key | same URL/key | still blocked on activation request + verification | section 8 | n/a | no | yes | none |

Unchanged and intact: N-WBW1 (paused), N-PDP1, N-RSP1, Quick Order / Select2 Phase D (not authorized), INFRA-MDB1, A5 closed, all closed tasks.

## 8. Production activation and safety plan (future, NOT authorized, NOT requested)

1. Owner decides; DreamPoint (never Claude, never the owner directly, ADR-041) requests activation from APROS. Same URL and key, so activation changes the data behind every consumer simultaneously.
2. Before the request: inventory of everything that can use the key (local XAMPP, staging `dreampoint.b2b.uncledev.cloud`, importer and pricing imports through Action Scheduler / WP-CLI, the X4 partner sync gates, order export on `woocommerce_*` hooks). Staging is the only remote target; no production site exists (`project_no_production_env`).
3. Preconditions: all outbound gates verified OFF or paused on both environments (order export, X4 live/dry-run, importer cron); no test orders pending in the export queue; documented rollback expectation (the switch is NOT assumed reversible; coordinate with APROS and DreamPoint).
4. Immediately after activation: confirm the effective environment by a read-only comparison with a known sandbox-only artifact (agreed with DreamPoint), before any other call.
5. Controlled initial verification: read-only GETs only (partnerList count, delivery locations, price lists, 53084 / 53085, dictionaries). No order submission, no sync, no account creation until each is separately authorized.
6. Never use a test order on the shared URL once production is active. Staging checkout must remain disconnected from export until a deliberate sandbox switch exists (no second endpoint is documented; APROS simultaneous sandbox + production access is NOT assumed).
7. Supersession: every earlier requirement "obtain a production API address and credentials" (roadmap 5b/7c topic 8, `apros-question-validation...` topic 7 / 8) is obsolete; production data verification stays PENDING.

## 9. Remaining internal scope and estimates (whole hours, internal, UNAPPROVED, no billing classification)

| Item | Hours | Notes |
|---|---|---|
| Order payload price semantics (undiscounted unit price + discount, VAT classification wiring, tests, one authorized sandbox order for amount/gross semantics) | 5 | corrective; covers risk 6.2 |
| Delivery fallback to partner address: checkout + order-update hook + tests | 3 | export value for "no recipient" excluded |
| Export `partnerDeliveryLocationId` for no recipient | 1 | only after the value is established by sandbox evidence; BLOCKED |
| Country automation + `billing_country` correction | 0 to 2 | the data step belongs to X3 (6 h unchanged); the 2 h plugin-side option only if automation is wanted; no duplicate counting |
| A11 dictionaries + mapping | existing | not re-estimated; needs GET authorization |
| A2-B manual retry | not estimated | owner scope decision first |
| X4-C / X4-D | 3 + 1 (unchanged) | |
| General customer discount | not estimable | requirements missing |

**Presentation correction (owner review 2026-12-09):** the 9 h (+ up to 2 h optional) is a PARTIAL internal corrective estimate, NOT the total remaining ERP integration effort. It covers only the three itemised rows above (payload price semantics, delivery fallback, country automation option).

UNESTIMATED / UNRESOLVED (no sufficient evidence, no estimate created): duplicate-response handling and ERP document reconciliation (a duplicate answer carries one ERP number, p. 15); potential VAT logic corrections (legal form / country / exemption representation); A11 payment and shipping mapping (dictionaries not yet read); A2-B controlled manual retry; G2 final ERP integration verification; general customer discount; export value for a partner without recipient.

Preserved unchanged: approved partial remaining X3 6 + G6 4 + G7 6 = 16 h plus Quick Order 25 h as recorded. Quick Order / Select2 TECHNICAL estimate breakdown: Quick Order variable dropdown 25 h + C.2 Select2 enhancement 6 h + Select2 modernization 6 h = 37 h; the additional 12 h (6 + 6) commercial classification remains UNDECIDED. Technical estimates are neither approved billable hours nor measured effort. The 9 h is not added to any budget and has no billing classification.

## 10. Genuinely unresolved (external) and why not obtainable internally

1. Gross price / `amount` semantics with a discount (2b): not in v1.1 (examples discount 0), only verifiable by a sandbox order or via DreamPoint if the owner prefers. Resolve during authorized QA first.
2. `partnerDeliveryLocationId` when no recipient exists (6.6): not in v1.1; resolve by the same authorized test or existing order evidence before asking.
3. VAT exemption representation (2c) and which of `shippingMethodId` / article `productId` / `code` is the "common code" (3c): resolve from the dictionaries and sandbox test first.

Nothing else is proposed externally. No new questionnaire. Question 6 stays withdrawn, no production URL/key request, no request for the lost-response recovery.

Client notification (NOT sent; DreamPoint channel). Croatian, text fixed by the owner 2026-12-09:

> Sukladno današnjem sastanku, molimo vas da provjerite veleprodajne cijene sljedećih artikala, za koje APROS API u testnom okruženju vraća vrijednost 0,00 EUR:
>
> - Šifra artikla: 53528N (APROS ID: 53084)
> - Šifra artikla: 53535N (APROS ID: 53085)
>
> Molimo da provjerite i po potrebi ispravite veleprodajne cijene navedenih artikala u APROS-u.

No claim about current webshop display behaviour is included (earlier draft sentence removed as unverified).

## 11. Verification limitations
- v1.1 text extracted by `pdftotext`; page numbers match the 15 PDF pages; no visual check of layout.
- Code read from the protected artifact copy `~/dreampoint-protected-artifacts/erp-selective-20261207/work/` (ADR-055 addendum: deployed content); no staging hash comparison.
- No runtime evidence, no database, no APROS call, no staging or production access.
- The questionnaire's current content is verified by ChatGPT (see section 1); the historical revision sent to APROS, the exact transmission timestamp and the meeting wording (informal notes, no transcript) remain unverified.

## 12. Boundaries
Not authorized and not done: code or plugin change, DB change, API request, staging/production access, activation, order, sync, gate change, Git operation, external communication.

## 13. Administrative closure (2026-12-09)
**DREAMPOINT B2B — APROS / CLIENT MEETING 2026-12-09 — API V1.1 CONSOLIDATION COMPLETE / OWNER REVIEW ACCEPTED / QUESTIONNAIRE SOURCE VERIFIED / TECHNICAL IMPACT ASSESSED WITH DOCUMENTED LIMITATIONS / DOCUMENTATION TASK CLOSED / IMPLEMENTATION AND PRODUCTION ACTIVATION NOT AUTHORIZED**

The closure applies only to the meeting consolidation, the API documentation assessment and the associated documentation task. It is NOT completion of the ERP integration and NOT authorization of any technical work. Unchanged: question 6 WITHDRAWN, question 8 ANSWERED (same URL / key), production database activation (performed by APROS on a request coordinated through DreamPoint) NOT REQUESTED / NOT AUTHORIZED, production data verification and customer migration PENDING, lost-response recovery DEFERRED BY APROS, safety gates unchanged, general discount implementation not authorized, empty-vs-incomplete response distinction UNRESOLVED, zero-price articles = DreamPoint data task (client message prepared, NOT sent), estimates and commercial classifications unchanged (9 h + 2 h partial; QO / Select2 25 + 6 + 6 = 37 h, additional 12 h undecided; unestimated items unestimated), PDF Git status = separate administrative follow-up.

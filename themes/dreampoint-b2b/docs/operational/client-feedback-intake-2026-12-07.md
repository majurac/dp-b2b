# DreamPoint B2B - Client Business Requirements and Customer Bucket Data - 2026-12-07

**Status:** SOURCE REVIEW COMPLETE / REQUIREMENTS RECONCILED / DOCUMENTATION ONLY / AWAITING OWNER REVIEW. No implementation, runtime, database, staging, ERP, Git or customer action was performed. Nothing in this record is an authorization.
**Confidentiality:** no customer names, partner codes, OIB values or per-customer restriction text are reproduced here. Source files stay LOCAL ONLY (excluded from Git via `.git/info/exclude`).
**Provenance:** DreamPoint business answers. They are NOT formal APROS / ZGData technical answers; the consolidated APROS technical question document (ADR-054) remains AWAITING APROS RESPONSE. DreamPoint remains the only channel to APROS / ZGData (ADR-041).

## 1. Sources (verified, unchanged)

Directory `docs/reference/client-apros/2026-12-07/` (local only):

| File | Size | Inspection |
|---|---|---|
| `DreamPoint_B2B_poslovni_zahtjevi0212.docx` | 57,346 B | All 50 paragraph / list lines read from `document.xml` with run-level colour. Black = our original text; red `EE0000` = DreamPoint answers (the same colour convention as 2026-11-24). One embedded image (`word/media/image1.png`) viewed. No tables, macros, comments or external links. |
| `WHS B2B Kupci bucketi 0312.xlsx` | 23,407 B | Both worksheets, shared strings, styles, fills, dimensions parsed from the package XML. No formulas, hidden rows, comments, macros or external relationships. Only metadata parts (SharePoint custom XML) were ignored. |

The Word document was created 2026-12-02 and is an answered copy of our questions (e-mail "odgovori na dodatna pitanja i preostale potvrde"). Formatting matters: the questions are black, the client's answers red. Plain-text extraction alone would mix them.

## 2. Workbook findings (aggregate)

**Structure.** Sheet `List1` (A1:D97, autofilter): A = customer "name (four-digit code)", B = bucket, C = unlabelled marker, D = header "VIDLJIVO B2B" (visible in B2B). Sheet `Opis bucketa B2B` (B1:H13, title "B2B SEGMENTACIJA KUPACA IZIPIZI") = the five bucket descriptions.

**Population.** 96 rows, 96 unique four-digit codes, none missing, none duplicate, no row without a bucket. Buckets: FULL-RANGE 59, SUN ADULT & CHILD 18, CHILD 11, CUSTOM OFFER 7, SPORT 1.

**Versus the 2026-11-09 workbook** (`docs/client-input/customer-buckets/`): identical code set, identical bucket for every customer, identical name labels (0 differences). It is the SAME population, not a revised one. Dropped in the new file: the country column and the purchase-history columns (Reading, Screen, Sun Kids, Active line, Sun, Sleeping, ACC). Added: column C marker and column D. Consequence: the new workbook cannot be used to derive a customer's country or price list (the old one could); that link must still come from APROS (`countryPriceListCode`, open APROS question).

**Column C.** The marker `*Commission` appears on 5 customers (4 FULL-RANGE, 1 CUSTOM OFFER). It has no header, legend or explanation anywhere in the files. NOT interpreted; open question.

**Bucket sheet vs the confirmed A14 rules.** The five descriptions match the client rules of 2026-11-24 and the configured buckets (SUN ADULT & CHILD = SUN ADULT, ACTIVE LINE, SUN CHILD, whole ACCESSORIZE; SPORT = ACTIVE LINE only; CHILD = CHILD + CHILD ACCESSORIZE; FULL-RANGE = everything offered; CUSTOM OFFER = manually assigned products from agreed categories). Trivial normalization only: trailing space in the header `BUCKET ` and in the value `Bucket CUSTOM OFFER `.

**Column D (CUSTOM OFFER only).** Populated for exactly the 7 CUSTOM OFFER customers (all seven expected customers are represented, none elsewhere). 6 distinct texts (two customers share one). Format is FREE TEXT, one cell per customer. It is NOT a structured article list: no article codes, no parent product identifiers, no variation identifiers, no SKU. The text names:
- product lines / categories (ACTIVE LINE, SUN ADULT, SUN POLARIZED, READING, SCREEN, Accessorize, CHILD age bands 0-3Y / 3-5Y / 5-7Y / 7-11Y, a "Winter capsule");
- model letters (#C, #D, #E, #H, #L, #M, #ROAD, #SPEED, #GLACIER, #CLIFF, #Journey);
- colour lists per model, and "additional colours" per model.

Granularity: 6 of the 7 customers are restricted at COLOUR level within a model (a subset of colours of a product line); 1 of the 7 is restricted at model / line level ("only Journey, all colours") plus whole lines. Several customers also have whole-line "sve vidljivo" entries (ACTIVE LINE, SCREEN, Accessorize).

**Ambiguities inside column D (not resolved, not mapped):** colour spelling variants and duplicates (case differences "Light tortoise / Light Tortoise", a colour listed twice in one list, a stray character before one colour, "Kaki Green" vs "Glossy Kaki"); "Accessorize" spelled three ways; "Winter capsule" and the model letters have no stated mapping to catalogue products; the READING "additional colours" are separate from the main list; whether "sve vidljivo" covers only current products (the client says new ones are approved separately). No customer assignments overlap or conflict (one bucket per customer, no duplicates).

## 3. CUSTOM OFFER readiness and requirement gap

**What exists (ADR-046, A14, verified in code this session):** `custom_offer` visibility is a per-user allow list in `wp_dp_product_access` keyed by PARENT product. A variation inherits its parent's decision (`class-access-guard.php`, "A variation is evaluated as its parent product"); the admin screen (`custom-offer-admin.php`) states that assignments are parent-product level and does not accept variation IDs; Quick Order and cart enforcement evaluate the parent.

**Gap:** the workbook requires COLOUR-level (variation-attribute-level) visibility for 6 of 7 customers. The current engine cannot express "model X only in colours Y and Z". Converting such a requirement into whole-parent access would silently over-grant (the customer would see and buy colours not agreed). That MUST NOT be done silently. Meeting the requirement means a new, unestimated, unapproved extension touching: the access table (variation or attribute dimension), the SQL visibility filter, the access guard, the REST / Store API scrubbing, Quick Order (the new dropdown model must then hide disallowed colours, and the sync must reject them), cart / checkout guards and the admin UI. NOT scoped, NOT estimated, NOT approved.

**Mapping inputs still missing:** (1) how a model letter maps to a catalogue parent (not inspected in this task, no staging or database access; the earlier matrix records 72 IZIPIZI products and category-level mapping only); (2) whether the colour names equal the stored `pa_boja` terms (not inspected); (3) a normalized colour vocabulary (variants above); (4) the "Winter capsule" definition; (5) whether a NEW colour of an already approved model counts as a "new collection" that needs separate approval (the client answered only for "new collections and the like within the same category").

**Client decision recorded (red text, section 1 of the Word file):** "Ok" - newly added articles inside an approved category (new collections and similar) are approved SEPARATELY; the article / customer list is sent in a separate table (= this workbook column D). This is compatible with the existing design (explicit per-product allow rows, no category ceiling, no automatic grant for future products) and confirms ADR-041 / the 2026-11-24 answer. It does not by itself settle point (5).

**Estimate:** the provisional 5 h "CUSTOM OFFER assignment" figure (unapproved) was derived assuming parent-level assignment from product lists. With colour-level data it is NOT reliable: it would cover at most the 1 model-level customer and whole-line entries. It must be reassessed after an engine decision; no new figure is proposed (scope not established). It stays UNAPPROVED.

## 4. Reconciliation by topic

Classification key: **C** explicitly confirmed business decision; **D** newly supplied implementation data; **P** client preference; **Q** client question needing our answer; **N** newly requested functionality; **R** clarification of an existing requirement; **T** unresolved technical dependency; **X** potential conflict.

| # | Topic | Client statement (summary) | Class | Reconciliation / consequence |
|---|---|---|---|---|
| 1 | Promotional price lists | Agrees to leave them to the next phase | C | Matches the 2026-11-24 owner decision (X2 deferred). No change. |
| 2 | CUSTOM OFFER list | Table with 7 customers sent (column D); new articles in an approved category approved separately | D + C | See section 3. Data present but unstructured; colour-level gap; estimate reassessment needed. |
| 3 | Display stands (E14) | Two directions; Option 1 preferred; "not necessary for the first phase" | P + C(scope) | Not a launch blocker (section 5). |
| 4 | Reservation duration | 60 min is short; asks what happens at expiry | Q + P | Factual answer in section 6; potential future change request; NOT approval to change. |
| 5 | Country price lists | HR: one list, customer-specific discount in APROS; SI / BA / ME: one list per country; 2 customers get an extra discount above an order amount; asks manual-in-APROS vs automatic-in-B2B | R + Q | Section 7. The 3 % / EUR 10,000 text is an example only. |
| 6 | Order history | Asks whether orders only or also final invoices from APROS | Q (+ N if yes) | Section 8. |
| 7 | 96 customer accounts | "Ok, hvala" to pre-creating accounts for all 96 | C | Already decided (ADR-041, owner 2026-11-24); same population (section 2). X3 scope and dependencies unchanged. |
| 8 | Shipping | GLS < EUR 200 outside Zagreb EUR 6; Zagreb free; pickup free; Slovenia tiers 8 / 10 / free | D (+C for HR) | Section 9. Replaces the interim 4.99 values only after owner decision. |
| 9 | Order number / data | No existing format; consistent across brands preferred; order number, customer contact, OIB required; contact person not required; recipient when different; nothing entered by the customer | C + R + X | Section 10. |

## 5. Display stand documentation (E14)

Recorded client wording (red): **Option 1** = one common document signed and stamped by the director, uploaded on the customer profile, with a sentence that the stand list is on the B2B profile; the partner confirms agreement with one click; stands are assigned to each partner in APROS and "should be linkable automatically"; the administrator must be able to change stands manually and every change must be sent to the partner for approval. **Option 2** = no APROS link, each document separate and prepared internally per partner ("a lot of manual work"). Option 1 "would be great if ready immediately, but is not necessary for the first phase".

Decision recorded: **not a mandatory launch blocker** (client statement, class C for scope; P for the option). E14 stays REGISTERED / NOT STARTED, P3. Unresolved dependencies: whether APROS exposes assigned stands and through which endpoint / partner association (NOT assumed; not in the known API reference); manual-override semantics; confirmation and change-history storage; the document content and owner (the existing declaration template `IZJAVA O VLASNIŠTVU I OBVEZI POVRATA.docx` + Appendix 1); the bundle plugin's stand model (`display-stand-use-case-analysis.md`) is a separate concern. Not implemented, not estimated.

## 6. Reservation duration (A5 preserved)

Client: the proposed fixed 60 minutes from the first reservation, not reset by later adds, is not fully clear; asks whether a new 60 minutes starts at expiry with the items still reserved; says 60 minutes is "quite short" for partners with large orders who are interrupted, and wants a process where partners need not re-add items.

**Verified current behaviour (A5, ADR-056 / 058 / 059, `operational/a5-reserved-stock-pro-verification-2026-12-01.md`; Reserved Stock Pro 1.5.0, `reserved_stock_pro_keep_expiration` = true):**
- One fixed 60-minute window starts with the first reservation; adding products, changing quantities, removing, re-adding, page navigation or a second tab do NOT extend or reset it. No automatic renewal.
- At expiry every reservation row expires together; stock becomes available to other customers immediately (expired rows are excluded from availability).
- The expired lines are REMOVED from the cart (next non-AJAX request, or by the Quick Cart reconciliation of ADR-056) and the customer sees the expiry message ("Vaša rezervacija je istekla" empty-cart state). A new 60-minute window starts only when the customer adds a product again. Items do NOT stay in the cart and are NOT automatically reserved again. There is no saved-cart / cart-recovery feature.
- During checkout an expired reservation makes checkout fail (cart empty).

Distinctions for the client reply: stock reservation duration (60 min, fixed) vs cart contents (removed with the reservation) vs expiry (releases stock) vs possible future features (a longer window, a warning with extension, saved order / saved cart, "reserve again" action) vs possible change of duration. The 10-minute warning exists (ADR-058).

Status: A5 stays COMPLETE (administratively closed). The client's concern is a POTENTIAL FUTURE CHANGE REQUEST, not approved, not estimated; any change needs separate evaluation (RSP setting vs custom code, stock-hold impact on competing partners, owner approval). Do not promise that cart contents survive expiry.

## 7. Country pricing and additional discounts

Recorded: IZIPIZI - Croatian customers share one country price list with a customer-specific discount assigned in APROS; customers in Slovenia, Bosnia and Herzegovina and Montenegro share the list of their country; two customers receive an additional discount assigned MANUALLY for orders above a threshold. The client asks whether, after we confirm such an order in APROS, they may assign the discount manually in APROS, or whether B2B should apply it automatically ("customer A: all orders above EUR 10,000 get 3 %, applied immediately").

Classification: R (confirms the country-list model, ADR-001 / Model C and `partnerBrandDiscountList`) + Q. The EUR 10,000 / 3 % figure is an EXAMPLE and is NOT a confirmed rule and NOT an implementation requirement.

Missing information: exact customers (2); thresholds; percentages; calculation base (net / gross, before / after existing discounts, per order or cumulative, per brand); interaction with the partner and brand discounts already computed by `apros-pricing` (protected plugin); what APROS does at order confirmation (does it recalculate prices, can a discount be added afterwards, does the confirmed document replace the B2B total); whether the customer must see the discount in B2B before ordering. Dependent open APROS questions: partner-to-country-price-list mapping (`countryPriceListCode`, ADR-054 topic 5) and order-confirmation price behaviour. Pricing architecture and protected ERP plugins unchanged; nothing built.

Reconciliation note: the manual-in-APROS option introduces NO B2B change but leaves the B2B total different from the final APROS price (accepted?) - owner / client must decide; the automatic option is new pricing functionality (N) with unknown scope.

## 8. Order history and final invoices

Current documented functionality: "Moje narudžbe" (`inc/my-account.php`, native WooCommerce account orders) lists ONLY orders placed in the webshop (WooCommerce orders). Business context already recorded: payment is not made in B2B, orders go to APROS and the invoice is e-mailed later to the customer (ADR in `decisions.md` section "Payment / BACS", 2026-11).

APROS API: the known ZGData reference (`docs/reference/API dokumentacija - Dreampoint - B2B integracija.pdf`, summarized in `decisions.md`) documents catalogue / partner / pricing GET endpoints plus order submission; NO invoice, document or order-status retrieval endpoint is documented. Do NOT assume one exists. Showing final invoices would be a NEW feature (N) depending on a new APROS endpoint (or document delivery), a data-association rule (order <-> invoice) and security (per-customer access). Not implemented, not estimated; to be asked of APROS via DreamPoint only after the owner decides it is wanted.

## 9. Shipping requirements (recorded exactly; client wording in red)

Croatia (client): GLS for orders **below EUR 200** outside Zagreb: **EUR 6**; Dream Point delivery **within Zagreb**: free; personal pickup: free. "This is for Croatia only." Slovenia (heading "CJENIK GLS SLOVENIJA"): **up to EUR 300**: EUR 8; **EUR 300 to EUR 800**: EUR 10; **EUR 800 and more**: free.

Compare with the interim configuration (ADR "Shipping (interim)", 2026-11-02, A4 / A11): GLS 4.99, "Osobna dostava - područje Zagreba" 4.99, pickup 0.00, status INTERIM / CLIENT APPROVAL PENDING. The client's values differ (GLS 6, Zagreb free); the interim methods map to `flat_rate:2`, `flat_rate:3`, `pickup_location:0`, and the ERP plugin keys by `method_id`, so the two `flat_rate` methods share one ERP key (A11 limitation, unchanged).

Not stated / ambiguous (do NOT resolve silently):
- Croatia at exactly EUR 200 and ABOVE: the text gives only "below 200"; whether GLS is free at 200+ (implied but not stated), or another price applies.
- Slovenia boundaries: "Do 300" (up to, inclusive?) and "300 do 800" overlap at 300; "800 i više" starts at 800 (so 800 is free; 300 is ambiguous).
- Thresholds before / after VAT, before / after discounts, and which amount (goods, incl. shipping).
- Definition of the Zagreb delivery area (the interim method also appears for a Bosnia and Herzegovina test postcode - recorded 2026-11-02).
- Bosnia and Herzegovina, Montenegro and other countries (no values given; the customer base includes SI / BA / ME).
- ERP shipping method identifiers and the shipping article (A11; APROS question topic 2, unresolved; Jekaa values are NOT B2B mappings).
- Whether the Zagreb own delivery and the Slovenia GLS tiers each need distinct ERP identifiers.

Implementation dependency: shipping zones / conditional rates (cart total tiers per country) are standard WooCommerce capabilities in principle, but nothing is configured or authorized; the ERP mapping depends on the APROS identifiers. NO shipping change was made.

## 10. Order number and order information

Client answers (red): there is no existing B2B order-number format; a consistent format across brands is preferred; the order must show **order number, customer contact data and OIB**; a contact person is NOT needed; a **recipient** must sometimes be indicated when different from the company address; the customer should enter nothing, "everything can be taken from APROS". The embedded example is an APROS-generated order confirmation ("Zaključnica"): number in the APROS format, place and date, payment method, contract number, reference model / number, creation time, shipping method, the customer block (name, address, country) and the OIB. Which elements are requirements and which merely appear in the example: the client states explicitly only number, contact data, OIB, (optional) recipient. Payment method, contract number, reference number, creation time and shipping method are present in the example but NOT stated as requirements. The example's identifiers are not reproduced here.

Reconciliation:
- **Order number:** ADR-050 (2026-11-27) retains native WooCommerce numbering, FINAL, with the APROS `number` = WooCommerce order ID. The client now states no required format and prefers consistency across brands. This does not contradict ADR-050; a cross-brand format would need a separate decision and would touch the A2-A export key (idempotency). No change.
- **OIB / contact person: potential conflict (X).** F1 / ADR-045 (2026-11-25) permanently excluded the VAT number from the checkout company card (no data source) and defined the contact person as the billing name. The client now says OIB is required on the order and the contact person is not. Ambiguity to clarify: "na narudžbi" may mean the order as shown by B2B (checkout card, thank-you page, order e-mail, My Account order) or the APROS order document (the example is APROS-generated, which already contains these data). If B2B must show OIB it must come from APROS partner data (`partnerList` tax identifier, ADR-036 uses `taxId`); the data source is not verified for this task. The previous "excluded" decision rested on the absence of a data source and is NOT overridden here; it needs an owner decision.
- **Recipient:** the checkout has the saved alternative shipping address / delivery location (A4 Option A, ADR-045; APROS delivery locations). A free-text "recipient" different from the company is not a known field; unclear whether the delivery-location name suffices. Open.
- **Source from APROS, nothing entered by the customer:** consistent with the existing partner / delivery-location approach; depends on partner data availability (X3 / X4 and the open production-access item).
- **ERP uniqueness (A2-B):** the order-number uniqueness / idempotency questions remain open with APROS (AP-06 NOT VERIFIED).
No order numbering, checkout field, e-mail template or ERP payload was changed.

## 11. Existing-customer migration (X3)

Client confirms accounts for all 96 customers ("Ok, hvala"). The workbook population equals the 2026-11-09 workbook (section 2). X3 scope (96 customers, ADR-041), the dependency on production APROS verification of partner codes / B2B e-mail, and the approved 6 h estimate are UNCHANGED. Production APROS access has NOT been supplied. No account was created, X4 stays inactive, no e-mail was sent.

## 12. Items answerable now vs needing analysis / APROS

**Answerable from verified existing functionality (draft only; owner reviews before anything is sent):**
1. Reservation expiry (section 6): after 60 minutes the reservations end together, the items leave the cart, no new 60 minutes start automatically, a new window starts with the next add; no cart recovery exists. We can describe the existing 10-minute warning.
2. Order history (section 8): currently only webshop orders; APROS invoices are not shown, and no invoice interface is documented.
3. Display stands: acknowledged, Option 1 recorded, not a launch blocker; list what we need (section 5).
4. Promotional price lists deferred; 96 accounts confirmed; the CUSTOM OFFER "new articles approved separately" rule recorded.

**Need internal analysis, owner decision or APROS clarification (not yet asked; DreamPoint relays):**
- CUSTOM OFFER: structured article lists (or a mapping of model letters / colours to catalogue items), colour vocabulary, Winter capsule definition, whether new colours of an approved model need separate approval, the meaning of the `*Commission` marker.
- Extra discounts: customers, thresholds, percentages, base, and whether manual APROS assignment is acceptable (APROS behaviour at confirmation).
- Shipping: the boundary and VAT / discount base rules, Zagreb area definition, other countries, Croatia above EUR 200, ERP identifiers (APROS).
- OIB / recipient: where the requirement applies (B2B screens vs APROS document) and the APROS partner data fields.
- Stands: whether APROS exposes assigned stands (APROS).
- Reservation: if the client still wants a longer or recoverable reservation after reading the factual answer, a separate evaluation.
Avoid re-asking what is already supplied (96 customers, bucket assignments, rules, country list model).

## 13. Proposed priorities and estimates (PROPOSAL ONLY; nothing approved or started)

**Can proceed without new input (existing approved scope):** Quick Order dropdown redesign closure (owner acceptance + Phase D; 25 h approved, see `quick-order-variable-dropdown-redesign-2026-12-07.md`); G6 4 h and G7 6 h (last); X3 6 h remains BLOCKED on production APROS access.
**Blocked / needs client or APROS:** CUSTOM OFFER assignment (data structure, colour-level gap); shipping rates (A4 / A11 identifiers and boundary rules); X4-C / X4-D (APROS); A2-B (APROS idempotency); invoice display; stand-to-partner link.
**Needs owner decision:** engine extension for colour-level CUSTOM OFFER (scope / estimate first); OIB display vs ADR-045; shipping configuration after the clarifications; extra discount approach; whether to raise a change request for reservation duration or stand documentation.
**New potential scope (unestimated, unapproved):** colour-level CUSTOM OFFER engine extension; automatic threshold discounts; APROS invoice display; stand documentation / acceptance flow; reservation-duration / cart-recovery change; cross-brand order number.
**Non-launch-critical (client statement):** stand documentation (Option 1), promotional price lists, invoices display (no statement; treated as optional).
Approved estimates unchanged: Quick Order 25 h; X3 6 h; G6 4 h; G7 6 h; known approved partial remaining (X3 + G6 + G7) = 16 h, excluding the Quick Order 25 h (it is separately approved, not yet in that figure). The provisional 5 h CUSTOM OFFER assignment needs reassessment (section 3) and stays unapproved. These are estimates, not measured effort.

## 14. Related records
`docs/active/customer-bucket-configuration-matrix.md`, `docs/active/customer-bucket-assignment-plan.md`, `docs/active/master-roadmap.md` (A14, A4, A5, A7, X3, E14, section 7e), `docs/decisions.md` (ADR-001, ADR-018, ADR-041, ADR-045, ADR-046, ADR-050, ADR-054, ADR-059, ADR-060, ADR-061), `docs/operational/a5-reserved-stock-pro-verification-2026-12-01.md`.

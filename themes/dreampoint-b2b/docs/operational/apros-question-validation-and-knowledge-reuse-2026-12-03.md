# APROS Question Validation & Cross-Project Knowledge Reuse — Consolidated Record (2026-12-03)

**Classification (owner, 2026-12-03):** APROS QUESTION VALIDATION & CROSS-PROJECT KNOWLEDGE REUSE — TECHNICAL REVIEW COMPLETE WITH DOCUMENTED LIMITATIONS / INTERNAL ALIGNMENT COMPLETE / CONSOLIDATED DOCUMENT SENT / AWAITING APROS RESPONSE (updated 2026-12-04 on owner confirmation, see § 18; the earlier state "prepared / alignment pending" is the historical EOD 2026-12-03 record in § 17; the 2026-12-03 documentation checkpoint itself is complete). (Final documentation reconciliation of ADR-037, ADR-041 and AP-06 completed 2026-12-03; see § 14.)

This classification covers only the question-validation and knowledge-reuse investigation. It does NOT mean that any dependent ERP task is complete, that production readiness is established, or that any APROS dependency is resolved. Nothing was sent to APROS / ZGData / DreamPoint. Decision record: `docs/decisions.md` ADR-054. Cross-references: `docs/active/status.md` (2026-12-03 entry), `docs/active/master-roadmap.md` § 7d.

Scope of this document: one canonical consolidated record of seven review stages. It is not a new audit. Owner decisions of this checkpoint: the investigation is closed with the limitations below; two further verification proposals (a sandbox GET for delivery articles 200 / 57238, and an aggregated Jekaa production check of `_erp_sync_status` messages) were NOT approved and are not needed before the APROS call.

---

## 1. Original questions (2026-11-24) — preserved unchanged as historical evidence

Source: `DreamPoint_B2B_APROS_tehnicka_pitanja_2026-11-24.docx` (Google document, text supplied by the owner 2026-12-03). The original text contains no use of the words "idempotency", "idempotentnost" or "snapshot" (earlier attributions of APROS's difficulty to such terminology were withdrawn). Summaries elsewhere (ADR-041, roadmap 5b / 7d) are secondary.

1. **Slanje narudžbi (order/create):** how APROS recognises a resubmission and which value is the unique identifier; what the API returns on resubmission; whether the API returns the created order identifier; which procedure APROS recommends if it accepts an order but the portal gets no response.
2. **Načini plaćanja i dostave:** available identifiers for `paymentTypeId`, `shippingMethodId`, and the delivery article (if delivery is transferred as a separate article) and how it is transferred.
3. **Artikli bez veleprodajne cijene:** "Za artikle 53084 i 53085 API trenutačno ne vraća veleprodajnu cijenu" and a request to check whether the prices exist and, if so, why they are not available via the API.
4. **Popis B2B partnera (partnerList/get):** complete list vs pagination / result limit; how an error or incomplete response is signalled; whether `partnerCode` is a permanent unique identifier never reassigned; whether a partner keeps the code after B2B deactivation and reactivation; whether one B2B e-mail may belong to several partners.
5. **Cjenici prema državama:** how APROS determines the `countryPriceList` of a partner, given that `partnerList/get` has neither country nor price-list identifier.
6. **Dostavne lokacije partnera:** an example `partnerDeliveryLocationList` response and whether a partner may have an empty list.
7. **Produkcijski API:** production API address and credentials via a secure channel for final data verification and partner linking.

## 2. Revised call questions

**REVISED CALL QUESTIONS — OWNER INTERNAL PREPARATION — NOT SENT.** These do not replace the original questions above; the original wording stays as the historical record. Nothing here has been communicated to anyone (ADR-041: DreamPoint coordinates all APROS / ZGData communication).

**1. Slanje narudžbi.** U postojećim integracijama u polju number šaljemo WooCommerce ID narudžbe. Ako APROS zaprimi narudžbu, ali webshop zbog prekida komunikacije ne dobije odgovor, možemo li sigurno ponovno poslati istu narudžbu? Na temelju kojeg podatka APROS prepoznaje da je narudžba već zaprimljena, u kojem je opsegu taj identifikator jedinstven i što tada vraća API?

**2. Plaćanje i dostava.** U postojećoj Jekaa produkcijskoj integraciji koristimo sljedeće identifikatore: Virman: paymentTypeId = 1. GLS: shippingMethodId = 2. GLS artikl dostave: productId = 200. Osobno preuzimanje: shippingMethodId = 1. Vrijede li isti identifikatori i za DreamPoint B2B? Kako trebamo evidentirati vlastitu dostavu DreamPointa na području Zagreba i pripadajući trošak dostave? *(Final commercial confirmation from DreamPoint is required before any proposed mapping is treated as approved.)*

**3. Artikli 53084 i 53085.** Za artikle 53084 (šifra 53528N) i 53085 (šifra 53535N) Jekaa produkcijski API je 27.11.2026. vraćao maloprodajnu cijenu 0, dok DreamPoint B2B sandbox API 03.12.2026. vraća wholesalePrice = 0. Jesu li njihove veleprodajne cijene definirane u APROS-u, što u ovom slučaju predstavlja nulta vrijednost i vrijedi li isto na produkcijskom B2B sustavu?

**4. Popis B2B partnera.** Budući da partner nestaje iz popisa kada mu se ukine B2B status, trebamo potvrditi da partnerList/get vraća kompletan popis aktivnih B2B partnera. Postoji li ograničenje broja rezultata ili straničenje te kako API signalizira grešku ili nepotpun odgovor? Ostaje li šifra partnera trajno ista, uključujući deaktivaciju i ponovnu aktivaciju B2B statusa, te može li se dodijeliti drugom partneru? *Rezervno pitanje:* Može li ista B2B e-mail adresa biti dodijeljena većem broju partnera?

**5. Cjenici prema državama.** Cjenike artikala možemo preuzeti putem API-ja. Postoji li u API-ju podatak koji povezuje konkretnog partnera s odgovarajućim cjenikom ili tu vezu trebamo definirati zasebno u suradnji s DreamPointom?

**6. Dostavne lokacije.** Može li aktivni B2B partner biti bez definirane dostavne lokacije i predstavlja li prazan rezultat endpointa partnerDeliveryLocationList valjano stanje?

**7. Produkcijski API.** Za pripremu korisničkih računa i završnu provjeru stvarnih podataka potreban nam je produkcijski API pristup. Koriste li Jekaa B2C i DreamPoint B2B istu APROS bazu i relevantnu ERP konfiguraciju ili postoje odvojene konfiguracije? Molimo dostavu produkcijske API adrese i odgovarajućih pristupnih podataka putem sigurnog kanala. *(Initial intended use: read-only data verification. No request for a new API permission system.)*

## 3. Assessment of the original questions

All seven topics have a legitimate technical basis; no complete topic was invented or unjustified. Preparation shortcomings (verified): (a) insufficient systematic reuse of existing Jekaa knowledge; (b) redundant subquestions (e.g. 1c "does the API return an order identifier" — answered by observation, 4244 on 2026-09-22 for order #23358, and by Jekaa production behaviour); (c) imprecise wording on the zero-price articles (the API returns 0, it does not omit the field); (d) DreamPoint commercial decisions mixed with APROS technical responsibilities (topic 5 mapping, topic 2 method selection); (e) payment / shipping questions that could have been more specific after reviewing existing Jekaa mappings.

Chronology rule: evidence is separated into available on 2026-11-24 and obtained later. Later evidence does not make a question retroactively an error.

| Evidence | Date | Before 2026-11-24? |
|---|---|---|
| Jekaa baseline analysis `docs/b2b-erp-plugin-analysis.md`, `docs/b2b-erp-adaptation-blueprint.md` | 2026-06-08 | Yes |
| Jekaa `order-duplication-apros-divzero-2026-09-12.md` (states APROS-side idempotency NOT established) | 2026-09-12 / 14 | **Yes — not referenced in any B2B document** |
| Jekaa APROS engraving fix (service line accepted, item net sum = WC net) | 2026-09-30 | Yes |
| Jekaa BF document: `articleList` / `articleVariationList` are plain GETs without parameters or pagination | 2026-11-12 | Yes (articles only, not `partnerList`) |
| Jekaa `negative-stock-overselling-rca-2026-10-20.md` (`numberErp` = WC order number; synchronous 20 s export; BACS + GLS order #88849 exported without duplicate) | 2026-10-20 / 21 | Yes — missed in the first cross-project review |
| Jekaa 53084/53085 `priceWithVat` = 0 (`dp/docs/decisions.md` 931) | 2026-11-27 | No |
| B2B sandbox orders #23744 → 1169, #23745 → 1170 | 2026-11-30 | No |
| B2B sandbox 53084/53085 `wholesalePrice` = 0.0 | 2026-12-03 | No |

Preparation mistakes that stand: the categorical statement in topic 3, and (very probably) the request for an example in topic 6 (the API PDF contains a response example; the date the PDF was received was not established). Everything else was either justified or became unnecessary through later development (A2-A, X4) or later evidence.

## 4. Jekaa source-of-truth rules (verified, scoped to JekaaStore only)

- **Jekaa production is authoritative** for deployed application files and active runtime configuration (owner invariant, 2026-12-03). Not generalised to other projects.
- Production site: `jekaastore`, site user `jekaa9701`, web root `/home/jekaastore.com/public_html` (`~/.claude/docs/server-runbook.md` Project Mapping).
- **Local Jekaa installation** (`C:\xampp2\htdocs\dp\wp-content\...`): `plugins/uncle-dev-importer/order.php` is an OUTDATED copy (modified 2026-02-25, 342 lines, sha256 prefix `1bdd4156`), missing the 2026-09-14 zero-division guard and the 2026-09-30 engraving fix.
- **Production exporter:** `plugins/uncle-dev-importer/order.php`, 10585 bytes, modified 2026-09-30 11:04, sha256 prefix `742970e9bacedae2` (matches the patched hash in Jekaa memory `project_apros_engraving_fix.md`). The only differences from the stale local copy are exactly the two documented fixes (5 hunks).
- **Companion plugin:** `erp-payment-shipping-custom-meta` v1.4.0 (file `erp-payment-shipping-custom-meta.php`, 6775 bytes), active.
- **Documentation:** relevant Jekaa documentation was found only locally (`dp/docs`, `dp/docs/historical`) and in Jekaa project memory (`~/.claude/projects/C--xampp2-htdocs-dp-wp-content-themes-dp/memory/`). The local theme folder is not a Git repository; the production theme folder has no `docs` directory and no application Git repository was found within the inspected scope (also none at production `wp-content`). The separate memory repository was not audited for Git synchronisation. No production documentation copy was found, so no local-vs-production documentation comparison was possible.

## 5. Order submission and duplicate handling

Verified facts (sources: production `order.php` function `my_sync_order_to_erp()`, B2B artifact `dreampoint-protected-artifacts/a2a-lock-20261127/plugin/order.a2a-v2-deployed.php`, Jekaa RCA files above):
- Both integrations send the WooCommerce order ID as `number`.
- Jekaa production export is synchronous with a 20 s timeout; local duplicate-export protection via `_erp_sync_status` (automatic hooks `woocommerce_order_status_processing`, `woocommerce_payment_complete`, `woocommerce_thankyou` for COD / BACS); manual order actions `sync_to_erp` / `sync_to_erp_debug` bypass the guard; no automatic retry; a stored failure message also blocks the automatic path.
- Jekaa does not separate ambiguous transport failures from definitive rejection (all stored as "ERP Sync Failed: …"); the B2B A2-A exporter does (SENT / AMBIGUOUS / FAILED, lock, no automatic retry).
- **Jekaa production does not recognise "already been imported".** DreamPoint B2B contains that handling (present in the original pre-A2-A copy of 2026-11-26 with the comment "endpoint je idempotentan po number"). The origin of that comment is **unverified**.
- **Current AP-06 classification (supersedes the historical "Idempotency CONFIRMED" label in `decisions.md` AP-06, ADR-047, ADR-054): APROS-SIDE IDEMPOTENCY CONTRACT — NOT VERIFIED / HISTORICAL SANDBOX DUPLICATE-RESPONSE OBSERVATION REPORTED / PRODUCTION GUARANTEE PENDING APROS CLARIFICATION.** Keep distinct: (a) WooCommerce local duplicate-export protection; (b) the reported historical sandbox "already been imported" observation (provenance and exact observation date not conclusively established; not erased, not upgraded to a production guarantee); (c) the B2B exporter's handling of that response; (d) the APROS-side duplicate-identification rule, (e) uniqueness scope, (f) production behaviour and (g) safety of resubmission after a lost response — all unverified. This is neither confirmation of APROS-side idempotency nor a claim that APROS lacks duplicate protection.
- Jekaa `numberErp` equals the WC order number (Jekaa RCA 2026-10-20); B2B sandbox values differ (4244 for #23358, 1169 for #23744) — document numbering differs between the two contexts; no conclusion about equal or different configuration may be drawn from this.
- **Not supported by evidence:** that APROS ever created duplicate ERP documents (Jekaa #88118–#88124 never reached APROS, pre-dispatch fatal). The reported historical sandbox "already been imported" response is retained as a reported observation (see the AP-06 classification above), not erased and not verified.
- The returned-identifier question is sufficiently answered by observed behaviour and is not asked as a standalone question; the response structure is not treated as a universal guarantee.
- **Unresolved:** APROS-side duplicate identification, uniqueness scope, safe recovery after a lost response. A2-B stays blocked.

## 6. Verified Jekaa production ERP mappings (2026-12-03, read-only, allowlisted fields only)

Source: active option `wc_erp_id_all` with the active companion plugin v1.4.0, read by the authoritative deployed Jekaa exporter. Distinct from the historical fallback maps in the source code (payment 1 Transakcijski račun / 2 Corvus pay / 3 GLS pouzeće / 4 Wolt pouzeće; shipping 1 Osobno / 2 Dostava - GLS / 3 Dostava - Wolt), which agree with the active values for payment 1/2/3 and shipping 1/2 but are not the source of the active configuration.

| WooCommerce | ERP value |
|---|---|
| `bacs` (enabled) | paymentTypeId 1 |
| `corvuspay` (enabled) | 2 |
| `cod` (enabled) | 3 |
| `cheque` (disabled) | 1 |
| `gls_shipping_method`, `gls_shipping_method_zones` (GLS home delivery) | shippingMethodId 2, productId **200** |
| `gls_shipping_method_parcel_shop`, `..._parcel_locker`, and `*_zones` variants | shippingMethodId 2, productId **57238** |
| `local_pickup`, `pickup_location` | shippingMethodId 1, no delivery article |
| `flat_rate`, `free_shipping` | configured value 1, no delivery article |

These are **verified Jekaa configuration values, NOT approved DreamPoint B2B mappings.** Limitations: the zone enumeration showed only a `free_shipping` instance (zone "Croatia", instance 6); which GLS variants customers actually receive at Jekaa checkout was not established; the tax status of individual GLS methods was not read; `calc_taxes = yes`, `shipping_tax_class = inherit`.

## 7. B2B candidate mappings (candidates only; nothing implemented)

| Item | Candidate | Status |
|---|---|---|
| BACS | paymentTypeId 1 | confirmation pending |
| GLS | shippingMethodId 2 | confirmation pending |
| GLS delivery article | productId 200 | confirmation pending |
| Personal pickup (customer collects) | shippingMethodId 1 | confirmation pending |
| **DreamPoint own delivery in Zagreb (DreamPoint delivers)** | **unknown** | no identifier |
| **DreamPoint own delivery charge article** | **unknown** | no identifier |

Personal pickup, DreamPoint own delivery in Zagreb and GLS delivery are three different methods. Jekaa `local_pickup = 1` establishes nothing for own delivery. Final commercial delivery methods and prices remain subject to DreamPoint confirmation. B2B staging carries GLS `flat_rate:2`, "Osobna dostava – područje Zagreba" `flat_rate:3`, pickup `pickup_location:0` (ADR-037); the existing plugin keys by `method_id`, so both flat-rate instances cannot receive distinct IDs, and the exporter passes `instance_id = null`, so per-instance `erp_id` is not effectively used.

## 8. Delivery charges and financial correctness (pre-launch requirements — NOT automatically non-blocking)

- Jekaa production transfers paid delivery as a separate ERP article when a delivery article is configured (net = shipping total, gross = net + tax, `vatRate` = tax / net rounded to 2 decimals; only when net or tax > 0).
- The same exporter logic is already present in the DreamPoint B2B exporter.
- B2B has no configured delivery-article mapping (`wc_erp_id_all` absent, ADR-037); therefore a B2B order with paid delivery currently sends **no delivery line** and falls back to `paymentTypeId` / `shippingMethodId` = 1. The ERP document is then lower than the WooCommerce order by the delivery amount (code-derived consequence; not observed on a live order).
- Delivery VAT treatment for B2B remains unresolved (X20).
- Complete WooCommerce vs APROS financial reconciliation for an order including delivery has not been demonstrated by the reviewed evidence (Jekaa evidence reconciles item net sums only).
- **Mandatory pre-launch verification:** correct payment classification, delivery-charge handling, VAT treatment and order-total reconciliation.

## 9. Articles 53084 and 53085

| | 53084 | 53085 |
|---|---|---|
| Code / name | 53528N, Nuuna Bilježnica – Fluid Chrome – Format M | 53535N, Nuuna Bilježnica – Fluid Chrome – Format S |
| Jekaa production (historical, 2026-11-27, `dp/docs/decisions.md` 931) | `priceWithVat` = 0 | `priceWithVat` = 0 |
| B2B sandbox (2026-12-03) | `wholesalePrice` = 0.0 (double) | `wholesalePrice` = 0.0 (double) |
| `priceWithVat` / `priceWithoutVat` | absent | absent |

Sandbox verification: exactly one authorised GET (sandbox host `tockasna-b2b-api.zgdata.hr`, verified before execution), HTTP 200, 10,186 catalogue rows, each article present exactly once; filtered in-process on the staging host, nothing but the two articles was exposed or persisted, no credential or URL printed, temporary files removed. The `articleList/get` documentation lists no filter parameters; hence the full catalogue was retrieved under the explicit owner authorisation.

The original statement ("API ne vraća veleprodajnu cijenu") was imprecise: the B2B sandbox API returns a wholesale price of zero. Not claimed: that the APROS database necessarily contains 0, that the production B2B wholesale price is 0, that the importer is conclusively excluded from every related defect, or that B2C retail and B2B wholesale prices are equivalent. A12 RCA (read-only, 2026-11-20; `status.md`) stays open. Do not repeat the request.

## 10. Remaining topics

- **Partner synchronisation (X4):** unresolved — completeness of `partnerList/get`; pagination / result limit; error and incomplete-response signalling; permanent uniqueness of `partnerCode`; stability after deactivation / reactivation; shared B2B e-mail. Jekaa B2C evidence concerns `articleList` / `articleVariationList` only and does not apply to `partnerList`; the current number of DreamPoint partners proves nothing. Automatic deactivation stays disabled until the contract is established and the owner separately approves activation. X4 safeguards (ADR-051) are not weakened.
- **Country price lists:** retrieving article price lists vs determining which list applies to a partner are separate. The partner-to-price-list relationship is unresolved; the existing manual mapping (`apros_country_code`, ADR-001 Model C) stays a potential solution subject to DreamPoint business rules. No new API endpoint is to be requested without a separately approved requirement.
- **Delivery locations:** the API PDF already contains a response example — do not request another generic example. Open: whether an active B2B partner may have no locations and what an empty result means. Existing checkout behaviour (`inc/checkout-delivery-location.php`: zero locations blocks the order with a message) and its limitations are unchanged.
- **Production access and environment separation:** production API access remains necessary (X3, final verification). Whether Jekaa B2C and DreamPoint B2B share the same ERP tenant / database / relevant configuration is **unverified**; shared article IDs, endpoint formats, catalogue differences (Jekaa 2,662 articles on 2026-11-12 vs B2B sandbox 10,186) and document numbering are insufficient to establish or exclude it. Jekaa credentials and ERP identifiers must not be assumed reusable.
- **Shared endpoint configuration (future production-access safety prerequisite):** documents (`docs/b2b-erp-plugin-analysis.md` § 3, Jekaa BF record) indicate that the importer and the order exporter read the same option `options_uncle_dev_importer_0_base_endpoint`. Before any production API configuration, unauthorised production order submissions from staging must be prevented. Not investigated and not implemented now.

## 11. Remaining dependencies

**APROS (via DreamPoint):** duplicate-identification rule, uniqueness scope and safe recovery after a lost response (production); `partnerList/get` contract (completeness, limits, errors, `partnerCode` permanence and reuse); partner-to-price-list relationship in the API; meaning of an empty delivery-location list; production API access; whether Jekaa and B2B share the ERP configuration; whether the zero wholesale price is defined / meaningful for 53084 / 53085 (and in production B2B).

**DreamPoint business confirmations:** final shipping methods and prices (incl. own Zagreb delivery); delivery-charge representation and delivery VAT; whether the candidate identifiers (§ 7) are correct for B2B; partner-to-price-list rules and exceptions; handling of the two zero-price articles; shared B2B e-mail policy (reserve question).

## 12. Preserved pre-launch verification requirements

Correct ERP payment classification; delivery-charge handling; VAT treatment; WooCommerce vs APROS order-total reconciliation including delivery; production API access and read-only verification of the 96 customers; endpoint-configuration safety (staging must not submit to production); X4 live activation, Phase C and the A2-B retry remain blocked and unauthorised. Statuses and scope of A2-B, A4, A11, A12, X3, X4, G2 and other dependent tasks, estimates, billing classifications and launch criteria are unchanged.

## 13. Evidence limitations

Dependent on the owner-supplied text for the original questions; the Google document was not opened by Claude. Date of receipt of the API PDF not established. Origin of the "already been imported" handling and its idempotency comment unverified. No verified evidence that APROS ever created a duplicate document; a historical sandbox "already been imported" response is reported but its provenance and exact date were not conclusively established (not erased, not a verified guarantee; no further search authorised). Actual GLS variants used at Jekaa checkout and their tax status not established. Jekaa production values are configuration-specific. No Jekaa production documentation copy; memory repository Git synchronisation not audited. No WooCommerce vs APROS total comparison including delivery exists. All findings are read-only snapshots dated 2026-12-03.

## 14. Inconsistencies — documentation reconciled 2026-12-03 (historical records preserved; clarifications appended, nothing rewritten)

Resolved by dated clarifications in `docs/decisions.md` (no technical re-investigation): item 1 -> ADR-037 addendum; item 2 -> ADR-041 item 7; item 3 -> AP-06 supersession note. Original list kept below for traceability.

1. **ADR-037 (2026-11-02):** the APROS inquiry about payment / shipping mapping was "DEFERRED BY OWNER" until business decisions are final. The 2026-11-24 seven-topic set (ADR-041) nevertheless included topic 2; no explicit lifting of the deferral was found. The revised question 2 is a proposal pending DreamPoint confirmation of the methods.
2. **ADR-041 wording** "seven topics, all answered through DreamPoint" reads as the intended route; there is no record that any answer was received.
3. **AP-06 "Idempotency CONFIRMED"** (`decisions.md` 487) stays as a historical record but is marked SUPERSEDED (ADR-047, ADR-054); current classification in § 5.

Resolutions: (1) the 2026-11-02 deferral is documented, the 2026-11-24 set includes topic 2, no intermediate owner decision lifting the deferral was located, no retrospective approval is inferred, and the revised questions authorise no ERP mapping; (2) "all answered through DreamPoint" is not evidence that APROS answers were received — it denotes the intended channel, the seven topics are outstanding, and the original author's exact meaning cannot be conclusively established (ambiguity recorded).

## 15. Engineering lesson (project-specific; no global rules changed)

Before preparing further APROS technical questions: (1) review DreamPoint B2B documentation, ADRs, RCA reports and historical evidence; (2) review relevant Jekaa B2C documentation and historical APROS findings; (3) establish the authoritative source of deployed code and configuration; (4) compare implementations where needed; (5) separate reusable knowledge from configuration-specific behaviour; (6) separate internal technical responsibility, DreamPoint business decisions and genuine APROS dependencies; (7) ask APROS only what cannot be reliably established from existing evidence. This is not a mandatory production audit for every question: production inspection requires a justified evidence gap and separate owner authorisation.

## 16. Execution notes

Read-only stages 2026-12-03: documentation and memory of both projects; local artifacts; one authorised sandbox GET (53084 / 53085); Jekaa production read-only inspection (directory listing, hash, two secret-free PHP files, one allowlisted `wp eval` as site user `jekaa9701`). No application, configuration, database or Jekaa file / memory change; no import, export or order submission; no production access to DreamPoint B2B (none exists). A5 untouched.

## 17. End-of-day editorial checkpoint (2026-12-03) — consolidated question document prepared

Documentation only; no further technical audit requested. Today's outcome: the seven original topics were reviewed against APROS documentation, the DreamPoint B2B implementation, JekaaStore knowledge and verified evidence; the original ERP developer contributed a revised five-topic e-mail and two plugin archives (compared with staging, see `docs/operational/erp-plugin-peer-review-2026-12-03.md`, ADR-055); original questions, revised questions, the developer's proposal and the consolidated draft were compared; the owner completed the editorial review and prepared a consolidated eight-topic document.

**External document reference (owner-provided; NOT accessed, downloaded, modified or verified by Claude):** `DreamPoint_B2B_APROS_tehnicka_pitanja_2026-12-03.docx`, Google Drive `https://drive.google.com/file/d/1ck0M8FohThON1Bj3juXyL1l1sNzN6xXv/view`. Intended to replace the 2026-11-24 questions in subsequent external communication, subject to final internal alignment. The 2026-11-24 document is unchanged. Contents known to Claude only through the owner's topic list; the exact wording is unverified here. NOT recorded as approved by the developer or by DreamPoint's integrator, and NOT sent to APROS.

**Topics (owner summary):** (1) order identity, B2B / B2C numbering scope, duplicate recognition, safe resubmission after a lost response; (2) item prices, discounts and VAT exemption; (3) payment and shipping identifiers, shipping articles, article codes, Zagreb delivery; (4) articles 53084 / 53085 (sandbox `wholesalePrice` 0.0); (5) partner-list completeness and permanent partner identity; (6) partner-to-country-price-list association; (7) valid empty responses and error / incomplete-response semantics; (8) production API access.

**Editorial decisions:** JekaaStore identifiers are confirmation candidates, not confirmed B2B mappings. The historical sandbox duplicate-response observation is not a verified production idempotency contract; the exact duplicate-response format carrying an ERP document number has NOT been independently verified. The potential double discount (`priceWithoutVat` already net of discount plus `discountPercentage`) is an unresolved API-semantics question, not a confirmed financial defect. Shared B2B e-mail handling is deferred from the current external communication but stays documented for future automation. Questions already answered by documentation or reliable observation were removed. The document does not supersede launch-scope decisions and introduces no new launch blocker. The 13-point Croatian draft in the peer-review record (§ 6) is superseded by the owner's consolidated document and kept only as history.

**Preserved (not investigated or remediated here):** potential order-identity collision risk (B2C / B2B `number`) and the debug-export unescaped PII output concern (peer-review record § 2.1).

**Pending:** final internal alignment with the developer and DreamPoint's integrator; external communication through the established DreamPoint channel (ADR-041); written APROS answers; targeted interpretation of received answers. No priority order for the next session is assumed.


## 18. Communication status update (2026-12-04) — internal alignment complete / consolidated document sent / awaiting APROS response

Documentation only; no audit, access, API call or external communication was performed by Claude.

**Owner-confirmed facts (2026-12-04):** internal alignment between the owner, the developer and DreamPoint's integrator is complete; the consolidated eight-topic document `DreamPoint_B2B_APROS_tehnicka_pitanja_2026-12-03.docx` was agreed internally and sent to APROS; APROS responses are pending. The owner reports that an external assistant (ChatGPT) opened the linked document and confirmed that its content matches the final consolidated eight-topic version. Claude did not access, download or verify the document. The exact submission timestamp and any delivery acknowledgment are NOT independently verified. Owner-provided link (not accessed): `https://docs.google.com/document/d/1ck0M8FohThON1Bj3juXyL1l1sNzN6xXv/edit?tab=t.0`.

**Current classification:** APROS QUESTION VALIDATION & CROSS-PROJECT KNOWLEDGE REUSE — TECHNICAL REVIEW COMPLETE WITH DOCUMENTED LIMITATIONS / INTERNAL ALIGNMENT COMPLETE / CONSOLIDATED DOCUMENT SENT / AWAITING APROS RESPONSE.

**Supersedes** the "Pending" paragraph of § 17 (final internal alignment, sending) and every "not sent / alignment pending" statement about the consolidated document. The revised Croatian call questions (owner internal preparation) are a different artifact and keep their own label. Historical text in §§ 1-17 is preserved; the 2026-11-24 document remains unchanged; the question-validation process is not reopened. All further external communication remains through DreamPoint (ADR-041).

**Unresolved dependencies (sending does not resolve them; no APROS answer is assumed):** AP-06 production idempotency contract NOT VERIFIED; A2-B remains blocked by the unresolved API contract; order identity and numbering scope; discount and VAT semantics; payment and shipping mappings; zero wholesale prices (53084 / 53085); partner-list completeness and identity stability; partner-to-country-price-list association; empty and incomplete API response semantics; production API access. No change to estimates, billing, approved scope or launch criteria. ERP plugin peer review (ADR-055) and A5 are unchanged and not resumed.

**Pending:** written APROS answers (through DreamPoint); documenting confirmed versus unconfirmed answers; evaluating ERP-task consequences; separate owner approval before any implementation.

## 19. Supersession note (2026-12-09) - meeting and API v1.1

Documentation only. After the 2026-12-09 meeting and receipt of API documentation v1.1, the status of the eight topics is recorded in `operational/apros-client-meeting-consolidation-2026-12-09.md` (resolution matrix) and ADR-064. Effects on this document: topic 6 WITHDRAWN (internal resolution); topic 8 answered (same URL and key, no new production URL / key needed; activation not requested); topic 3 JekaaStore identifiers are NOT reusable (the "confirmation candidates" of section 2 are void); topic 1 duplicate behaviour documented in v1.1 (the "historical sandbox observation" is complemented by a documented guarantee, scope of uniqueness only informally confirmed); the "unresolved dependencies" of section 18 are superseded where the canonical record says so. Sections 1-18 stay as written historical evidence.

**Update 2026-12-09 (source verification):** the correct questionnaire URL is `https://docs.google.com/document/d/1ck0M8FohThON1Bj3juXyL1l1sNzN6xXv/edit` (verified by ChatGPT, not Claude Code; last modified 2026-12-09 12:08 CET; the revision sent on 2026-12-04 is not independently verified). Section 17 identifier confirmed correct; the shorter variant seen on 2026-12-09 was a typo (HTTP 404).

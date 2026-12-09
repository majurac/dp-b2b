# Docs Index — Dreampoint B2B

Navigation entrypoint for humans and AI. Canonical docs listed per zone.
If a doc is not listed here, treat it as implementation detail only.

---

## Historical Documentation Notice

Docs in `docs/historical/`, `docs/superpowers/plans/historical/`, and `docs/superpowers/specs/historical/` are archival snapshots.
Do not treat them as active implementation guidance.

They exist to preserve:
- implementation history
- architectural decisions
- migration context
- debugging context

Active engineering guidance lives in:
- `docs/active/`
- `docs/frozen/`
- `CLAUDE.md`

---

## Documentation Zones

| Zone | Path | Purpose |
|------|------|---------|
| Active | `docs/active/` | Current work, live status, in-progress systems |
| Frozen | `docs/frozen/` | Architecture-locked systems — no changes without approval |
| Historical | `docs/historical/` | Implemented features, dev tools, past handoffs |
| Operational | `docs/operational/` | Checklists and deploy runbooks |
| Plans (active) | `docs/superpowers/plans/` | Pending execution plans |
| Plans (archive) | `docs/superpowers/plans/historical/` | Executed plans — reference only, do not re-execute |
| Specs (archive) | `docs/superpowers/specs/historical/` | Executed design specs — reference only |

---

## Active Docs

| Doc | Covers |
|-----|--------|
| `docs/active/current-phase.md` | Current phase status (Quick Order: COMPLETE, maintenance mode as of 2026-07-21; redesign slices 1–3 accepted 2026-10-05), frozen system boundaries, current philosophy |
| `docs/active/master-roadmap.md` | **Authoritative master roadmap and task tracker (2026-10-31)** — workstreams WS-A..G, owner observations U01–U16 mapped to task IDs, dependency map, carried-over open items, Next Ready Tasks; detail stays in `status.md`, `figma-alignment.md`, `decisions.md` |
| `docs/active/status.md` | Implementation status matrix per system — Quick Order milestone marked COMPLETE 2026-07-21 |
| `docs/active/quick-order-catalog-filters-spec.md` | Catalog Filters (New/Best Seller/Already Ordered) design rationale — **implementation COMPLETE**, retained as historical design record; current behavior documented in the plugin's `readme.md` |
| `docs/active/homepage-segment-landing-architecture.md` | Homepage + Segment Landing (Lifestyle/Toys/Outdoor) structure and shared-visibility rule — **IMPLEMENTED & DEPLOYED 2026-09-23** (staging, commit `c4dc61d`). ADR-009 Phase B wiring complete; real `brand_segment` content population and pixel-level Figma visual polish remain open. |
| `docs/active/figma-alignment.md` | Final Figma alignment program (page UI `11148:22601`): gap-audit summary, Batch 1 plan (tokens, buttons/inputs, header, footer, title banner), validation plan, open decisions, next-session handoff — **IN PROGRESS: Batch 1 Steps 0-3b-2b deployed to staging and validated (2026-10-09, ADR-022); Steps 3b-2c/3b-2d open**. Policy: `docs/decisions.md` ADR-020. |
| `docs/active/erp-product-documents-feasibility.md` | APROS/ZGData product documents feasibility (2026-10-19) — RESEARCH ONLY / NOT APPROVED; classification UNKNOWN — VENDOR CONFIRMATION REQUIRED; conditional effort 17/30/26h (options A/B/C) |
| `docs/active/block-css-cache-busting-followup.md` | RESOLVED 2026-10-09 (`fff3d37`, staging-verified) — theme page, WooCommerce and block CSS now use per-file `dreampoint_b2b_asset_ver()` versions instead of the shared `_S_VERSION`; original problem and evidence kept as history. |

---

## Frozen Systems

> These systems are production-stable and architecture-locked.
> Do not modify without reading the doc and getting explicit approval.

| Doc | System |
|-----|--------|
| `docs/frozen/checkout-logic.md` | Checkout — billing prefill, billing master protection (classic + Blocks); shipping-based payment rules removed in A8 (see its "Superseded / Current Implementation" section) |
| `docs/frozen/quick-order-local-state-architecture.md` | Quick Order — local state workspace model (canonical, current). Milestone COMPLETE 2026-07-21; Addendum 2026-10-05 covers redesign slices 1–3 (footer wording, card/OPCIJA rendering, search/chips); Addendum 2026-10-06 covers Slice 4 (native-first filter sidebar, visibility-safe terms). |
| `docs/frozen/quick-order-sync-architecture.md` | CartSync — real-time debounce engine (SUPERSEDED 2026-07-10 — see local-state doc) |

---

## Historical Docs

| Doc | Covers |
|-----|--------|
| `docs/historical/synthetic-b2b-catalog.md` | Dev-only WP-CLI catalog generator (stress testing tool) |
| `docs/historical/handoff-2026-04.md` | April 2026 session handoff — superseded by current state |
| `docs/historical/ssl-incident-dreampoint-b2b.md` | SSL incident Jun 2026 — root cause, classification, recovery plan |

---

## Operational Docs

| Doc | Use when |
|-----|----------|
| `docs/operational/staging-quick-order-checklist.md` | Before any Quick Order staging deploy |
| `docs/operational/bis-localization-config.md` | G5 (2026-11-30): Back-in-Stock Croatian localization stored in the database (22 keys, 3 options), exact values, targeted update / verification / backup / rollback procedure, future production steps |
| `docs/operational/e6-cookie-compliance-staging-handoff.md` | E6 final status and staging record (commit `b04b16d`): exact GDPR Cookie Compliance configuration, staging additions (font, necessary-only persistence), legal pages state, known future-consent limitation, rollback snapshots — complete on staging; no production environment exists |
| `docs/operational/e6-legal-pages-staging-procedure.md` | E6-A legal pages (Privacy, Terms; Rich Text template) created via `e6-legal-pages/seed-legal-pages.php` and published on staging (IDs 23564, 23565); authenticated-only by design |
| `docs/operational/apros-question-validation-and-knowledge-reuse-2026-12-03.md` | APROS technical questions (2026-11-24): validation, evidence chronology, JekaaStore knowledge reuse and production source-of-truth findings, revised NOT-SENT call questions, B2B candidate mappings, preserved pre-launch requirements (ADR-054) |
| `docs/operational/apros-client-meeting-consolidation-2026-12-09.md` | APROS / client meeting 2026-12-09 and API documentation v1.1: version diff, eight-topic resolution matrix (topic 6 withdrawn, topic 8 answered), technical impact, dependency matrix, production activation plan, unapproved internal estimates (ADR-064) |
| `docs/operational/erp-plugin-peer-review-2026-12-03.md` | ERP plugin peer review (staging vs developer candidate archives): 3 of 20 files differ, accepted / conditional / rejected changes, corrected empty-response, duplicate-number, `prod`, debug-export and VAT analysis, selective integration implemented, deployed to staging and closed 2026-12-07 within the approved 11 h (section 9), consolidated APROS document sent via DreamPoint, response pending (ADR-055) |
| `docs/operational/quick-order-variable-dropdown-redesign-2026-12-07.md` | Quick Order variable-product dropdown redesign (QO 1.0.42 baseline + Phase C.2 Select2 presentation, QO 1.0.43): implementation manifests with hashes, rollback location, QA record, limitations and checkpoint (PAUSED; C.2 awaiting owner visual acceptance, Phase D not authorized) |
| `docs/operational/client-feedback-intake-2026-12-07.md` | DreamPoint business answers and CUSTOM OFFER workbook of 2026-12-07: aggregate workbook findings, A14 colour-level requirement gap, per-topic reconciliation (stands, reservation, pricing, invoices, shipping, order data), question lists, proposed priorities |
| `docs/operational/client-feedback-internal-resolution-2026-12-07.md` | Internal resolution of the 2026-12-07 client feedback: CUSTOM OFFER catalogue mapping and minimum A14 extension (provisional 26 h, unapproved), shipping/reservation/discount/OIB/order-number findings, draft Croatian client reply (NOT SENT), no new APROS questions. Documentation only. |

---

## Canonical Reference

| Doc | Role |
|-----|------|
| `CLAUDE.md` (theme root) | Project rules, visibility system scope, Quick Order architecture rules — highest authority |
| `docs/dev-context.md` | Full technical context — load only when explicitly needed for enqueue/build changes |
| `docs/index.md` | This file — navigation only |

---

## Active Execution Plans

None. Quick Order's planned development cycle is COMPLETE as of 2026-07-21
(see `docs/active/status.md`) — all plans previously tracked here have been
executed and moved to the Plan Archive table below.

---

## Plan Archive

Executed plans (still physically located in `docs/superpowers/plans/`, not
yet relocated to the `historical/` subfolder — status here is authoritative
regardless of physical location):

| Plan | Delivered |
|------|-----------|
| `docs/superpowers/plans/2026-05-12-quick-order-v1-1.md` | Admin bypass, variable stock fix, sorting, qty +/- buttons. Cart totals footer item is superseded by the local-state footer model (see `docs/frozen/quick-order-local-state-architecture.md` §3) rather than delivered as originally scoped. |
| `docs/superpowers/plans/2026-07-10-quick-order-local-state.md` | Transformed Quick Order into the local-state workspace model — see `docs/frozen/quick-order-local-state-architecture.md` |
| `docs/superpowers/plans/2026-07-13-quick-order-toolbar-chips.md` | Selected-variation chips, sort UI (superseded same day by native WBW Sort By — see the plan's own post-implementation note), qty checkmark |
| `docs/superpowers/plans/2026-07-14-quick-order-catalog-filters.md` | New/Best Seller/Already Ordered catalog filters — see `docs/active/quick-order-catalog-filters-spec.md` |
| `docs/superpowers/plans/2026-07-20-dev-catalog-metadata-refresh.md` | `--refresh-metadata` mode on the synthetic catalog generator |

Older executed plans, relocated to `docs/superpowers/plans/historical/`:

| Plan | Delivered |
|------|-----------|
| `2026-04-28-stability-performance.md` | Stability/perf pass |
| `2026-05-11-cart-sync-robustness.md` | CartSync engine (debounce, token, abort) |
| `2026-05-11-quick-order-ux-validation.md` | ProductList, RowSync, UI polish |
| `2026-05-13-quick-order-ugly-dataset.md` | Edge-case catalog (ugly dataset) |
| `2026-05-13-woof-filter-compat.md` | WOOF/WBW filter integration |
| `2026-05-22-docs-refactor.md` | Docs reorganization into Active/Frozen/Historical/Operational zones |

Executed specs: `docs/superpowers/specs/historical/`

| Spec | Delivered |
|------|-----------|
| `2026-05-13-quick-order-ugly-dataset-design.md` | Ugly dataset generator design |

Executed, not yet relocated (still in `docs/superpowers/specs/`):

| Spec | Delivered |
|------|-----------|
| `docs/superpowers/specs/2026-07-13-quick-order-toolbar-chips-design.md` | As-shipped architecture for selected-variation chips, WBW-native Sort By, qty checkmark — see `docs/frozen/quick-order-local-state-architecture.md` 2026-07-13 revision notes |

---

## Strategic Reference

| Doc | Role |
|-----|------|
| `docs/future-visibility-plugin.md` | Future UncleDev Catalog Visibility plugin — consolidated review conclusions, trigger conditions, open questions |
| `docs/stakeholder-question-matrix.md` | **Meeting-ready workshop document** — confirmed facts, all Apros questions, all Dream Point questions, internal decisions; standalone, no other docs needed |
| `docs/project-status-matrix.md` | **Executive status document** — confirmed facts, open questions (Apros + Dream Point), internal decisions, blockers, next steps; onboarding entrypoint |
| `docs/erp-discovery-findings.md` | ERP discovery findings (Maj 2026) — confirmed rules, unvalidated assumptions, implementation blockers; read before any ERP work |
| [`docs/reference/API dokumentacija - Dreampoint - B2B integracija.pdf`](reference/API%20dokumentacija%20-%20Dreampoint%20-%20B2B%20integracija.pdf) | **Official ZGData API reference** — "API DOKUMENTACIJA — Dreampoint - B2B integracija", v1.0 (Zagreb Data d.o.o., 2026). 15 GET catalogue/partner endpoints: classifications, brands, articles, variations, images, attributes, partner brand discounts, country price lists, partners, delivery locations, legal-form codes. **Does NOT document** `order/create`, `paymentTypeId`, `shippingMethodId` or the shipping article/product ID — those remain undocumented (roadmap A11 is not resolved by this PDF). Consult it first when investigating APROS API contracts. |
| `docs/reference/client-apros/2026-11-24/` (LOCAL ONLY, excluded from Git via `.git/info/exclude`) | Original client / APROS correspondence of 2026-11-24 (DOCX; red = client, blue = APROS): partnerList semantics, MOQ, promotional prices, IZIPIZI bucket rules, customer-export contact, stand ownership declaration template. Source index and the question register: `docs/active/master-roadmap.md` sections 7b / 7c; decisions: ADR-040. Never copy these documents into tracked files. Git exclusion only prevents committing / deploying; HTTP access is denied locally by an untracked `.htaccess` (`Require all denied`, verified 403 on 2026-11-24); nothing of this is on staging. |
| `docs/reference/client-apros/2026-12-07/` (LOCAL ONLY, excluded from Git via `.git/info/exclude`) | Original DreamPoint documents of 2026-12-07: `DreamPoint_B2B_poslovni_zahtjevi0212.docx` (red = client answers) and `WHS B2B Kupci bucketi 0312.xlsx` (96 customers, buckets, CUSTOM OFFER free-text lists; confidential). Record: `operational/client-feedback-intake-2026-12-07.md` |
| `docs/erp-validation-checklist.md` | ERP discovery checklist for first Apros sessions — validates all Phase 4 assumptions before implementation begins |
| `docs/client-workshop-questions.md` | Distilled workshop question list — 13 client questions, 7 Apros questions, 7 internal decisions; derived from UX Foundation doc |
| `docs/b2b-erp-plugin-analysis.md` | Production B2C plugin analysis — reuse classification, endpoint inventory, auth gap, order payload format |
| `docs/b2b-erp-adaptation-blueprint.md` | ERP adaptation blueprint — B2B-specific components, pricing models A/B/C, warehouse/partner/order architecture, implementation roadmap |
| `docs/b2b-architecture-validation-audit.md` | **Independent validation audit** — assumption audit, evidence gaps, contradictions, risk register (P0/P1/P2), architecture stability assessment, pre-implementation checklist |
| `docs/apros-question-resolution-matrix.md` | **Autoritativna AP matrica** — status AP-01 – AP-14, evidencija, što ostaje za Apros sesiju, što je zatvoreno; jedini dokument koji treba za pripremu Apros meetinga |
| `docs/apros-session-final-pack.md` | **Finalni Apros meeting pack** — executive summary, P0/P1/P2 pitanja, traženi payload primjeri, interni blokeri, checklist; koristi se live na sestanku |
| `docs/b2b-erp-migration-plan.md` | **Implementacijski migration plan** — component inventory, product/partner/pricing/order adapation, DB impact, implementacijski koraci s ovisnostima, CAN START NOW vs. BLOCKED scope |
| `docs/decisions.md` | **Architectural Decision Records (ADR)** — pricing architecture, partner approval architecture, WBW Product Filter Multi-type search compatibility layer, stock reservation business decision (ADR-007), TEST Apros ERP access + read-only findings (ADR-008), Homepage/Segment Landing visibility gap + brand data ownership model (ADR-009), PDP non-binding MPC ACF field (ADR-011), ERP importer lifecycle safety + Phase 2 legacy catalog cleanup closure and follow-up register (ADR-012); product category model: manual `remote_category_id` mapping inherited from JekaaStore + category fixture provenance (ADR-013); product search architecture (native + identifier extension, Relevanssi NOT installed), header search UI, search visibility/`post_status` correction, Select2 on variable PDPs — closed on staging (ADR-014); Quick Order native-first filter sidebar + visibility-safe term vocabulary (ADR-015); Quick Order `/cart/sync` normalized failure contract + row-level error UX (ADR-016); Quick Order Excel/CSV import — parsing, read-only validation, auto-clamp, direct cart add; staging-accepted, NOT production-closed (ADR-017); B2B partner approval/activation — Apros is the client-confirmed source of truth, reconciliation with current implementation, onboarding BLOCKED on two `partnerList/get` API-semantics answers (ADR-018); WooCommerce email localization — staging `hr` locale, accepted staging SMTP sender rewrite, pending production transactional email task (ADR-019); kontekst, odluka, posledice po odluci |

---

## Deferred / Future Work

- Cross-page cart hydration — moot under the local-state architecture (state
  survives pagination in-page and is never persisted across navigations by
  design; see `docs/frozen/quick-order-local-state-architecture.md` §2, §5)
- Offline / network-failure queue persistence
- Playwright E2E test suite for Quick Order flows
- Matrix ordering, SKU search, saved order templates (documented in `CLAUDE.md` as future scope)
- Fancybox binding consolidation — accepted low-severity debt, no action needed; see `docs/active/fancybox-binding-debt.md`

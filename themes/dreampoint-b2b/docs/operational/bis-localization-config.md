# Back-in-Stock Croatian localization - durable configuration record (G5, 2026-11-30)

Status: COMPLETE WITHIN APPROVED SCOPE / DEPLOYED TO STAGING / OWNER ACCEPTED / WITH DOCUMENTED VERIFICATION LIMITATIONS. Staging only; no production environment exists. Summary: `docs/active/status.md` 2026-11-30 (G5).

The "Back in Stock Notifier for WooCommerce" plugin keeps its texts in the database, so the Croatian wording is NOT in Git. This file is the source of truth for re-applying it (new environment, restore, future production). Do not paste complete option dumps here.

## 1. Options and keys (22 keys, 3 options)

Update ONLY these keys. Every other key of the same option (enabled flags, `email_type`, visibility, recaptcha, field toggles, quantity, coupon, copy-mail settings ...) is environment-specific and must stay untouched. The optional name and phone fields stay disabled (no toggle key is touched).

Placeholder syntax is the plugin's own (`{product_name}`, `{cart_link}`); keep it exactly. `additional_content` / `*_message` accept the HTML shown (`<br />`, one `<a>`); the plugin sanitises them with `wp_kses_post`. Subject / heading / title values are plain text.

### 1a. `woocommerce_cwg_bis_subscription_settings` (WooCommerce e-mail class, active source)
- `subject`: `Prijavljeni ste na obavijest o dostupnosti proizvoda {product_name}`
- `heading`: `Prijava na obavijest o dostupnosti`
- `additional_content`: `Poštovani,<br />zaprimili smo Vašu prijavu za obavijest o dostupnosti proizvoda {product_name}. Obavijestit ćemo Vas e-poštom čim proizvod ponovno bude dostupan za naručivanje.`

### 1b. `woocommerce_cwg_bis_instock_settings` (WooCommerce e-mail class, active source)
- `subject`: `Proizvod {product_name} ponovno je dostupan`
- `heading`: `Proizvod {product_name} ponovno je dostupan`
- `additional_content`: `Poštovani,<br />proizvod {product_name} za koji ste zatražili obavijest ponovno je dostupan za naručivanje.<br /><br />Raspoloživost proizvoda ovisi o stanju zaliha u trenutku naručivanja.<br /><br />Proizvod možete dodati u košaricu putem sljedeće poveznice: <a href="{cart_link}">{cart_link}</a>`

(No sentence about "limited quantities": owner decision; no `{subscriber_name}`, the greeting is neutral, no extra name fields.)

### 1c. `cwginstocksettings` (legacy store + frontend messages), 16 keys
Legacy mirrors (L3), kept identical to 1a / 1b because the plugin's one-time migration (`class-email-manager.php`, guarded by a flag) copies these keys into the WooCommerce e-mail options if those are ever empty:
- `success_sub_subject` = the 1a `subject`
- `success_sub_message` = the 1a `additional_content`
- `instock_mail_subject` = the 1b `subject`
- `instock_mail_message` = the 1b `additional_content`

Frontend (L4):
- `form_title`: `Obavijest e-poštom kada proizvod bude dostupan` (screen-reader-only heading in the theme override)
- `empty_error_message`: `Unesite adresu e-pošte.`
- `invalid_email_error`: `Unesite ispravnu adresu e-pošte.`
- `success_subscription`: `Uspješno ste se prijavili. Obavijestit ćemo Vas čim proizvod ponovno bude dostupan.`
- `already_subscribed`: `Već ste prijavljeni za obavijest o dostupnosti ovog proizvoda.`

Dormant strings (L5, no functional effect while the optional fields are disabled):
- `name_placeholder`: `Vaše ime`
- `form_placeholder`: `Vaša adresa e-pošte`
- `button_label`: `Obavijesti me`
- `empty_name_message`: `Unesite ime.`
- `invalid_phone_error`: `Unesite ispravan broj telefona.`
- `phone_number_too_short`: `Broj telefona je prekratak.`
- `phone_number_too_long`: `Broj telefona je predug.`

Theme note: `back-in-stock-notifier-for-woocommerce/default-form.php` (theme override) reads `form_title` from the option, shows a hard-coded Croatian button ("Obavijesti me") and the Figma placeholder `email`; the plugin's validation and HTTP 403 handling are unchanged.

## 2. Targeted update procedure (any environment)

1. Back up the three options as JSON (`wp option get <option> --format=json`, run as the SITE user) into a timestamped directory outside the web root, mode 700 (files 600).
2. Dry run: load each option, confirm it is an array and that every key above exists and is a string; abort without writing otherwise (do not manufacture missing plugin configuration). Report which keys would change.
3. Apply: per option, merge ONLY the keys above into the freshly read array and write it once (`update_option`); never rebuild a whole option from a stored copy. A `wp option patch update` per key is equivalent.
4. Compare before / after: same key count and key order, changed keys exactly the approved list (3 + 3 + 16), `enabled` / `email_type` / `enable_*_mail` and the visibility keys unchanged.
5. Verify rendering without delivery: render `WC_Email_BIS_Subscription` and `WC_Email_BIS_Instock` with synthetic placeholders (never call `trigger()`, never create a subscription, guard `pre_wp_mail`); check subject, heading, body, product-name substitution, no unresolved `{...}` tokens, parseable HTML, exactly one cart link in the availability e-mail, no English greeting.
6. Frontend: product page with the form (staging product 18221 is out of stock): Croatian heading and button, empty / invalid e-mail messages, no new subscriber (an invalid e-mail only; never submit a valid one without authorisation).

## 3. Backup and rollback (staging, 2026-11-30)

Backup directory `/home/dreampoint.b2b/backups/g5-20261130-142820/` (owner `dream9399:dream9399`, directory mode 700, JSON files 600; contains plugin option contents, so never commit or copy it into the repository):
- `woocommerce_cwg_bis_subscription_settings.before.json`, `woocommerce_cwg_bis_instock_settings.before.json`, `cwginstocksettings.before.json` (complete original options).
- `qo/dp-b2b-quick-order.php`, `qo/inc/class-frontend.php`, `qo/templates/quick-order.php` (original Quick Order files, permissions preserved).

Rollback: as the site user, `wp option update <option> --format=json < <option>.before.json` for each option, and `cp -p` the three files from `qo/` back over the plugin files (then `php -l`, hash check against the originals below). The Quick Order files and the options are independent and can be rolled back separately.

## 4. Quick Order part of G5 (in Git)

Plugin `dp-b2b-quick-order` 1.0.39 -> 1.0.40 (`DP_QUICK_ORDER_VERSION` is the single shared asset version, so no cache purge is needed): `templates/quick-order.php` "Best seller" -> `Najprodavanije`; `inc/class-frontend.php` `Prijavite se kako biste koristili Quick Order.` and `Nemate pristup Quick Orderu.`; version header and constant.

SHA256 (full): originals (identical to the local Git HEAD `4d57158` blobs; staging matched them by prefix before deployment) `dp-b2b-quick-order.php` `240112e2a5aba0455d8a9970385c96a67e859fcec47d8ba21ddb0bbe6811e7f7`, `inc/class-frontend.php` `eae9f370a4d249fa1fa3a2cf351e627b17adb235246ef06515a31ca9964b1180`, `templates/quick-order.php` `56cca221d63a89b3f6a393dfc45d9533bf358cc7ad230ffcf9fd2cba34293987`. Deployed (local = staging) `2c31d55f5761058d809c5ba9abaafd496b972f3afdf004721e37741661733400`, `2a5fcb4bb6d86f0f483e663189c9a44a9ba08407b2d002914686aa97ea35a847`, `3f0af0983c2bf5fb32ea40dd1778308f4f53eac34f3f7b57223eed1abdc3616a`. Deployment was a per-file copy as the site user with ownership (`dream9399:dream9399`) and mode (664) preserved; the staging Git repository is intentionally divergent and received NO `pull`, `checkout`, `reset`, `clean`, `merge` or `rebase`.

## 5. Future production deployment

No production environment exists. When one is provisioned: install the Croatian language packs first (`WPLANG=hr`, see ADR-019), apply section 2 with the values above (DB content is not carried by Git), then verify. Do NOT copy the staging option rows or overwrite whole options: other keys differ per environment. A transactional SMTP provider and its deliverability checks are a separate task (ADR-053 limits).

## 6. Not changed / excluded

Admin-only "Password Changed" notice, footer wording, product / brand names (Quick Order, A Little Lovely Company), plugin hard-coded English fallbacks (L6), the variation fallback label (L9), the CF7 form title aria-label (L13), country names (L12, native WooCommerce), ERP-sourced colour names (L11, owner decision), the optional phone / name fields (stay disabled), the plugin validation logic and the HTTP 403 behaviour.

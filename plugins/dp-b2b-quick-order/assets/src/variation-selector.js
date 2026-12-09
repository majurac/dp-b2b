'use strict';

import { singleValueAttributeKeys } from './single-option.js';

/**
 * Variation-selection matcher (pure functions, no DOM).
 *
 * Input is the /products/{id}/variations payload of ONE parent (complete: the endpoint returns every
 * published child; pagination is parent-based, so the option lists can never be partial). Matching always
 * uses the canonical stored attribute value (`slug`), never a display label.
 *
 * A variation that lacks one of the attributes other variations carry ("any" value / wildcard) cannot be
 * bought through Quick Order — /cart/sync sends only product_id + variation_id and WooCommerce rejects such a
 * variation with "<attribute> is a required field". Such variations are therefore kept out of the selectable
 * model (`unsupported`), never offered as a combination.
 */

/**
 * @typedef {{ key: string, label: string, value: string, slug?: string }} VariationAttribute
 * @typedef {{ id: number, sku?: string, catalog_number?: string, label?: string, attributes?: VariationAttribute[],
 *             price?: string, price_html?: string, stock_status?: string }} VariationPayload
 * @typedef {VariationPayload & { values: Object<string, {slug: string, label: string}> }} Unit
 * @typedef {{ key: string, label: string, options: {slug: string, label: string}[] }} AttrDef
 * @typedef {{ attrs: AttrDef[], units: Unit[], unsupported: VariationPayload[] }} Model
 */

/**
 * @param {VariationPayload[]} variations
 * @returns {Model}
 */
export function buildModel(variations) {
    const list = Array.isArray(variations) ? variations : [];

    // Union of attribute keys in first-appearance order (the server's deterministic order).
    const keyOrder = [];
    const labels   = new Map();
    for (const v of list) {
        for (const a of v.attributes ?? []) {
            if (!a.key || labels.has(a.key)) continue;
            labels.set(a.key, a.label);
            keyOrder.push(a.key);
        }
    }

    const units       = [];
    const unsupported = [];
    for (const v of list) {
        const values = {};
        for (const a of v.attributes ?? []) {
            if (a.key) values[a.key] = { slug: String(a.slug ?? a.value), label: a.value };
        }
        if (keyOrder.every(k => k in values)) units.push({ ...v, values });
        else unsupported.push(v);
    }

    // ADR-026: attributes with exactly one value across the selectable variations are not asked about.
    const hidden = singleValueAttributeKeys(units.map(u => ({
        attributes: keyOrder.map(k => ({ key: k, value: u.values[k].slug })),
    })));

    const attrs = keyOrder.filter(k => !hidden.has(k)).map(k => {
        const seen    = new Set();
        const options = [];
        for (const u of units) {
            const o = u.values[k];
            if (seen.has(o.slug)) continue;
            seen.add(o.slug);
            options.push({ slug: o.slug, label: o.label });
        }
        return { key: k, label: labels.get(k) ?? k, options };
    });

    return { attrs, units, unsupported };
}

/**
 * @param {Model} model
 * @param {Object<string,string>} selection attribute key -> chosen slug ('' / missing = nothing chosen)
 * @param {string|null} exceptKey attribute whose own choice is ignored
 * @returns {Unit[]}
 */
function matching(model, selection, exceptKey = null) {
    return model.units.filter(u => model.attrs.every(a =>
        a.key === exceptKey || !selection[a.key] || u.values[a.key].slug === selection[a.key]));
}

/**
 * Option slugs of attribute `key` that still lead to at least one variation given the OTHER attributes'
 * current choices (dependent availability). Out-of-stock variations count: they stay selectable.
 * @returns {Set<string>}
 */
export function availableSlugs(model, selection, key) {
    return new Set(matching(model, selection, key).map(u => u.values[key].slug));
}

/**
 * The variation a COMPLETE selection resolves to, or null while any asked attribute is still empty.
 * @returns {Unit|null}
 */
export function resolveUnit(model, selection) {
    if (!model.attrs.every(a => selection[a.key])) return null;
    return matching(model, selection)[0] ?? null;
}

/** Selection that is certain without asking: attributes that offer exactly one option. */
export function autoSelection(model) {
    const sel = {};
    for (const a of model.attrs) if (a.options.length === 1) sel[a.key] = a.options[0].slug;
    return sel;
}

/** Selection (asked attributes only) that resolves to `unit`. */
export function selectionOf(model, unit) {
    const sel = {};
    for (const a of model.attrs) sel[a.key] = unit.values[a.key].slug;
    return sel;
}

/**
 * Search preselection: the variation whose SKU or catalogue number equals the search term (case-insensitive,
 * trimmed), only when that is exactly ONE variation. Ambiguous or no match -> null (nothing is guessed).
 * @returns {Unit|null}
 */
export function matchSearch(model, term) {
    const t = String(term ?? '').trim().toLowerCase();
    if (!t) return null;
    const hits = model.units.filter(u =>
        String(u.sku ?? '').trim().toLowerCase() === t || String(u.catalog_number ?? '').trim().toLowerCase() === t);
    return hits.length === 1 ? hits[0] : null;
}

/** True when `unitId` is already chosen by another row of the same parent. */
export function isDuplicate(unitId, otherUnitIds) {
    return otherUnitIds.some(id => Number(id) === Number(unitId));
}

/** Variation id from a state row key "productId_variationId" (0 for a simple product). */
export function variationIdOfKey(rowKey) {
    return Number(String(rowKey).split('_')[1] ?? 0) || 0;
}

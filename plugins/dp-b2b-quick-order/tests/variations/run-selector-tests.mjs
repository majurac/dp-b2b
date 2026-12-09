import assert from 'node:assert/strict';
import {
    buildModel, availableSlugs, resolveUnit, autoSelection, selectionOf, matchSearch, isDuplicate, variationIdOfKey,
} from '../../assets/src/variation-selector.js';

const A = (key, slug, label = slug) => ({ key, label: key.toUpperCase(), value: label, slug });
const V = (id, attrs, extra = {}) => ({ id, sku: String(id), catalog_number: `C${id}`, attributes: attrs, stock_status: 'instock', ...extra });

// ── one attribute ──
{
    const m = buildModel([V(1, [A('pa_a', 'x')]), V(2, [A('pa_a', 'y')]), V(3, [A('pa_a', 'z')], { stock_status: 'outofstock' })]);
    assert.equal(m.attrs.length, 1);
    assert.deepEqual(m.attrs[0].options.map(o => o.slug), ['x', 'y', 'z']);
    assert.equal(resolveUnit(m, {}), null, 'incomplete -> null');
    assert.equal(resolveUnit(m, { pa_a: 'y' }).id, 2);
    assert.equal(resolveUnit(m, { pa_a: 'z' }).id, 3, 'out-of-stock variation stays resolvable (selectable)');
    assert.equal(resolveUnit(m, { pa_a: 'nope' }), null, 'unknown value');
}

// ── two attributes: dependent availability + valid/invalid combinations ──
{
    const m = buildModel([
        V(1, [A('pa_c', 'red'),  A('pa_s', 's')]),
        V(2, [A('pa_c', 'red'),  A('pa_s', 'm')]),
        V(3, [A('pa_c', 'blue'), A('pa_s', 'm')]),
    ]);
    assert.deepEqual(m.attrs.map(a => a.key), ['pa_c', 'pa_s']);
    assert.deepEqual([...availableSlugs(m, {}, 'pa_s')].sort(), ['m', 's']);
    assert.deepEqual([...availableSlugs(m, { pa_c: 'blue' }, 'pa_s')], ['m'], 'blue has no S');
    assert.deepEqual([...availableSlugs(m, { pa_s: 's' }, 'pa_c')], ['red'], 'only red comes in S');
    assert.deepEqual([...availableSlugs(m, { pa_c: 'blue', pa_s: 's' }, 'pa_c')], ['red'], 'own choice is ignored');
    assert.equal(resolveUnit(m, { pa_c: 'blue', pa_s: 's' }), null, 'invalid combination');
    assert.equal(resolveUnit(m, { pa_c: 'blue' }), null, 'incomplete');
    assert.equal(resolveUnit(m, { pa_c: 'blue', pa_s: 'm' }).id, 3);
    assert.deepEqual(selectionOf(m, m.units[1]), { pa_c: 'red', pa_s: 'm' });
}

// ── matching uses the stored slug, not the display label ──
{
    const m = buildModel([V(1, [A('pa_c', 'crna', 'Crna')]), V(2, [A('pa_c', 'bijela', 'Bijela')])]);
    assert.equal(resolveUnit(m, { pa_c: 'crna' }).id, 1);
    assert.equal(resolveUnit(m, { pa_c: 'Crna' }), null);
}

// ── single-value attributes (ADR-026): not asked, never block resolution; colour exception stays asked ──
{
    const m = buildModel([V(1, [A('pa_model', 'm1'), A('pa_s', 'a')]), V(2, [A('pa_model', 'm1'), A('pa_s', 'b')])]);
    assert.deepEqual(m.attrs.map(a => a.key), ['pa_s']);
    assert.equal(resolveUnit(m, { pa_s: 'b' }).id, 2);
    const colour = buildModel([V(1, [A('pa_boja', 'latte'), A('pa_s', 'a')]), V(2, [A('pa_boja', 'latte'), A('pa_s', 'b')])]);
    assert.deepEqual(colour.attrs.map(a => a.key), ['pa_boja', 'pa_s'], 'colour stays visible');
    assert.deepEqual(autoSelection(colour), { pa_boja: 'latte' }, 'one option -> preselected');
    const solo = buildModel([V(7, [A('pa_model', 'm1')])]);
    assert.equal(solo.attrs.length, 0);
    assert.equal(resolveUnit(solo, {}).id, 7, 'nothing to ask -> resolves immediately');
}

// ── disabled variations are removed by the server; a lone remaining variation still works ──
{
    const m = buildModel([V(5, [A('pa_a', 'x')])]);
    assert.equal(m.units.length, 1);
    assert.deepEqual(buildModel([]).units, []);
    assert.deepEqual(buildModel(undefined).attrs, []);
}

// ── wildcard ("any") variation: kept out of the selectable model ──
{
    const m = buildModel([V(1, [A('pa_c', 'red'), A('pa_s', 's')]), V(2, [A('pa_c', 'red')])]);
    assert.deepEqual(m.units.map(u => u.id), [1]);
    assert.deepEqual(m.unsupported.map(u => u.id), [2]);
    assert.equal(resolveUnit(m, { pa_c: 'red', pa_s: 's' }).id, 1);
}

// ── search preselection: unique SKU / catalogue number only ──
{
    const m = buildModel([V(1, [A('pa_a', 'x')], { sku: 'AB-1', catalog_number: '1001' }), V(2, [A('pa_a', 'y')], { sku: 'AB-2', catalog_number: '1001' })]);
    assert.equal(matchSearch(m, ' ab-2 ').id, 2, 'case-insensitive SKU');
    assert.equal(matchSearch(m, '1001'), null, 'ambiguous catalogue number -> nothing guessed');
    assert.equal(matchSearch(m, 'AB'), null, 'partial term does not match');
    assert.equal(matchSearch(m, ''), null);
    assert.equal(matchSearch(m, undefined), null);
}

// ── duplicates / keys ──
assert.equal(isDuplicate(4, [1, '4']), true);
assert.equal(isDuplicate(4, [1, 2]), false);
assert.equal(variationIdOfKey('12_34'), 34);
assert.equal(variationIdOfKey('12_0'), 0);

console.log('variation-selector tests: OK');

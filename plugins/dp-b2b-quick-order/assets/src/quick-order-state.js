'use strict';

/**
 * Local, ephemeral Quick Order state.
 * Never touches the WooCommerce cart, never persisted (no localStorage/sessionStorage).
 * Row key format: "${productId}_${variationId}" (variationId=0 for simple products) —
 * same format used throughout Quick Order and the reused /cart/sync endpoint.
 */
export class QuickOrderState {
    /** @type {Map<string, {productId:number, variationId:number, quantity:number, unitPrice:number}>} */
    #rows = new Map();

    /**
     * Transient, server-confirmed row validation errors (rowKey -> error code). Kept apart from
     * `#rows` on purpose: it is feedback about the last submit, not part of what the user is
     * ordering. Never persisted; survives re-renders (pagination/filter/search) because it lives
     * here, not in the DOM.
     * @type {Map<string, string>}
     */
    #errors = new Map();

    /**
     * Row keys the server CONFIRMED as added/updated by the last submit (A5 Package B2). This -- not a local
     * quantity > 0 -- drives the green "added" check. Any quantity edit of the row, a new submit result, or a
     * reservation-expiry cleanup (clearSynced) drops the confirmation. Never persisted.
     * @type {Set<string>}
     */
    #synced = new Set();

    /**
     * Set or clear a row's quantity. quantity<=0 removes the row.
     * @param {string} rowKey
     * @param {number} quantity
     * @param {{productId:number, variationId:number, unitPrice:number}} meta
     */
    setQuantity(rowKey, quantity, meta) {
        // Any quantity change (or reset to 0) invalidates the previous validation result and sync confirmation.
        this.#errors.delete(rowKey);
        this.#synced.delete(rowKey);
        if (quantity <= 0) {
            this.#rows.delete(rowKey);
            return;
        }
        this.#rows.set(rowKey, { productId: meta.productId, variationId: meta.variationId, unitPrice: meta.unitPrice, quantity });
    }

    /** @returns {number} */
    getQuantity(rowKey) {
        return this.#rows.get(rowKey)?.quantity ?? 0;
    }

    /** @returns {number} sum of all quantities — footer "N artikala" */
    getItemCount() {
        let total = 0;
        for (const row of this.#rows.values()) total += row.quantity;
        return total;
    }

    /** @returns {number} count of distinct rows with quantity > 0 — footer "N varijacija" */
    getRowCount() {
        return this.#rows.size;
    }

    /**
     * @returns {string[]} row keys with quantity > 0, in insertion order
     * (JS `Map` iterates in insertion order by spec — this is deterministic,
     * never sorted). Consumed by VariationChipsController so chips never
     * reorder themselves as the user edits quantities.
     */
    getActiveRowKeys() {
        return [...this.#rows.keys()];
    }

    /** @returns {number} sum(quantity * unitPrice) — product-only, no VAT/shipping/coupons */
    getSubtotal() {
        let total = 0;
        for (const row of this.#rows.values()) total += row.quantity * row.unitPrice;
        return total;
    }

    /** @returns {{product_id:number, variation_id:number, quantity:number}[]} */
    toItems() {
        return [...this.#rows.values()].map(r => ({
            product_id: r.productId,
            variation_id: r.variationId,
            quantity: r.quantity,
        }));
    }

    /** Remove specific row keys — used after a submit chunk succeeds. */
    clearKeys(rowKeys) {
        for (const key of rowKeys) {
            this.#rows.delete(key);
            this.#errors.delete(key);
        }
    }

    /** Discard everything — used after a fully successful submit. */
    clear() {
        this.#rows.clear();
        this.#errors.clear();
        this.#synced.clear();
    }

    /** Record rows the server confirmed as added/updated (replaces nothing else; failed rows are never passed here). */
    markSynced(rowKeys) {
        for (const key of rowKeys) this.#synced.add(key);
    }

    /** Drop one row's sync confirmation (its outcome is no longer a confirmed success). */
    unsync(rowKey) {
        this.#synced.delete(rowKey);
    }

    /** Drop every confirmation (reservation expired / cart reconciled: the earlier "added" no longer holds). */
    clearSynced() {
        this.#synced.clear();
    }

    /** @returns {boolean} true while the server-confirmed addition of this row is the row's latest known outcome */
    isSynced(rowKey) {
        return this.#synced.has(rowKey);
    }

    /** Record (replace) the server-confirmed validation error of a row. */
    setError(rowKey, code) {
        this.#errors.set(rowKey, code);
    }

    /** Drop a row's error without touching its quantity (outcome of the last submit unknown). */
    clearError(rowKey) {
        this.#errors.delete(rowKey);
    }

    /** @returns {string|null} error code of the row, if any */
    getError(rowKey) {
        return this.#errors.get(rowKey) ?? null;
    }

    /**
     * Variation row keys of one variable parent that still matter to the user: a prepared quantity, a
     * server-confirmed "added" check or a server-confirmed error. Used to rebuild the parent's selection
     * rows after a re-render (search / filter / pagination) so nothing prepared silently disappears.
     * Order: prepared quantities (insertion order), then confirmed, then errors; no duplicates.
     * @param {number|string} productId
     * @returns {string[]}
     */
    getKeysForProduct(productId) {
        const prefix = `${productId}_`;
        const keys = new Set();
        for (const k of [...this.#rows.keys(), ...this.#synced, ...this.#errors.keys()]) {
            if (k.startsWith(prefix) && k !== `${prefix}0`) keys.add(k);
        }
        return [...keys];
    }

    /** @returns {boolean} */
    isEmpty() {
        return this.#rows.size === 0;
    }
}

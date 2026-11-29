export const stockScale = 10000n;
export const scaledStock = value => {
    const [whole, fraction = ''] = String(value || '0').split('.');
    return /^\d*$/.test(whole) && /^\d{0,4}$/.test(fraction)
        ? BigInt(whole || '0') * stockScale + BigInt(fraction.padEnd(4, '0'))
        : 0n;
};
export const stockText = value => {
    const fraction = String(value % stockScale).padStart(4, '0').replace(/0+$/, '');
    return String(value / stockScale) + (fraction ? '.' + fraction : '');
};
const consumption = (quantity, factor) => (quantity * factor + stockScale - 1n) / stockScale;

export function cartAvailability(recipes, balances, quantities) {
    const used = new Map();
    for (const [id, quantity] of quantities) {
        for (const [part, factor] of recipes.get(id).factors) {
            used.set(part, (used.get(part) ?? 0n) + consumption(quantity, factor));
        }
    }

    let valid = true;
    const remainingByProduct = new Map();
    for (const [id, recipe] of recipes) {
        const quantity = quantities.get(id) ?? 0n;
        let limit = recipe.valid ? null : 0n;
        for (const [part, factor] of recipe.factors) {
            const available = balances.get(part) - (used.get(part) ?? 0n) + consumption(quantity, factor);
            const possible = available > 0n ? available * stockScale / factor : 0n;
            if (limit === null || possible < limit) limit = possible;
        }
        if (limit !== null && quantity > limit) valid = false;
        remainingByProduct.set(id, limit === null ? null : (limit > quantity ? limit - quantity : 0n));
    }

    return { valid, remainingByProduct };
}

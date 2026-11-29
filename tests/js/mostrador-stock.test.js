import test from 'node:test';
import assert from 'node:assert/strict';
import { cartAvailability, scaledStock, stockText } from '../../resources/js/existencias-mostrador.js';

const recipe = (...factors) => ({ valid: true, factors });
const recipes = new Map([
    ['drink', recipe(['drink', 10000n])],
    ['combo', recipe(['drink', 10000n], ['bread', 10000n])],
    ['made-to-order', recipe(['bread', 5000n])],
    ['periodic', recipe()],
    ['inactive-component', { valid: false, factors: [] }],
]);
const balances = new Map([['drink', 30000n], ['bread', 20000n]]);

test('shared components reduce capacity and are released when a cart line is removed', () => {
    const cart = new Map([['combo', 20000n], ['drink', 10000n]]);
    const soldOut = cartAvailability(recipes, balances, cart);
    assert.equal(soldOut.valid, true);
    assert.equal(soldOut.remainingByProduct.get('drink'), 0n);
    assert.equal(soldOut.remainingByProduct.get('made-to-order'), 0n);
    assert.equal(soldOut.remainingByProduct.get('periodic'), null);
    assert.equal(soldOut.remainingByProduct.get('inactive-component'), 0n);
    cart.delete('combo');
    const released = cartAvailability(recipes, balances, cart);
    assert.equal(released.remainingByProduct.get('combo'), 20000n);
    assert.equal(released.remainingByProduct.get('made-to-order'), 40000n);
});

test('invalid quantities and recipes never permit checkout', () => {
    assert.equal(cartAvailability(recipes, balances, new Map([['combo', 30000n]])).valid, false);
    assert.equal(cartAvailability(recipes, balances, new Map([['inactive-component', 10000n]])).valid, false);
});

test('fractional demand rounds upward to the smallest stock unit', () => {
    const half = new Map([['made-to-order', recipe(['bread', 5000n])]]);
    const remaining = cartAvailability(half, new Map([['bread', 1n]]), new Map([['made-to-order', 1n]]));
    assert.equal(remaining.valid, true);
    assert.equal(remaining.remainingByProduct.get('made-to-order'), 1n);
    assert.equal(cartAvailability(half, new Map([['bread', 0n]]), new Map([['made-to-order', 1n]])).valid, false);
    assert.equal(stockText(scaledStock('0.0001')), '0.0001');
});

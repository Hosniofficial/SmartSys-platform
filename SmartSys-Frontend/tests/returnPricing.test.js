import assert from 'node:assert/strict';
import test from 'node:test';
import { getReturnInvoiceTotal, getReturnUnitPrice } from '../src/utils/returnPricing.js';

test('return invoice search displays the discounted grand total', () => {
  assert.equal(
    getReturnInvoiceTotal({
      totalAmount: 22500,
      netTotalAmount: 21000,
      taxAmount: 0,
      grandTotal: 21000
    }),
    21000
  );
});

test('return invoice total falls back to net total plus tax', () => {
  assert.equal(getReturnInvoiceTotal({ netTotalAmount: 21000, taxAmount: 3150 }), 24150);
  assert.equal(getReturnInvoiceTotal({ netTotalAmount: 0, totalAmount: 22500 }), 0);
});

test('sales return unit price uses the subtotal returned by the invoice-items API', () => {
  assert.equal(getReturnUnitPrice('sales', { quantity: 1, subtotal: 19000 }), 19000);
  assert.equal(getReturnUnitPrice('sales', { quantity: 2, subtotal: 19000 }), 9500);
});

test('sales net total takes precedence when present', () => {
  assert.equal(
    getReturnUnitPrice('sales', { quantity: 1, netTotal: 18000, subtotal: 19000 }),
    18000
  );
});

import assert from 'node:assert/strict';
import test from 'node:test';
import { summarizeCashVouchers } from '../src/utils/cashVoucherSummary.js';

test('cancelled vouchers remain outside operational cash totals', () => {
  assert.deepEqual(
    summarizeCashVouchers([
      { type: 'receipt', status: 'posted', amount: 525 },
      { type: 'payment', status: 'cancelled', amount: 50 },
      { type: 'payment', status: 'posted', amount: 20 }
    ]),
    { totalIn: 525, totalOut: 20, balance: 505 }
  );
});

test('Arabic voucher types are still included in operational totals', () => {
  assert.deepEqual(
    summarizeCashVouchers([
      { type: 'قبض', status: 'posted', amount: 100 },
      { type: 'صرف', status: 'posted', amount: 30 }
    ]),
    { totalIn: 100, totalOut: 30, balance: 70 }
  );
});

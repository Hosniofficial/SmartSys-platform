import assert from 'node:assert/strict';
import test from 'node:test';
import {
  formatAccountingPeriodDate,
  isValidAccountingPeriodRange,
} from '../src/utils/accountingPeriods.js';

test('accounting periods accept same-day and forward date ranges only', () => {
  assert.equal(isValidAccountingPeriodRange('2026-03-01', '2026-03-01'), true);
  assert.equal(isValidAccountingPeriodRange('2026-03-01', '2026-03-31'), true);
  assert.equal(isValidAccountingPeriodRange('2026-03-31', '2026-03-01'), false);
  assert.equal(isValidAccountingPeriodRange('', '2026-03-01'), false);
});

test('accounting period dates render as dates without time components', () => {
  assert.equal(formatAccountingPeriodDate('2026-03-01 14:25:00'), '2026-03-01');
  assert.equal(formatAccountingPeriodDate('2026-03-01'), '2026-03-01');
  assert.equal(formatAccountingPeriodDate(null), '—');
});

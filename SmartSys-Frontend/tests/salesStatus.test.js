import assert from 'node:assert/strict'
import test from 'node:test'
import { getSaleStatusClass, getSaleStatusLabel } from '../src/utils/salesStatus.js'

test('sale history localizes API statuses returned in snake case', () => {
  assert.equal(getSaleStatusLabel('pending_approval'), 'بانتظار الاعتماد')
  assert.equal(getSaleStatusLabel('rejected'), 'مرفوضة')
  assert.equal(getSaleStatusLabel('pending_payment'), 'قيد الدفع')
})

test('sale statuses retain Arabic labels and use appropriate badge classes', () => {
  assert.equal(getSaleStatusLabel('paid'), 'مدفوعة')
  assert.equal(getSaleStatusClass('pending_approval'), 'status-partial-v2')
  assert.equal(getSaleStatusClass('rejected'), 'status-unpaid-v2')
  assert.equal(getSaleStatusLabel('unknown_status'), 'unknown_status')
})

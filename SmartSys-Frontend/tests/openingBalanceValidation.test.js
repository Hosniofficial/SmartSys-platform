import assert from 'node:assert/strict'
import test from 'node:test'
import {
  canCommitOpeningBalanceRows,
  isOpeningBalanceRowReady
} from '../src/utils/openingBalanceValidation.js'

test('opening balance commit requires resolved branch and product with a positive quantity', () => {
  assert.equal(isOpeningBalanceRowReady({}), false)
  assert.equal(isOpeningBalanceRowReady({
    branchId: 2,
    productId: 9,
    quantity: 3,
    cost: 0
  }), true)
  assert.equal(isOpeningBalanceRowReady({
    branchCode: 'MAIN',
    productCodeOrBarcode: 'SKU-1',
    quantity: 3,
    cost: 12.5
  }), true)
})

test('opening balance commit rejects empty or incomplete rows', () => {
  assert.equal(canCommitOpeningBalanceRows([]), false)
  assert.equal(canCommitOpeningBalanceRows([
    { branchId: 2, productId: 9, quantity: 3, cost: 12.5 },
    {}
  ]), false)
  assert.equal(isOpeningBalanceRowReady({
    branchId: 2,
    productId: 9,
    quantity: 0,
    cost: 12.5
  }), false)
  assert.equal(isOpeningBalanceRowReady({
    branchId: 2,
    productId: 9,
    quantity: 1,
    cost: -1
  }), false)
})

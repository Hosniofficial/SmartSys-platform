import test from 'node:test'
import assert from 'node:assert/strict'
import { toOpeningBalanceApiItem } from '../src/utils/openingBalancePayload.js'

test('opening balance API payload uses backend snake-case identifiers', () => {
  assert.deepEqual(toOpeningBalanceApiItem({
    branchId: 7,
    productId: 12,
    unitId: 3,
    quantity: 5,
    cost: 9.5,
  }), {
    branch_id: 7,
    product_id: 12,
    unit_id: 3,
    branch_code: undefined,
    product_code: undefined,
    barcode: undefined,
    unit_code: undefined,
    quantity: 5,
    cost: 9.5,
    notes: '',
  })
})

test('opening balance API payload preserves code references for backend lookup', () => {
  assert.deepEqual(toOpeningBalanceApiItem({
    branchCode: 'MAIN',
    productCodeOrBarcode: 'SKU-100',
    unitCode: 'PCS',
    quantity: 2,
    cost: 15,
    notes: 'Initial count',
  }), {
    branch_id: null,
    product_id: null,
    unit_id: null,
    branch_code: 'MAIN',
    product_code: 'SKU-100',
    barcode: undefined,
    unit_code: 'PCS',
    quantity: 2,
    cost: 15,
    notes: 'Initial count',
  })

  assert.equal(toOpeningBalanceApiItem({ productCodeOrBarcode: '123456' }).barcode, '123456')
})

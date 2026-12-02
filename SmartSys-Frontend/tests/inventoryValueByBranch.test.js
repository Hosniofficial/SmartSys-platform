import assert from 'node:assert/strict'
import test from 'node:test'
import { normalizeInventoryValueBranchRow } from '../src/utils/inventoryValueByBranch.js'

test('inventory branch rows preserve identity and inactive state from API fields', () => {
  assert.deepEqual(normalizeInventoryValueBranchRow({
    branch_id: 7,
    branch_name: 'الفرع الرئيسي',
    branch_location: 'المخزن القديم',
    active: 0,
    items_count: '0',
    low_stock_count: null,
    out_of_stock_count: '0',
    total_qty: '0',
    total_value: '0.00'
  }), {
    branch_id: 7,
    branch_name: 'الفرع الرئيسي',
    branch_location: 'المخزن القديم',
    active: 0,
    items_count: '0',
    low_stock_count: null,
    out_of_stock_count: '0',
    total_qty: '0',
    total_value: '0.00',
    branchId: 7,
    branchName: 'الفرع الرئيسي',
    branchLocation: 'المخزن القديم',
    isActive: false,
    itemsCount: 0,
    lowStockCount: 0,
    outOfStockCount: 0,
    totalQty: 0,
    totalValue: 0
  })
})

test('inventory branch rows treat a null active flag as active', () => {
  assert.equal(normalizeInventoryValueBranchRow({ active: null }).isActive, true)
})

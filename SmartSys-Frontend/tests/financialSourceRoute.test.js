import assert from 'node:assert/strict'
import test from 'node:test'
import { getFinancialSourceRoute } from '../src/utils/financialSourceRoute.js'

test('maps supported accounting sources to their detail screens', () => {
  assert.deepEqual(getFinancialSourceRoute({ type: 'sale', id: 12 }), {
    name: 'SalesHistory',
    query: { id: '12' }
  })
  assert.deepEqual(getFinancialSourceRoute({ type: 'purchase_return', id: '34' }), {
    name: 'ReturnsHistory',
    query: { id: '34', type: 'purchases' }
  })
  assert.deepEqual(getFinancialSourceRoute({ sourceType: 'sales_return', sourceId: 23 }), {
    name: 'ReturnsHistory',
    query: { id: '23', type: 'sales' }
  })
  assert.deepEqual(getFinancialSourceRoute({ type: 'cash_voucher', id: 56 }), {
    name: 'CashVouchers',
    query: { id: '56' }
  })
})

test('rejects unsupported or invalid source references', () => {
  assert.equal(getFinancialSourceRoute({ type: 'reversal', id: 10 }), null)
  assert.equal(getFinancialSourceRoute({ type: 'sale', id: 0 }), null)
  assert.equal(getFinancialSourceRoute({ type: 'sale', id: 'not-an-id' }), null)
})

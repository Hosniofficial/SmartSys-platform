import assert from 'node:assert/strict'
import test from 'node:test'
import { getAuditActionCategory } from '../src/utils/auditActions.js'

test('audit actions group snake-case and camel-case CRUD events', () => {
  assert.equal(getAuditActionCategory('sales_created'), 'create')
  assert.equal(getAuditActionCategory('saleCreated'), 'create')
  assert.equal(getAuditActionCategory('sale_payment_added'), 'create')
  assert.equal(getAuditActionCategory('sales_updated'), 'update')
  assert.equal(getAuditActionCategory('customerDeleted'), 'delete')
})

test('authentication and non-CRUD events remain outside CRUD categories', () => {
  assert.equal(getAuditActionCategory('login'), 'login')
  assert.equal(getAuditActionCategory('sale_approved'), 'other')
  assert.equal(getAuditActionCategory('SALE_UPDATED'), 'update')
})

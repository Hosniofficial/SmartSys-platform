import assert from 'node:assert/strict';
import test from 'node:test';
import { getMenuItems, hasMenuPermission } from '../src/config/menuConfig.js';

test('global super-admin sees only platform navigation without an active tenant', () => {
  const items = getMenuItems('super_admin', [], {
    role: 'super_admin',
    tenant_id: 0,
    tenantId: 0,
  });

  assert.deepEqual(items.map(item => item.key), ['platform-admin']);
  assert.deepEqual(
    items[0].items.map(item => item.path),
    ['/admin/subscriptions', '/admin/plans', '/admin/tenants', '/admin/audit', '/admin/operations']
  );
});

test('global super-admin can see tenant navigation after selecting a tenant', () => {
  const items = getMenuItems('super_admin', [], {
    role: 'super_admin',
    tenant_id: 0,
    tenantId: 0,
    activeTenantId: 12,
  });
  const visibleSections = items.map(item => item.key);

  assert.ok(visibleSections.includes('sales'));
  assert.ok(visibleSections.includes('inventory'));
  assert.ok(visibleSections.includes('platform-admin'));
});

test('cashier terminal access requires a POS permission for non-admin users', () => {
  const terminalAccess = {
    permissions: ['pos.session.open', 'pos.terminal.manage'],
  };
  const tenantUser = { tenantId: 7, tenant_id: 7 };

  assert.equal(hasMenuPermission(terminalAccess, 'inventory_clerk', [], tenantUser), false);
  assert.equal(
    hasMenuPermission(terminalAccess, 'cashier', ['pos.session.open'], tenantUser),
    true
  );
});

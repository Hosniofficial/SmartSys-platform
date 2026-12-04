import assert from 'node:assert/strict';
import test from 'node:test';
import {
  checkAccessForPath,
  getDefaultRouteForUser,
  getMenuItems,
  hasMenuPermission,
} from '../src/config/menuConfig.js';

function visiblePaths(items) {
  return items.flatMap(item => [
    ...(item.path ? [item.path] : []),
    ...visiblePaths(item.items || []),
  ]);
}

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
  assert.equal(checkAccessForPath('/cashier', {
    role: 'finance_officer',
    tenantId: 7,
    tenant_id: 7,
    permissions: ['report.financial', 'sale.view'],
  }), false);
  assert.equal(checkAccessForPath('/cashier', {
    role: 'cashier',
    tenantId: 7,
    tenant_id: 7,
    permissions: ['pos.session.open'],
  }), true);
  assert.equal(checkAccessForPath('/sales/pos', {
    role: 'finance_officer',
    tenantId: 7,
    tenant_id: 7,
    permissions: ['sale.view'],
  }), false);
  assert.equal(checkAccessForPath('/sales/pos', {
    role: 'cashier',
    tenantId: 7,
    tenant_id: 7,
    permissions: ['sale.create'],
  }), true);
});

test('default landing route is accessible and matches the user role permissions', () => {
  const tenantContext = { tenantId: 7, tenant_id: 7 };

  assert.equal(getDefaultRouteForUser({
    ...tenantContext,
    role: 'cashier',
    permissions: ['sale.create', 'pos.session.open'],
  }), '/cashier');
  assert.equal(getDefaultRouteForUser({
    ...tenantContext,
    role: 'inventory_clerk',
    permissions: ['branch.view', 'inventory.view', 'product.view'],
  }), '/inventory');
  assert.equal(getDefaultRouteForUser({
    ...tenantContext,
    role: 'finance_officer',
    permissions: ['report.financial'],
  }), '/payments');
  assert.equal(getDefaultRouteForUser({
    ...tenantContext,
    role: 'employee',
    permissions: [],
  }), '/profile');
});

test('finance reports permission exposes the payment list and financial reports', () => {
  const user = {
    role: 'finance_officer',
    tenantId: 7,
    tenant_id: 7,
    permissions: ['report.financial'],
  };
  const paths = visiblePaths(getMenuItems(user.role, user.permissions, user));

  assert.ok(paths.includes('/payments'));
  assert.ok(paths.includes('/reports/profit-loss'));
  assert.ok(paths.includes('/reports/audit-logs'));
  assert.equal(checkAccessForPath('/payments', user), true);
  assert.equal(checkAccessForPath('/reports/profit-loss', user), true);
  assert.equal(checkAccessForPath('/inventory', user), false);
});

test('standard role fixtures show only navigation covered by their permissions', () => {
  const tenantContext = { tenantId: 7, tenant_id: 7 };
  const profiles = [
    {
      role: 'cashier',
      permissions: ['sale.view', 'sale.create', 'sale.payment.create', 'pos.session.open'],
      visible: ['/sales/history', '/sales/pos', '/cashier', '/payments'],
      hidden: ['/inventory', '/reports/profit-loss', '/users'],
    },
    {
      role: 'inventory_clerk',
      permissions: ['product.view', 'inventory.view'],
      visible: ['/products', '/inventory'],
      hidden: ['/sales/history', '/payments', '/users'],
    },
    {
      role: 'finance_officer',
      permissions: ['report.financial'],
      visible: ['/payments', '/reports/profit-loss', '/reports/audit-logs'],
      hidden: ['/inventory', '/sales/history', '/users'],
    },
    {
      role: 'manager',
      permissions: [
        'sale.view',
        'purchase.view',
        'inventory.view',
        'report.sales',
        'report.inventory',
        'report.financial',
      ],
      visible: ['/sales/history', '/purchases', '/inventory', '/reports/sales-analytics'],
      hidden: ['/users', '/settings/details', '/admin/tenants'],
    },
  ];

  for (const profile of profiles) {
    const user = { ...tenantContext, ...profile };
    const paths = visiblePaths(getMenuItems(profile.role, profile.permissions, user));

    for (const path of profile.visible) {
      assert.ok(paths.includes(path), `${profile.role} should see ${path}`);
      assert.equal(checkAccessForPath(path, user), true, `${profile.role} should access ${path}`);
    }

    for (const path of profile.hidden) {
      assert.equal(paths.includes(path), false, `${profile.role} should not see ${path}`);
      assert.equal(checkAccessForPath(path, user), false, `${profile.role} should not access ${path}`);
    }
  }
});

test('branch managers can access scoped branch details and session management by permission', () => {
  const tenantContext = { tenantId: 7, tenant_id: 7 };
  const user = {
    ...tenantContext,
    role: 'manager',
    permissions: ['branch.view', 'pos.session.manage'],
  };
  const paths = visiblePaths(getMenuItems(user.role, user.permissions, user));

  assert.ok(paths.includes('/branches'));
  assert.ok(paths.includes('/sessions'));
  assert.equal(checkAccessForPath('/branches/3', user), true);
  assert.equal(checkAccessForPath('/sessions', user), true);
  assert.equal(checkAccessForPath('/branches/3', {
    ...user,
    permissions: ['pos.session.manage'],
  }), false);
  assert.equal(checkAccessForPath('/sessions', {
    ...user,
    permissions: ['branch.view'],
  }), false);
});

test('opening balance requires its dedicated commit permission', () => {
  const tenantContext = { tenantId: 7, tenant_id: 7 };
  assert.equal(checkAccessForPath('/opening-balance', {
    ...tenantContext,
    role: 'inventory_clerk',
    permissions: ['inventory.adjust', 'inventory.view'],
  }), false);
  assert.equal(checkAccessForPath('/opening-balance', {
    ...tenantContext,
    role: 'finance_officer',
    permissions: ['accounting.opening_balance.commit'],
  }), true);
});

test('warranty requests are hidden unless the user has read permission', () => {
  const tenantUser = { tenantId: 7, tenant_id: 7 };
  const noWarrantyAccess = getMenuItems('inventory_clerk', ['inventory.view'], tenantUser);
  const warrantyAccess = getMenuItems('cashier', ['warranty.view'], tenantUser);

  assert.equal(visiblePaths(noWarrantyAccess).includes('/warranty'), false);
  assert.equal(visiblePaths(warrantyAccess).includes('/warranty'), true);
  assert.equal(checkAccessForPath('/warranty', {
    ...tenantUser,
    role: 'inventory_clerk',
    permissions: ['inventory.view'],
  }), false);
});

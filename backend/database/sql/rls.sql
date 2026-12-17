-- Mercato Multi-Tenant PostgreSQL Row-Level Security (RLS) Policies
-- Defence-in-depth database isolation: every tenant-scoped table enforces
-- tenant_id = current_setting('app.tenant_id', true) whenever app.tenant_id is bound.
-- Fail-closed by default unless explicit app.rls_bypass = 'on' is set for control-plane tasks.

DO $$
DECLARE
  tbl TEXT;
  tenant_tables TEXT[] := ARRAY[
    'tenant_memberships',
    'subscriptions',
    'organizations',
    'organization_members',
    'categories',
    'subcategories',
    'brands',
    'products',
    'product_variants',
    'reviews',
    'coupons',
    'coupon_redemptions',
    'carts',
    'cart_items',
    'inventory_reservations',
    'orders',
    'order_items',
    'wishlist_items',
    'api_keys',
    'notifications',
    'audit_logs'
  ];
BEGIN
  FOREACH tbl IN ARRAY tenant_tables LOOP
    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY;', tbl);
    EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY;', tbl);
    EXECUTE format('DROP POLICY IF EXISTS tenant_isolation_policy ON %I;', tbl);
    EXECUTE format(
      'CREATE POLICY tenant_isolation_policy ON %I USING (
        current_setting(''app.rls_bypass'', true) = ''on''
        OR (
          current_setting(''app.tenant_id'', true) IS NOT NULL
          AND current_setting(''app.tenant_id'', true) <> ''''
          AND tenant_id = current_setting(''app.tenant_id'', true)
        )
      ) WITH CHECK (
        current_setting(''app.rls_bypass'', true) = ''on''
        OR (
          current_setting(''app.tenant_id'', true) IS NOT NULL
          AND current_setting(''app.tenant_id'', true) <> ''''
          AND tenant_id = current_setting(''app.tenant_id'', true)
        )
      );',
      tbl
    );
  END LOOP;
END $$;

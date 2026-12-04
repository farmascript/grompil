BEGIN;

WITH root AS (
    SELECT id FROM ft_dd_varia
    WHERE list_key = 'company_classification' AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'company_classification', 'wholesaler', '@company_classification_wholesaler@', root.id,
       'Supplier company used for pharmacy purchasing.', 30
FROM root
ON CONFLICT (list_key, "key") DO NOTHING;

CREATE TABLE IF NOT EXISTS ct_company_wholesalers (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    wholesaler_company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE RESTRICT,
    supplier_account_reference VARCHAR(120) NOT NULL DEFAULT '',
    order_method VARCHAR(24) NOT NULL DEFAULT 'manual'
        CHECK (order_method IN ('manual', 'electronic', 'other')),
    ordering_settings JSONB NOT NULL DEFAULT '{}'::JSONB
        CHECK (jsonb_typeof(ordering_settings) = 'object'),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, wholesaler_company_id),
    UNIQUE (company_id, id),
    CHECK (company_id <> wholesaler_company_id)
);

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'ct_company_products_company_id_id_cnk_key') THEN
        ALTER TABLE ct_company_products
            ADD CONSTRAINT ct_company_products_company_id_id_cnk_key UNIQUE (company_id, id, cnk);
    END IF;
END;
$$;

ALTER TABLE dt_company_product_stock_settings
    ADD COLUMN IF NOT EXISTS preferred_wholesaler_company_id BIGINT;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'dt_company_product_stock_settings_wholesaler_fk') THEN
        ALTER TABLE dt_company_product_stock_settings
            ADD CONSTRAINT dt_company_product_stock_settings_wholesaler_fk
            FOREIGN KEY (company_id, preferred_wholesaler_company_id)
            REFERENCES ct_company_wholesalers(company_id, wholesaler_company_id) ON DELETE RESTRICT;
    END IF;
END;
$$;

CREATE TABLE IF NOT EXISTS ct_purchase_orders (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    wholesaler_company_id BIGINT NOT NULL,
    order_number VARCHAR(80) NOT NULL,
    supplier_reference VARCHAR(120) NOT NULL DEFAULT '',
    order_status VARCHAR(24) NOT NULL DEFAULT 'draft'
        CHECK (order_status IN ('draft', 'sent', 'partially_received', 'completed', 'cancelled')),
    order_method VARCHAR(24) NOT NULL DEFAULT 'manual'
        CHECK (order_method IN ('manual', 'electronic', 'other')),
    currency_code CHAR(3) NOT NULL DEFAULT 'EUR',
    note TEXT NOT NULL DEFAULT '',
    ordered_at TIMESTAMPTZ,
    sent_at TIMESTAMPTZ,
    completed_at TIMESTAMPTZ,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, order_number),
    UNIQUE (company_id, id),
    FOREIGN KEY (company_id, wholesaler_company_id)
        REFERENCES ct_company_wholesalers(company_id, wholesaler_company_id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS ct_purchase_orders_supplier_history_idx
    ON ct_purchase_orders (company_id, wholesaler_company_id, created_at DESC, id DESC);

CREATE TABLE IF NOT EXISTS dt_purchase_order_lines (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    purchase_order_id BIGINT NOT NULL,
    company_product_id BIGINT NOT NULL,
    product_cnk VARCHAR(7) NOT NULL CHECK (product_cnk ~ '^[0-9]{7}$'),
    product_description TEXT NOT NULL DEFAULT '',
    package_display VARCHAR(160) NOT NULL DEFAULT '',
    supplier_item_reference VARCHAR(120) NOT NULL DEFAULT '',
    quantity_ordered NUMERIC(12,3) NOT NULL CHECK (quantity_ordered > 0),
    unit_purchase_price NUMERIC(12,4) CHECK (unit_purchase_price IS NULL OR unit_purchase_price >= 0),
    vat_category VARCHAR(40) NOT NULL DEFAULT '',
    vat_rate NUMERIC(5,2) CHECK (vat_rate IS NULL OR (vat_rate >= 0 AND vat_rate <= 100)),
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, purchase_order_id)
        REFERENCES ct_purchase_orders(company_id, id) ON DELETE RESTRICT,
    FOREIGN KEY (company_id, company_product_id, product_cnk)
        REFERENCES ct_company_products(company_id, id, cnk) ON DELETE RESTRICT,
    UNIQUE (company_id, id),
    UNIQUE (company_id, company_product_id, id)
);
CREATE INDEX IF NOT EXISTS dt_purchase_order_lines_order_idx
    ON dt_purchase_order_lines (company_id, purchase_order_id, id);
CREATE INDEX IF NOT EXISTS dt_purchase_order_lines_product_idx
    ON dt_purchase_order_lines (company_id, company_product_id, created_at DESC);

ALTER TABLE st_company_product_stock_movements
    ADD COLUMN IF NOT EXISTS purchase_order_line_id BIGINT;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'st_company_product_stock_movements_purchase_line_fk') THEN
        ALTER TABLE st_company_product_stock_movements
            ADD CONSTRAINT st_company_product_stock_movements_purchase_line_fk
            FOREIGN KEY (company_id, company_product_id, purchase_order_line_id)
            REFERENCES dt_purchase_order_lines(company_id, company_product_id, id) ON DELETE RESTRICT;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'st_company_product_stock_movements_purchase_receipt_check') THEN
        ALTER TABLE st_company_product_stock_movements
            ADD CONSTRAINT st_company_product_stock_movements_purchase_receipt_check
            CHECK (purchase_order_line_id IS NULL OR movement_type IN ('receipt', 'correction'));
    END IF;
END;
$$;
CREATE INDEX IF NOT EXISTS st_company_product_stock_movements_purchase_line_idx
    ON st_company_product_stock_movements (company_id, purchase_order_line_id, created_at, id)
    WHERE purchase_order_line_id IS NOT NULL;

COMMENT ON TABLE ct_company_wholesalers IS
    'Company-specific wholesaler relationship and extensible non-secret ordering settings. Reuses bt_companies and company contact/address tables.';
COMMENT ON COLUMN ct_company_wholesalers.ordering_settings IS
    'Non-secret extensible ordering configuration only; credentials and secrets must use a dedicated protected secret store.';
COMMENT ON TABLE ct_purchase_orders IS
    'Company-scoped purchase order header. Delivery receipts are recorded as stock ledger movements linked to order lines.';
COMMENT ON TABLE dt_purchase_order_lines IS
    'Purchase order line snapshots preserve product/package and purchase price context for later reconciliation.';
COMMENT ON COLUMN st_company_product_stock_movements.purchase_order_line_id IS
    'Optional purchase line reference for receipt/correction movements; received quantity remains traceable in the append-only stock ledger.';

DO $$
DECLARE table_name TEXT;
BEGIN
    FOREACH table_name IN ARRAY ARRAY[
        'ct_company_wholesalers',
        'ct_purchase_orders',
        'dt_purchase_order_lines'
    ] LOOP
        EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', table_name);
        EXECUTE format('DROP POLICY IF EXISTS %I ON %I', table_name || '_company_scope', table_name);
        EXECUTE format(
            'CREATE POLICY %I ON %I FOR ALL USING (
                company_id = NULLIF(current_setting(''grompil.company_id'', true), '''')::BIGINT
                AND (current_setting(''grompil.platform_operator'', true) = ''true'' OR EXISTS (
                    SELECT 1 FROM ct_company_users cu
                    WHERE cu.company_id = %I.company_id
                      AND cu.user_code = NULLIF(current_setting(''grompil.user_code'', true), '''')
                      AND cu.is_active AND cu.approval_status = ''approved''
                ))
            ) WITH CHECK (
                company_id = NULLIF(current_setting(''grompil.company_id'', true), '''')::BIGINT
                AND (current_setting(''grompil.platform_operator'', true) = ''true'' OR EXISTS (
                    SELECT 1 FROM ct_company_users cu
                    WHERE cu.company_id = %I.company_id
                      AND cu.user_code = NULLIF(current_setting(''grompil.user_code'', true), '''')
                      AND cu.is_active AND cu.approval_status = ''approved''
                ))
            )',
            table_name || '_company_scope', table_name, table_name, table_name
        );
    END LOOP;
END;
$$;

DO $$
DECLARE app_role NAME;
BEGIN
    SELECT rolname INTO app_role
    FROM pg_roles
    WHERE rolname::text = current_database() || '_app'
       OR rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    ORDER BY CASE WHEN rolname::text = current_database() || '_app' THEN 0 ELSE 1 END
    LIMIT 1;
    IF app_role IS NOT NULL THEN
        EXECUTE format('GRANT SELECT, INSERT, UPDATE ON ct_company_wholesalers, ct_purchase_orders, dt_purchase_order_lines TO %I', app_role);
        EXECUTE format('REVOKE DELETE ON ct_company_wholesalers, ct_purchase_orders, dt_purchase_order_lines FROM %I', app_role);
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE ct_company_wholesalers_id_seq, ct_purchase_orders_id_seq, dt_purchase_order_lines_id_seq TO %I', app_role);
    END IF;
END;
$$;

COMMIT;

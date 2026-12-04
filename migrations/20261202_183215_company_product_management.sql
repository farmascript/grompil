BEGIN;

CREATE TABLE IF NOT EXISTS ct_company_products (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    cnk VARCHAR(7) NOT NULL CHECK (cnk ~ '^[0-9]{7}$'),
    description TEXT NOT NULL DEFAULT '',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, cnk),
    UNIQUE (company_id, id)
);

CREATE TABLE IF NOT EXISTS dt_company_product_stock_settings (
    company_id BIGINT NOT NULL,
    company_product_id BIGINT NOT NULL,
    minimum_stock BIGINT NOT NULL DEFAULT 0 CHECK (minimum_stock >= 0),
    reorder_threshold BIGINT NOT NULL DEFAULT 0 CHECK (reorder_threshold >= 0),
    order_quantity BIGINT NOT NULL DEFAULT 0 CHECK (order_quantity >= 0),
    preferred_supplier VARCHAR(160) NOT NULL DEFAULT '',
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (company_id, company_product_id),
    FOREIGN KEY (company_id, company_product_id)
        REFERENCES ct_company_products(company_id, id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS dt_company_product_locations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    company_product_id BIGINT NOT NULL,
    location_code VARCHAR(80) NOT NULL CHECK (btrim(location_code) <> ''),
    description VARCHAR(160) NOT NULL DEFAULT '',
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, company_product_id, id),
    FOREIGN KEY (company_id, company_product_id)
        REFERENCES ct_company_products(company_id, id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_company_product_locations_active_code_uidx
    ON dt_company_product_locations (company_id, company_product_id, lower(location_code))
    WHERE is_active;
CREATE INDEX IF NOT EXISTS dt_company_product_locations_product_idx
    ON dt_company_product_locations (company_id, company_product_id, sort_order, id);

CREATE TABLE IF NOT EXISTS st_company_product_stock_movements (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    company_product_id BIGINT NOT NULL,
    location_id BIGINT,
    movement_type VARCHAR(20) NOT NULL
        CHECK (movement_type IN ('opening', 'receipt', 'dispense', 'return', 'correction')),
    quantity_delta BIGINT NOT NULL CHECK (quantity_delta <> 0),
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, company_product_id)
        REFERENCES ct_company_products(company_id, id) ON DELETE RESTRICT,
    FOREIGN KEY (company_id, company_product_id, location_id)
        REFERENCES dt_company_product_locations(company_id, company_product_id, id) ON DELETE RESTRICT,
    CHECK (
        (movement_type IN ('opening', 'receipt', 'return') AND quantity_delta > 0)
        OR (movement_type = 'dispense' AND quantity_delta < 0)
        OR movement_type = 'correction'
    )
);
CREATE INDEX IF NOT EXISTS st_company_product_stock_movements_balance_idx
    ON st_company_product_stock_movements (company_id, company_product_id, created_at, id);

CREATE TABLE IF NOT EXISTS dt_company_product_prices (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    company_product_id BIGINT NOT NULL,
    price_type VARCHAR(32) NOT NULL
        CHECK (price_type IN ('base_purchase', 'public', 'public_maximum', 'other')),
    amount NUMERIC(12,4) NOT NULL CHECK (amount >= 0),
    currency_code CHAR(3) NOT NULL DEFAULT 'EUR',
    vat_category VARCHAR(40) NOT NULL DEFAULT '',
    price_origin VARCHAR(24) NOT NULL DEFAULT 'company'
        CHECK (price_origin IN ('legal', 'catalogue', 'supplier', 'company', 'other')),
    supplier_name VARCHAR(160) NOT NULL DEFAULT '',
    legal_restrictions TEXT NOT NULL DEFAULT '',
    valid_from DATE NOT NULL DEFAULT CURRENT_DATE,
    valid_until DATE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, company_product_id)
        REFERENCES ct_company_products(company_id, id) ON DELETE RESTRICT,
    CHECK (valid_until IS NULL OR valid_until >= valid_from),
    CHECK (price_type = 'base_purchase' OR supplier_name = '')
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_company_product_prices_active_uidx
    ON dt_company_product_prices (
        company_id, company_product_id, price_type, lower(supplier_name)
    ) WHERE is_active;
CREATE INDEX IF NOT EXISTS dt_company_product_prices_history_idx
    ON dt_company_product_prices (company_id, company_product_id, price_type, valid_from DESC, id DESC);

COMMENT ON TABLE ct_company_products IS
    'Sparse company-specific product associations. A row is created only when a company manages the CNK.';
COMMENT ON TABLE dt_company_product_locations IS
    'One company product may be stored at multiple company-defined location codes.';
COMMENT ON TABLE st_company_product_stock_movements IS
    'Append-only stock ledger with signed whole-unit counts; current stock is the sum of quantity_delta.';
COMMENT ON TABLE dt_company_product_prices IS
    'Versioned company product prices with type, origin, VAT category and legal restrictions.';

DO $$
DECLARE table_name TEXT;
BEGIN
    FOREACH table_name IN ARRAY ARRAY[
        'ct_company_products',
        'dt_company_product_stock_settings',
        'dt_company_product_locations',
        'st_company_product_stock_movements',
        'dt_company_product_prices'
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
DECLARE catalog_table TEXT;
BEGIN
    SELECT rolname INTO app_role
    FROM pg_roles
    WHERE rolname::text = current_database() || '_app'
       OR rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    ORDER BY CASE WHEN rolname::text = current_database() || '_app' THEN 0 ELSE 1 END
    LIMIT 1;
    IF app_role IS NOT NULL THEN
        EXECUTE format('GRANT SELECT, INSERT, UPDATE ON ct_company_products, dt_company_product_stock_settings, dt_company_product_locations, dt_company_product_prices TO %I', app_role);
        EXECUTE format('REVOKE DELETE ON ct_company_products, dt_company_product_stock_settings, dt_company_product_locations, dt_company_product_prices FROM %I', app_role);
        EXECUTE format('GRANT SELECT, INSERT ON st_company_product_stock_movements TO %I', app_role);
        EXECUTE format('REVOKE UPDATE, DELETE ON st_company_product_stock_movements FROM %I', app_role);
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE ct_company_products_id_seq, dt_company_product_locations_id_seq, st_company_product_stock_movements_id_seq, dt_company_product_prices_id_seq TO %I', app_role);
        FOREACH catalog_table IN ARRAY ARRAY['xt_prod', 'xt_sam_public_products', 'xt_chem'] LOOP
            IF to_regclass('public.' || catalog_table) IS NOT NULL THEN
                EXECUTE format('GRANT SELECT ON TABLE public.%I TO %I', catalog_table, app_role);
            END IF;
        END LOOP;
    END IF;
END;
$$;

COMMIT;

BEGIN;

CREATE TABLE IF NOT EXISTS ct_company_compounding_settings (
    company_id BIGINT PRIMARY KEY REFERENCES bt_companies(id) ON DELETE CASCADE,
    tolerance_percent NUMERIC(4,2) NOT NULL DEFAULT 10.00
        CHECK (tolerance_percent >= 0 AND tolerance_percent <= 10),
    updated_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS ct_company_compounding_counters (
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    counter_key VARCHAR(40) NOT NULL,
    last_value BIGINT NOT NULL DEFAULT 0 CHECK (last_value >= 0),
    updated_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (company_id, counter_key)
);

CREATE TABLE IF NOT EXISTS ct_company_compounding_packaging (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    description VARCHAR(160) NOT NULL,
    charge_price NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (charge_price >= 0),
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, id),
    UNIQUE (company_id, description)
);

CREATE TABLE IF NOT EXISTS dt_company_compounding_preparations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE RESTRICT,
    preparation_type VARCHAR(24) NOT NULL CHECK (preparation_type IN ('individual', 'stock', 'house_specialty', 'semi_finished')),
    status VARCHAR(24) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'protocol', 'in_progress', 'validated', 'cancelled')),
    code_body CHAR(4),
    m_code VARCHAR(10) GENERATED ALWAYS AS (
        CASE WHEN code_body IS NULL THEN NULL
             ELSE 'M-' || substr(code_body, 1, 2) || '-' || substr(code_body, 3, 2) END
    ) STORED,
    p_code VARCHAR(10),
    serial_number BIGINT,
    source_type VARCHAR(16) NOT NULL DEFAULT 'paper' CHECK (source_type IN ('paper', 'bep', 'internal')),
    source_reference VARCHAR(120) NOT NULL DEFAULT '',
    customer_code VARCHAR(6),
    patient_name_snapshot VARCHAR(260) NOT NULL DEFAULT '',
    prescriber_name_snapshot VARCHAR(260) NOT NULL DEFAULT '',
    prescription_number VARCHAR(80) NOT NULL DEFAULT '',
    prescribed_copy TEXT NOT NULL DEFAULT '',
    posology_text TEXT NOT NULL DEFAULT '',
    galenic_form VARCHAR(160) NOT NULL DEFAULT '',
    packaging_id BIGINT,
    packaging_description_snapshot VARCHAR(160) NOT NULL DEFAULT '',
    packaging_price_snapshot NUMERIC(12,2) CHECK (packaging_price_snapshot IS NULL OR packaging_price_snapshot >= 0),
    preparation_notes TEXT NOT NULL DEFAULT '',
    protocol_pdf_path TEXT NOT NULL DEFAULT '',
    protocol_pdf_created_at TIMESTAMPTZ,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    protocol_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    executed_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    checked_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    validated_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    validated_at TIMESTAMPTZ,
    UNIQUE (company_id, id),
    UNIQUE (company_id, m_code),
    UNIQUE (company_id, p_code),
    UNIQUE (company_id, preparation_type, serial_number),
    FOREIGN KEY (company_id, customer_code)
        REFERENCES bt_customers(company_id, customer_code) ON DELETE RESTRICT,
    FOREIGN KEY (company_id, packaging_id)
        REFERENCES ct_company_compounding_packaging(company_id, id) ON DELETE RESTRICT,
    CHECK (
        (preparation_type = 'individual' AND code_body ~ '^[A-Z0-9]{4}$' AND serial_number IS NULL)
        OR
        (preparation_type <> 'individual' AND code_body IS NULL AND serial_number IS NOT NULL)
    ),
    CHECK (p_code IS NULL OR p_code ~ '^P-[A-Z0-9-]+$')
);
CREATE INDEX IF NOT EXISTS dt_company_compounding_preparations_company_recent_idx
    ON dt_company_compounding_preparations (company_id, created_at DESC, id DESC);
CREATE INDEX IF NOT EXISTS dt_company_compounding_preparations_patient_idx
    ON dt_company_compounding_preparations (company_id, customer_code, created_at DESC)
    WHERE customer_code IS NOT NULL;

CREATE TABLE IF NOT EXISTS dt_company_compounding_preparation_lines (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    preparation_id BIGINT NOT NULL,
    source_line_order INTEGER NOT NULL DEFAULT 0,
    protocol_sort_order INTEGER NOT NULL DEFAULT 0,
    line_type VARCHAR(20) NOT NULL DEFAULT 'ingredient' CHECK (line_type IN ('ingredient', 'excipient', 'instruction')),
    is_prescribed BOOLEAN NOT NULL DEFAULT TRUE,
    raw_material_id BIGINT REFERENCES xt_compounding_raw_materials(id) ON DELETE RESTRICT,
    ingredient_text VARCHAR(500) NOT NULL,
    instruction_key VARCHAR(16) NOT NULL DEFAULT '' CHECK (instruction_key IN ('', 'ad', 'ana', 'ana_ad')),
    prescribed_quantity NUMERIC(16,6),
    prescribed_unit VARCHAR(32) NOT NULL DEFAULT '',
    protocol_quantity NUMERIC(16,6),
    protocol_unit VARCHAR(32) NOT NULL DEFAULT '',
    notes TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, id),
    FOREIGN KEY (company_id, preparation_id)
        REFERENCES dt_company_compounding_preparations(company_id, id) ON DELETE CASCADE,
    CHECK (prescribed_quantity IS NULL OR prescribed_quantity >= 0),
    CHECK (protocol_quantity IS NULL OR protocol_quantity >= 0)
);
CREATE INDEX IF NOT EXISTS dt_company_compounding_lines_protocol_order_idx
    ON dt_company_compounding_preparation_lines (company_id, preparation_id, protocol_sort_order, id);

CREATE TABLE IF NOT EXISTS dt_company_compounding_analysis_register (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE RESTRICT,
    serial_number BIGINT NOT NULL,
    raw_material_id BIGINT NOT NULL REFERENCES xt_compounding_raw_materials(id) ON DELETE RESTRICT,
    purchase_order_line_id BIGINT,
    supplier_name_snapshot VARCHAR(200) NOT NULL DEFAULT '',
    supplier_lot_number VARCHAR(120) NOT NULL DEFAULT '',
    expires_on DATE,
    pot_strength NUMERIC(16,6),
    pot_strength_unit VARCHAR(32) NOT NULL DEFAULT '',
    pot_conversion_value NUMERIC(18,8),
    pot_conversion_unit VARCHAR(80) NOT NULL DEFAULT '',
    density NUMERIC(16,8),
    density_unit VARCHAR(32) NOT NULL DEFAULT '',
    location_code VARCHAR(80) NOT NULL DEFAULT '',
    purchase_price NUMERIC(12,4) CHECK (purchase_price IS NULL OR purchase_price >= 0),
    currency_code CHAR(3) NOT NULL DEFAULT 'EUR',
    received_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    is_empty BOOLEAN NOT NULL DEFAULT FALSE,
    emptied_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    emptied_at TIMESTAMPTZ,
    notes TEXT NOT NULL DEFAULT '',
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, id),
    UNIQUE (company_id, serial_number),
    FOREIGN KEY (company_id, purchase_order_line_id)
        REFERENCES dt_purchase_order_lines(company_id, id) ON DELETE RESTRICT,
    CHECK (serial_number > 0),
    CHECK (pot_strength IS NULL OR pot_strength > 0),
    CHECK (pot_conversion_value IS NULL OR pot_conversion_value > 0),
    CHECK (density IS NULL OR density > 0)
);
CREATE INDEX IF NOT EXISTS dt_company_compounding_analysis_material_idx
    ON dt_company_compounding_analysis_register (company_id, raw_material_id, received_at DESC);
CREATE INDEX IF NOT EXISTS dt_company_compounding_analysis_order_idx
    ON dt_company_compounding_analysis_register (company_id, purchase_order_line_id)
    WHERE purchase_order_line_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS dt_company_compounding_weighings (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    preparation_id BIGINT NOT NULL,
    preparation_line_id BIGINT NOT NULL,
    analysis_register_id BIGINT NOT NULL,
    actual_quantity NUMERIC(16,6) NOT NULL CHECK (actual_quantity > 0),
    actual_unit VARCHAR(32) NOT NULL,
    conversion_snapshot JSONB NOT NULL DEFAULT '{}'::JSONB CHECK (jsonb_typeof(conversion_snapshot) = 'object'),
    weighed_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    weighed_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    note VARCHAR(500) NOT NULL DEFAULT '',
    FOREIGN KEY (company_id, preparation_id)
        REFERENCES dt_company_compounding_preparations(company_id, id) ON DELETE RESTRICT,
    FOREIGN KEY (company_id, preparation_line_id)
        REFERENCES dt_company_compounding_preparation_lines(company_id, id) ON DELETE RESTRICT,
    FOREIGN KEY (company_id, analysis_register_id)
        REFERENCES dt_company_compounding_analysis_register(company_id, id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS dt_company_compounding_weighings_line_idx
    ON dt_company_compounding_weighings (company_id, preparation_id, preparation_line_id, weighed_at, id);
CREATE UNIQUE INDEX IF NOT EXISTS dt_company_compounding_weighings_pot_uidx
    ON dt_company_compounding_weighings (company_id, preparation_line_id, analysis_register_id);

CREATE TABLE IF NOT EXISTS dt_company_compounding_events (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    preparation_id BIGINT NOT NULL,
    event_key VARCHAR(40) NOT NULL,
    event_data JSONB NOT NULL DEFAULT '{}'::JSONB CHECK (jsonb_typeof(event_data) = 'object'),
    actor_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, preparation_id)
        REFERENCES dt_company_compounding_preparations(company_id, id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS dt_company_compounding_events_history_idx
    ON dt_company_compounding_events (company_id, preparation_id, created_at, id);

DO $$
DECLARE table_name TEXT;
BEGIN
    FOREACH table_name IN ARRAY ARRAY[
        'ct_company_compounding_settings', 'ct_company_compounding_counters',
        'ct_company_compounding_packaging', 'dt_company_compounding_preparations',
        'dt_company_compounding_preparation_lines', 'dt_company_compounding_analysis_register',
        'dt_company_compounding_weighings', 'dt_company_compounding_events'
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
DECLARE table_name TEXT;
DECLARE sequence_name TEXT;
BEGIN
    SELECT rolname INTO app_role
    FROM pg_roles
    WHERE rolname::text = current_database() || '_app'
       OR rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    ORDER BY CASE WHEN rolname::text = current_database() || '_app' THEN 0 ELSE 1 END
    LIMIT 1;
    IF app_role IS NOT NULL THEN
        EXECUTE format(
            'GRANT SELECT, INSERT, UPDATE ON ct_company_compounding_settings, ct_company_compounding_counters,
             ct_company_compounding_packaging, dt_company_compounding_preparations,
             dt_company_compounding_preparation_lines, dt_company_compounding_analysis_register,
             dt_company_compounding_weighings, dt_company_compounding_events TO %I', app_role
        );
        FOREACH sequence_name IN ARRAY ARRAY[
            'ct_company_compounding_packaging_id_seq', 'dt_company_compounding_preparations_id_seq',
            'dt_company_compounding_preparation_lines_id_seq', 'dt_company_compounding_analysis_register_id_seq',
            'dt_company_compounding_weighings_id_seq', 'dt_company_compounding_events_id_seq'
        ] LOOP
            EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE %I TO %I', sequence_name, app_role);
        END LOOP;
    END IF;
END;
$$;

COMMENT ON TABLE dt_company_compounding_preparations IS
    'Company-scoped magistral preparation. The M-code remains its history identity; a separate P-code identifies the validated protocol PDF.';
COMMENT ON TABLE dt_company_compounding_analysis_register IS
    'Company analysis register: one row per received chemical pot, identified by a company-local serial number.';
COMMENT ON TABLE dt_company_compounding_weighings IS
    'Actual ingredient weighings, each linked to the exact chemical pot used.';

COMMIT;

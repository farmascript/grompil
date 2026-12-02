-- Generalize function-key assignments to application pages and add company overrides for Shift keys.
BEGIN;

ALTER TABLE ft_platform_dispensing_function_keys
    ADD COLUMN IF NOT EXISTS module_path VARCHAR(80) NOT NULL DEFAULT 'dispense.php';

ALTER TABLE ft_platform_dispensing_function_keys
    DROP CONSTRAINT IF EXISTS ft_platform_dispensing_function_keys_pkey;

ALTER TABLE ft_platform_dispensing_function_keys
    ADD CONSTRAINT ft_platform_dispensing_function_keys_pkey PRIMARY KEY (module_path, key_code);

ALTER TABLE ft_platform_dispensing_function_keys
    DROP CONSTRAINT IF EXISTS ft_platform_dispensing_function_keys_action_key_check;
ALTER TABLE ft_platform_dispensing_function_keys
    ADD CONSTRAINT ft_platform_dispensing_function_keys_action_key_check
    CHECK (action_key IN (
        'none',
        'focus_customer_search',
        'focus_product_search',
        'open_customer_modal',
        'toggle_customer_regex',
        'clear_product_search',
        'set_status_free_sale',
        'set_status_prescription',
        'close_dispensing',
        'discard_dispensing',
        'open_patient_history',
        'open_url',
        'open_company_website',
        'focus_element',
        'click_element'
    ) OR action_key ~ '^open_page:[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*[.]php$');

COMMENT ON TABLE ft_platform_dispensing_function_keys IS
    'Platform-managed function-key assignments and multilingual labels scoped to an application page.';
COMMENT ON COLUMN ft_platform_dispensing_function_keys.module_path IS
    'Registered PHP page to which the function-key assignment applies.';

CREATE TABLE IF NOT EXISTS ct_company_dispensing_function_keys (
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    module_path VARCHAR(80) NOT NULL,
    key_code VARCHAR(16) NOT NULL
        CHECK (key_code ~ '^SHIFT_F([1-9]|1[0-2])$'),
    action_key VARCHAR(80) NOT NULL DEFAULT 'none'
        CHECK (action_key IN (
            'none',
            'focus_customer_search',
            'focus_product_search',
            'open_customer_modal',
            'toggle_customer_regex',
            'clear_product_search',
            'set_status_free_sale',
            'set_status_prescription',
            'close_dispensing',
            'discard_dispensing',
            'open_patient_history',
            'open_url',
            'open_company_website',
            'focus_element',
            'click_element'
        ) OR action_key ~ '^open_page:[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*[.]php$'),
    action_config JSONB NOT NULL DEFAULT '{}'::jsonb
        CHECK (jsonb_typeof(action_config) = 'object'),
    labels JSONB NOT NULL DEFAULT '{}'::jsonb
        CHECK (jsonb_typeof(labels) = 'object'),
    updated_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (company_id, module_path, key_code)
);

ALTER TABLE ct_company_dispensing_function_keys ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS company_function_keys_read ON ct_company_dispensing_function_keys;
CREATE POLICY company_function_keys_read ON ct_company_dispensing_function_keys
    FOR SELECT USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
    );
DROP POLICY IF EXISTS company_function_keys_admin_write ON ct_company_dispensing_function_keys;
CREATE POLICY company_function_keys_admin_write ON ct_company_dispensing_function_keys
    FOR ALL USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM ct_company_users AS cu
            JOIN ct_company_roles AS cr ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
            WHERE cu.company_id = ct_company_dispensing_function_keys.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
              AND cr.level > 0 AND cr.level < 100
              AND cr.permissions ? 'company.settings.manage'
        )
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM ct_company_users AS cu
            JOIN ct_company_roles AS cr ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
            WHERE cu.company_id = ct_company_dispensing_function_keys.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
              AND cr.level > 0 AND cr.level < 100
              AND cr.permissions ? 'company.settings.manage'
        )
    );

DO $$
DECLARE
    application_role NAME;
BEGIN
    SELECT rolname INTO application_role
    FROM pg_roles
    WHERE rolname::text = current_database() || '_app'
       OR rolname = 'grompil_app'
    ORDER BY CASE WHEN rolname::text = current_database() || '_app' THEN 0 ELSE 1 END
    LIMIT 1;

    IF application_role IS NULL THEN
        RAISE EXCEPTION 'Application database role not found (expected %_app or grompil_app)', current_database();
    END IF;

    EXECUTE format(
        'GRANT SELECT, INSERT, UPDATE, DELETE ON ct_company_dispensing_function_keys TO %I',
        application_role
    );
END;
$$;

COMMENT ON TABLE ct_company_dispensing_function_keys IS
    'Company-specific Shift function-key overrides. Missing rows inherit the platform page assignment.';

COMMIT;

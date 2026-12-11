-- Store pharmacy APB registration and validated IBAN on each company.
BEGIN;

ALTER TABLE bt_companies
    ADD COLUMN IF NOT EXISTS apb_number VARCHAR(32) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS bank_account_number VARCHAR(34) NOT NULL DEFAULT '';

DROP POLICY IF EXISTS companies_company_settings_update ON bt_companies;
CREATE POLICY companies_company_settings_update ON bt_companies
    FOR UPDATE USING (
        id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM ct_company_users AS cu
            JOIN ct_company_roles AS cr ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
            WHERE cu.company_id = bt_companies.id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
              AND cr.level > 0 AND cr.level < 100
              AND cr.permissions ? 'company.settings.manage'
        )
    )
    WITH CHECK (
        id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM ct_company_users AS cu
            JOIN ct_company_roles AS cr ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
            WHERE cu.company_id = bt_companies.id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
              AND cr.level > 0 AND cr.level < 100
              AND cr.permissions ? 'company.settings.manage'
        )
    );

COMMIT;

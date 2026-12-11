BEGIN;

ALTER TABLE dt_dispensing_lines
    ADD COLUMN IF NOT EXISTS posology_text VARCHAR(1000) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS posology_language_code VARCHAR(2) NOT NULL DEFAULT 'NL'
        CHECK (posology_language_code IN ('NL', 'FR', 'EN', 'DE'));

ALTER TABLE st_dispensing_history_lines
    ADD COLUMN IF NOT EXISTS posology_text VARCHAR(1000) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS posology_language_code VARCHAR(2) NOT NULL DEFAULT 'NL'
        CHECK (posology_language_code IN ('NL', 'FR', 'EN', 'DE'));

DROP INDEX IF EXISTS dt_dispensing_lines_product_caregiver_uidx;
DROP INDEX IF EXISTS dt_dispensing_lines_product_uidx;
DROP INDEX IF EXISTS dt_dispensing_lines_product_no_caregiver_uidx;
DROP INDEX IF EXISTS dt_dispensing_lines_product_posology_uidx;
CREATE UNIQUE INDEX dt_dispensing_lines_product_posology_uidx
    ON dt_dispensing_lines (
        company_id, dispensing_session_id, party_id, cnk, amp_code, ampp_code, status_key,
        (md5(posology_text)), posology_language_code, (COALESCE(caregiver_code, ''::VARCHAR))
    );

CREATE TABLE IF NOT EXISTS dt_posology_templates (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    language_code VARCHAR(2) NOT NULL CHECK (language_code IN ('NL', 'FR', 'EN', 'DE')),
    posology_text VARCHAR(1000) NOT NULL CHECK (btrim(posology_text) <> ''),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, language_code, posology_text)
);

CREATE INDEX IF NOT EXISTS dt_posology_templates_company_language_idx
    ON dt_posology_templates (company_id, language_code, id DESC)
    WHERE is_active;

ALTER TABLE dt_posology_templates ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS dt_posology_templates_company_scope ON dt_posology_templates;
CREATE POLICY dt_posology_templates_company_scope ON dt_posology_templates FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_posology_templates.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_posology_templates.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );

DO $$
DECLARE
    app_role NAME;
BEGIN
    SELECT rolname INTO app_role
    FROM pg_roles
    WHERE rolname::text = current_database() || '_app'
       OR rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    ORDER BY CASE WHEN rolname::text = current_database() || '_app' THEN 0 ELSE 1 END
    LIMIT 1;
    IF app_role IS NOT NULL THEN
        EXECUTE format('GRANT SELECT, INSERT, UPDATE ON dt_dispensing_lines TO %I', app_role);
        EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON st_dispensing_history_lines TO %I', app_role);
        EXECUTE format('GRANT SELECT, INSERT, UPDATE ON dt_posology_templates TO %I', app_role);
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE dt_posology_templates_id_seq TO %I', app_role);
    END IF;
END;
$$;

COMMENT ON COLUMN dt_dispensing_lines.posology_text IS
    'Current free-text posology for this dispensing session line.';
COMMENT ON COLUMN st_dispensing_history_lines.posology_text IS
    'Final saved posology snapshot for this completed dispensing line.';
COMMENT ON TABLE dt_posology_templates IS
    'Company-specific reusable posology phrases; history lines retain their own text snapshot.';

COMMIT;

BEGIN;

ALTER TABLE dt_posology_templates
    ADD COLUMN IF NOT EXISTS context_key VARCHAR(16) NOT NULL DEFAULT 'specialty';

ALTER TABLE dt_posology_templates
    DROP CONSTRAINT IF EXISTS dt_posology_templates_context_key_check,
    ADD CONSTRAINT dt_posology_templates_context_key_check
        CHECK (context_key IN ('specialty', 'compounding'));

ALTER TABLE dt_posology_templates
    DROP CONSTRAINT IF EXISTS dt_posology_templates_company_id_language_code_posology_text_key;

DROP INDEX IF EXISTS dt_posology_templates_company_language_idx;
DROP INDEX IF EXISTS dt_posology_templates_favorite_uidx;
DROP INDEX IF EXISTS dt_posology_templates_cnk_language_uidx;

CREATE INDEX dt_posology_templates_company_language_idx
    ON dt_posology_templates (company_id, context_key, language_code, id DESC)
    WHERE is_active;

CREATE UNIQUE INDEX dt_posology_templates_favorite_uidx
    ON dt_posology_templates (company_id, context_key, language_code, posology_text)
    WHERE cnk IS NULL;

CREATE UNIQUE INDEX dt_posology_templates_cnk_language_uidx
    ON dt_posology_templates (company_id, context_key, cnk, language_code)
    WHERE cnk IS NOT NULL;

COMMENT ON COLUMN dt_posology_templates.context_key IS
    'Separates reusable posologies for speciality dispensing from magistral compounding.';

COMMIT;

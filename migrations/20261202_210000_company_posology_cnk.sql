BEGIN;

ALTER TABLE dt_posology_templates
    ADD COLUMN IF NOT EXISTS cnk VARCHAR(7);

ALTER TABLE dt_posology_templates
    DROP CONSTRAINT IF EXISTS dt_posology_templates_company_id_language_code_posology_text_key,
    DROP CONSTRAINT IF EXISTS dt_posology_templates_cnk_format_check,
    ADD CONSTRAINT dt_posology_templates_cnk_format_check
        CHECK (cnk IS NULL OR cnk ~ '^[0-9]{7}$');

CREATE UNIQUE INDEX IF NOT EXISTS dt_posology_templates_favorite_uidx
    ON dt_posology_templates (company_id, language_code, posology_text)
    WHERE cnk IS NULL;

CREATE UNIQUE INDEX IF NOT EXISTS dt_posology_templates_cnk_language_uidx
    ON dt_posology_templates (company_id, cnk, language_code)
    WHERE cnk IS NOT NULL;

COMMENT ON COLUMN dt_posology_templates.cnk IS
    'When set, the posology is the company-specific reusable default for this CNK and language; NULL rows are generic favorites.';

COMMIT;

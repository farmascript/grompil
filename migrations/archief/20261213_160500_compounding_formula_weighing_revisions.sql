BEGIN;

ALTER TABLE dt_company_compounding_weighings
    ADD COLUMN IF NOT EXISTS is_current BOOLEAN NOT NULL DEFAULT TRUE;

DROP INDEX IF EXISTS dt_company_compounding_weighings_pot_uidx;
CREATE UNIQUE INDEX dt_company_compounding_weighings_pot_uidx
    ON dt_company_compounding_weighings (company_id, preparation_line_id, analysis_register_id)
    WHERE is_current;

CREATE INDEX IF NOT EXISTS dt_company_compounding_weighings_revision_idx
    ON dt_company_compounding_weighings (company_id, preparation_id, is_current, preparation_line_id);

COMMIT;

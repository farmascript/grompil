BEGIN;

ALTER TABLE ct_company_compounding_settings
    ADD COLUMN chemical_results_per_page INTEGER NOT NULL DEFAULT 20
        CHECK (chemical_results_per_page BETWEEN 5 AND 100);

COMMIT;

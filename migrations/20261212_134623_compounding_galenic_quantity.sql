BEGIN;

ALTER TABLE dt_company_compounding_preparations
    ADD COLUMN IF NOT EXISTS galenic_quantity NUMERIC(12,6)
        CHECK (galenic_quantity IS NULL OR galenic_quantity > 0),
    ADD COLUMN IF NOT EXISTS galenic_unit VARCHAR(32) NOT NULL DEFAULT '';

WITH root AS (
    SELECT id FROM ft_dd_varia WHERE list_key = 'compounding_units' AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'compounding_units', 'pieces', '@compounding_unit_pieces@', root.id,
       'Unit for the total amount of dosage forms.', 80
FROM root
ON CONFLICT (list_key, "key") DO NOTHING;

INSERT INTO ft_substitutions (company_id, "key", "value", code)
VALUES
    (0, 'compounding_unit_pieces', 'stuks', 'NL'),
    (0, 'compounding_unit_pieces', 'unités', 'FR'),
    (0, 'compounding_unit_pieces', 'pieces', 'EN'),
    (0, 'compounding_unit_pieces', 'Stück', 'DE')
ON CONFLICT (company_id, "key", code) DO UPDATE
SET "value" = EXCLUDED."value", updated_at = now();

COMMENT ON COLUMN dt_company_compounding_preparations.galenic_quantity IS
    'Requested batch size or number of dosage forms for the selected galenic form.';
COMMENT ON COLUMN dt_company_compounding_preparations.galenic_unit IS
    'Unit for galenic_quantity, such as gr or pieces.';

COMMIT;

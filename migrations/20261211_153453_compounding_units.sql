BEGIN;

INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
VALUES ('compounding_units', '_root', '@dd_varia_root_compounding_units@', NULL,
        'Units used for prescribed, protocol and actual ingredient quantities.', 0)
ON CONFLICT (list_key, "key") DO NOTHING;

WITH root AS (
    SELECT id FROM ft_dd_varia WHERE list_key = 'compounding_units' AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'compounding_units', seed.item_key, '@' || seed.translation_key || '@', root.id,
       'Magistral ingredient quantity unit.', seed.sort_order
FROM root
CROSS JOIN (VALUES
    ('gr', 'compounding_unit_gr', 10),
    ('mg', 'compounding_unit_mg', 20),
    ('cc', 'compounding_unit_cc', 30),
    ('ml', 'compounding_unit_ml', 40),
    ('kg', 'compounding_unit_kg', 50),
    ('ie', 'compounding_unit_ie', 60),
    ('kie', 'compounding_unit_kie', 70)
) AS seed(item_key, translation_key, sort_order)
ON CONFLICT (list_key, "key") DO NOTHING;

INSERT INTO ft_substitutions (company_id, "key", "value", code)
VALUES
    (0, 'dd_varia_root_compounding_units', 'Eenheden voor magistrale bereidingen', 'NL'),
    (0, 'dd_varia_root_compounding_units', 'Unités pour préparations magistrales', 'FR'),
    (0, 'dd_varia_root_compounding_units', 'Units for magistral preparations', 'EN'),
    (0, 'dd_varia_root_compounding_units', 'Einheiten für magistrale Zubereitungen', 'DE'),
    (0, 'compounding_unit_gr', 'gr', 'NL'), (0, 'compounding_unit_gr', 'gr', 'FR'),
    (0, 'compounding_unit_gr', 'gr', 'EN'), (0, 'compounding_unit_gr', 'gr', 'DE'),
    (0, 'compounding_unit_mg', 'mg', 'NL'), (0, 'compounding_unit_mg', 'mg', 'FR'),
    (0, 'compounding_unit_mg', 'mg', 'EN'), (0, 'compounding_unit_mg', 'mg', 'DE'),
    (0, 'compounding_unit_cc', 'cc', 'NL'), (0, 'compounding_unit_cc', 'cc', 'FR'),
    (0, 'compounding_unit_cc', 'cc', 'EN'), (0, 'compounding_unit_cc', 'cc', 'DE'),
    (0, 'compounding_unit_ml', 'ml', 'NL'), (0, 'compounding_unit_ml', 'ml', 'FR'),
    (0, 'compounding_unit_ml', 'ml', 'EN'), (0, 'compounding_unit_ml', 'ml', 'DE'),
    (0, 'compounding_unit_kg', 'kg', 'NL'), (0, 'compounding_unit_kg', 'kg', 'FR'),
    (0, 'compounding_unit_kg', 'kg', 'EN'), (0, 'compounding_unit_kg', 'kg', 'DE'),
    (0, 'compounding_unit_ie', 'IE', 'NL'), (0, 'compounding_unit_ie', 'IE', 'FR'),
    (0, 'compounding_unit_ie', 'IE', 'EN'), (0, 'compounding_unit_ie', 'IE', 'DE'),
    (0, 'compounding_unit_kie', 'kIE', 'NL'), (0, 'compounding_unit_kie', 'kIE', 'FR'),
    (0, 'compounding_unit_kie', 'kIE', 'EN'), (0, 'compounding_unit_kie', 'kIE', 'DE')
ON CONFLICT (company_id, "key", code) DO UPDATE
SET "value" = EXCLUDED."value", updated_at = now();

COMMIT;

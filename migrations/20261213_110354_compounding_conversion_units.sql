BEGIN;

-- Platform-managed units used to describe lot potency and compounding conversions.
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
VALUES ('compounding_conversion_units', '_root', '@ddv_comp_conv_root@', NULL,
        'Controlled units and ratios for magistral raw-material certificates.', 0)
ON CONFLICT (list_key, "key") DO NOTHING;

WITH root AS (
    SELECT id
    FROM ft_dd_varia
    WHERE list_key = 'compounding_conversion_units' AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'compounding_conversion_units', category.item_key,
       '@' || category.translation_key || '@', root.id, category.info, category.sort_order
FROM root
CROSS JOIN (VALUES
    ('biological_activity', 'ddv_comp_conv_biological_activity', 'Biological activity expressed per mass.', 10),
    ('mass_mass', 'ddv_comp_conv_mass_mass', 'Mass concentration, triturates and mass-based assay values.', 20),
    ('liquid_concentration', 'ddv_comp_conv_liquid_concentration', 'Mass/volume, volume/volume and drop-based liquid conversions.', 30),
    ('density', 'ddv_comp_conv_density', 'Density used to convert a liquid volume to a mass.', 40),
    ('chemical_corrections', 'ddv_comp_conv_chemical_corrections', 'Molar, electrolyte and assay correction units.', 50)
) AS category(item_key, translation_key, info, sort_order)
ON CONFLICT (list_key, "key") DO NOTHING;

WITH categories AS (
    SELECT id, "key"
    FROM ft_dd_varia
    WHERE list_key = 'compounding_conversion_units'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'compounding_conversion_units', unit.item_key,
       '@' || unit.translation_key || '@', categories.id, unit.info, unit.sort_order
FROM categories
JOIN (VALUES
    ('ie_per_mg', 'ddv_comp_conv_ie_per_mg', 'biological_activity', 'International units per milligram. Certificates may use IU/mg; enter that notation using this canonical IE/mg value.', 10),
    ('ie_per_g', 'ddv_comp_conv_ie_per_g', 'biological_activity', 'International units per gram. Certificates may use IU/g; enter that notation using this canonical IE/g value.', 20),
    ('enzyme_units_per_mg', 'ddv_comp_conv_enzyme_units_per_mg', 'biological_activity', 'Enzymatic units per milligram; distinct from international units.', 30),
    ('mg_per_g', 'ddv_comp_conv_mg_per_g', 'mass_mass', 'Milligrams of active substance per gram of mixture or triturate.', 10),
    ('mcg_per_g', 'ddv_comp_conv_mcg_per_g', 'mass_mass', 'Micrograms per gram. The label uses mcg to avoid confusion between µg and mg.', 20),
    ('percent_mass_mass', 'ddv_comp_conv_percent_mass_mass', 'mass_mass', 'Mass percentage, for example grams per 100 grams.', 30),
    ('g_per_100_g', 'ddv_comp_conv_g_per_100_g', 'mass_mass', 'Grams of substance per 100 grams of mixture.', 40),
    ('mg_per_kg', 'ddv_comp_conv_mg_per_kg', 'mass_mass', 'Milligrams per kilogram on a mass/mass basis.', 50),
    ('ppm', 'ddv_comp_conv_ppm', 'mass_mass', 'Parts per million. Interpret as mg/kg only where the certificate basis is mass/mass.', 60),
    ('mg_per_ml', 'ddv_comp_conv_mg_per_ml', 'liquid_concentration', 'Milligrams per millilitre.', 10),
    ('g_per_100_ml', 'ddv_comp_conv_g_per_100_ml', 'liquid_concentration', 'Grams per 100 millilitres.', 20),
    ('percent_mass_volume', 'ddv_comp_conv_percent_mass_volume', 'liquid_concentration', 'Mass/volume percentage: grams per 100 millilitres.', 30),
    ('percent_volume_volume', 'ddv_comp_conv_percent_volume_volume', 'liquid_concentration', 'Volume/volume percentage: millilitres per 100 millilitres.', 40),
    ('drops_per_g', 'ddv_comp_conv_drops_per_g', 'liquid_concentration', 'Number of drops per gram; the applicable dropper or reference must be known.', 50),
    ('drops_per_ml', 'ddv_comp_conv_drops_per_ml', 'liquid_concentration', 'Number of drops per millilitre; the applicable dropper or reference must be known.', 60),
    ('g_per_ml', 'ddv_comp_conv_g_per_ml', 'density', 'Density in grams per millilitre.', 10),
    ('g_per_mol', 'ddv_comp_conv_g_per_mol', 'chemical_corrections', 'Molar mass in grams per mole.', 10),
    ('conversion_factor', 'ddv_comp_conv_factor', 'chemical_corrections', 'Dimensionless correction factor, for example a salt-to-base or ester-to-base ratio.', 20),
    ('percent_dry_basis', 'ddv_comp_conv_percent_dry_basis', 'chemical_corrections', 'Assay or purity percentage expressed on a dry-substance basis.', 30),
    ('mmol', 'ddv_comp_conv_mmol', 'chemical_corrections', 'Amount of substance in millimoles.', 40),
    ('meq', 'ddv_comp_conv_meq', 'chemical_corrections', 'Amount of charge in milliequivalents.', 50),
    ('mmol_per_l', 'ddv_comp_conv_mmol_per_l', 'chemical_corrections', 'Millimoles per litre.', 60),
    ('meq_per_l', 'ddv_comp_conv_meq_per_l', 'chemical_corrections', 'Milliequivalents per litre.', 70)
) AS unit(item_key, translation_key, category_key, info, sort_order)
    ON categories."key" = unit.category_key
ON CONFLICT (list_key, "key") DO NOTHING;

WITH translations(translation_key, nl, fr, en, de) AS (
    VALUES
    ('ddv_comp_conv_root', 'Conversie-eenheden magistrale bereidingen', 'Unités de conversion des préparations magistrales', 'Compounding conversion units', 'Umrechnungseinheiten für Rezepturen'),
    ('ddv_comp_conv_biological_activity', 'Biologische activiteit naar massa', 'Activité biologique vers masse', 'Biological activity to mass', 'Biologische Aktivität zu Masse'),
    ('ddv_comp_conv_mass_mass', 'Verdunningen en concentraties (massa/massa)', 'Dilutions et concentrations (masse/masse)', 'Dilutions and concentrations (mass/mass)', 'Verdünnungen und Konzentrationen (Masse/Masse)'),
    ('ddv_comp_conv_liquid_concentration', 'Vloeistofconcentraties en druppels', 'Concentrations liquides et gouttes', 'Liquid concentrations and drops', 'Flüssigkeitskonzentrationen und Tropfen'),
    ('ddv_comp_conv_density', 'Dichtheid', 'Densité', 'Density', 'Dichte'),
    ('ddv_comp_conv_chemical_corrections', 'Chemische equivalentie en correcties', 'Équivalences et corrections chimiques', 'Chemical equivalence and corrections', 'Chemische Äquivalenz und Korrekturen'),
    ('ddv_comp_conv_ie_per_mg', 'IE/mg', 'UI/mg', 'IU/mg', 'I.E./mg'),
    ('ddv_comp_conv_ie_per_g', 'IE/g', 'UI/g', 'IU/g', 'I.E./g'),
    ('ddv_comp_conv_enzyme_units_per_mg', 'E/mg (enzymatische eenheden)', 'U/mg (unités enzymatiques)', 'U/mg (enzyme units)', 'E/mg (Enzymeinheiten)'),
    ('ddv_comp_conv_mg_per_g', 'mg/g', 'mg/g', 'mg/g', 'mg/g'),
    ('ddv_comp_conv_mcg_per_g', 'mcg/g', 'mcg/g', 'mcg/g', 'mcg/g'),
    ('ddv_comp_conv_percent_mass_mass', '% (m/m)', '% (m/m)', '% (w/w)', '% (m/m)'),
    ('ddv_comp_conv_g_per_100_g', 'g/100 g', 'g/100 g', 'g/100 g', 'g/100 g'),
    ('ddv_comp_conv_mg_per_kg', 'mg/kg', 'mg/kg', 'mg/kg', 'mg/kg'),
    ('ddv_comp_conv_ppm', 'ppm (m/m)', 'ppm (m/m)', 'ppm (w/w)', 'ppm (m/m)'),
    ('ddv_comp_conv_mg_per_ml', 'mg/ml', 'mg/ml', 'mg/ml', 'mg/ml'),
    ('ddv_comp_conv_g_per_100_ml', 'g/100 ml', 'g/100 ml', 'g/100 ml', 'g/100 ml'),
    ('ddv_comp_conv_percent_mass_volume', '% (m/v)', '% (m/v)', '% (w/v)', '% (m/V)'),
    ('ddv_comp_conv_percent_volume_volume', '% (v/v)', '% (v/v)', '% (v/v)', '% (v/v)'),
    ('ddv_comp_conv_drops_per_g', 'druppels/g', 'gouttes/g', 'drops/g', 'Tropfen/g'),
    ('ddv_comp_conv_drops_per_ml', 'druppels/ml', 'gouttes/ml', 'drops/ml', 'Tropfen/ml'),
    ('ddv_comp_conv_g_per_ml', 'g/ml', 'g/ml', 'g/ml', 'g/ml'),
    ('ddv_comp_conv_g_per_mol', 'g/mol', 'g/mol', 'g/mol', 'g/mol'),
    ('ddv_comp_conv_factor', 'factor', 'facteur', 'factor', 'Faktor'),
    ('ddv_comp_conv_percent_dry_basis', '% op droge stof', '% sur matière sèche', '% dry basis', '% auf Trockensubstanz'),
    ('ddv_comp_conv_mmol', 'mmol', 'mmol', 'mmol', 'mmol'),
    ('ddv_comp_conv_meq', 'mEq', 'mEq', 'mEq', 'mEq'),
    ('ddv_comp_conv_mmol_per_l', 'mmol/l', 'mmol/l', 'mmol/L', 'mmol/l'),
    ('ddv_comp_conv_meq_per_l', 'mEq/l', 'mEq/l', 'mEq/L', 'mEq/l')
), localized AS (
    SELECT translation_key, language_code, label
    FROM translations
    CROSS JOIN LATERAL (VALUES ('NL', nl), ('FR', fr), ('EN', en), ('DE', de)) AS lang(language_code, label)
)
INSERT INTO ft_substitutions (company_id, "key", "value", code)
SELECT 0, translation_key, label, language_code
FROM localized
ON CONFLICT (company_id, "key", code) DO UPDATE
SET "value" = EXCLUDED."value", updated_at = now();

COMMIT;

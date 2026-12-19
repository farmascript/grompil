INSERT INTO ft_substitutions (company_id, "key", "value", code)
VALUES
    (0, 'dispense_stock', 'Bestelrol', 'NL'),
    (0, 'dispense_stock', 'Stock', 'FR'),
    (0, 'dispense_stock', 'Stock', 'EN'),
    (0, 'dispense_stock', 'Lagerbestand', 'DE')
ON CONFLICT (company_id, "key", code) DO UPDATE
SET "value" = EXCLUDED."value", updated_at = now();

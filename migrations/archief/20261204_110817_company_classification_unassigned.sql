BEGIN;

WITH root AS (
    SELECT id
    FROM ft_dd_varia
    WHERE list_key = 'company_classification' AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'company_classification', 'unassigned', '@company_classification_unassigned@', root.id,
       'Company classification not yet assigned by platform administration.', 5
FROM root
ON CONFLICT (list_key, "key") DO NOTHING;

COMMIT;

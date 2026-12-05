-- Validate staged CSV rows and upsert shared catalog information.
-- Run after all headerless CSV chunks have been imported to
-- public.grompil_prod_cnk_info_stage through Adminer.

BEGIN;
SET LOCAL grompil.platform_operator = 'true';

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM public.grompil_prod_cnk_info_stage) THEN
        RAISE EXCEPTION 'The Adminer staging table is empty';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM public.grompil_prod_cnk_info_stage
        WHERE cnk IS NULL OR btrim(cnk) !~ '^[0-9]{7}$'
           OR (NULLIF(btrim(pp), '') IS NOT NULL AND btrim(pp) !~ '^[0-9]+([.][0-9]{1,4})?$')
           OR (NULLIF(btrim(ap), '') IS NOT NULL AND btrim(ap) !~ '^[0-9]+([.][0-9]{1,4})?$')
    ) THEN
        RAISE EXCEPTION 'Invalid CNK or price format in the Adminer staging table';
    END IF;

    IF EXISTS (
        SELECT btrim(cnk)
        FROM public.grompil_prod_cnk_info_stage
        WHERE btrim(cnk) NOT LIKE '09%'
        GROUP BY btrim(cnk)
        HAVING count(*) > 1
    ) THEN
        RAISE EXCEPTION 'Duplicate non-09 CNK found in the Adminer staging table';
    END IF;
END;
$$;

INSERT INTO public.dt_company_product_prices (
    company_id, company_product_id, cnk, price_type, amount,
    pp, ap, btw_code, code_vvd, code_type, code_wett, pp_type,
    verkoops_vorm, bewaarcode, recept_nodig, stup_nr, catalogue_source,
    vat_category, price_origin, created_by_user_code
)
SELECT
    NULL, NULL, btrim(cnk), 'catalog_info', NULL,
    NULLIF(btrim(pp), '')::NUMERIC(12,4), NULLIF(btrim(ap), '')::NUMERIC(12,4),
    NULLIF(btrim(btw), ''), NULLIF(btrim(code_vvd), ''), NULLIF(btrim(code_type), ''),
    NULLIF(btrim(code_wett), ''), NULLIF(btrim(pp_type), ''),
    NULLIF(btrim(verkoops_vorm), ''), NULLIF(btrim(bewaarcode), ''),
    NULLIF(btrim(recept_nodig), ''), NULLIF(btrim(stup_nr), ''),
    'prod_cnk_info.csv', COALESCE(NULLIF(btrim(btw), ''), ''), 'catalogue', NULL
FROM public.grompil_prod_cnk_info_stage
WHERE btrim(cnk) NOT LIKE '09%'
ON CONFLICT (cnk)
    WHERE price_type = 'catalog_info' AND company_id IS NULL AND is_active
DO UPDATE SET
    pp = EXCLUDED.pp,
    ap = EXCLUDED.ap,
    btw_code = EXCLUDED.btw_code,
    code_vvd = EXCLUDED.code_vvd,
    code_type = EXCLUDED.code_type,
    code_wett = EXCLUDED.code_wett,
    pp_type = EXCLUDED.pp_type,
    verkoops_vorm = EXCLUDED.verkoops_vorm,
    bewaarcode = EXCLUDED.bewaarcode,
    recept_nodig = EXCLUDED.recept_nodig,
    stup_nr = EXCLUDED.stup_nr,
    catalogue_source = EXCLUDED.catalogue_source,
    vat_category = EXCLUDED.vat_category,
    price_origin = EXCLUDED.price_origin,
    valid_from = CURRENT_DATE,
    valid_until = NULL,
    created_at = now();

SELECT
    count(*) AS staged_rows,
    count(*) FILTER (WHERE btrim(cnk) LIKE '09%') AS skipped_09_rows,
    count(*) FILTER (WHERE btrim(cnk) NOT LIKE '09%') AS imported_rows
FROM public.grompil_prod_cnk_info_stage;

COMMIT;

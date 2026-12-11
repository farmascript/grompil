-- Temporary import workspace for loading prod_cnk_info.csv through Adminer.
-- Run this only after the dt_company_product_prices schema migration.
-- Re-running this script intentionally clears any previous staged import.

DROP TABLE IF EXISTS public.grompil_prod_cnk_info_stage;

CREATE TABLE public.grompil_prod_cnk_info_stage (
    cnk TEXT,
    pp TEXT,
    btw TEXT,
    code_vvd TEXT,
    code_type TEXT,
    code_wett TEXT,
    pp_type TEXT,
    verkoops_vorm TEXT,
    bewaarcode TEXT,
    recept_nodig TEXT,
    stup_nr TEXT,
    ap TEXT,
    PRIMARY KEY (cnk)
);

REVOKE ALL ON TABLE public.grompil_prod_cnk_info_stage FROM PUBLIC;

COMMENT ON TABLE public.grompil_prod_cnk_info_stage IS
    'Temporary Adminer upload staging table for prod_cnk_info.csv; drop after import.';

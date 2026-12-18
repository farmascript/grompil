-- Use compact B-tree indexes for the dispensing catalog's prefix lookup.
-- Run once as the owner of the catalog tables before deploying the new search.
BEGIN;

DO $$
BEGIN
    IF to_regclass('public.xt_prod') IS NOT NULL THEN
        EXECUTE 'CREATE INDEX IF NOT EXISTS xt_prod_description_nl_prefix_idx
            ON public.xt_prod (lower(description_nl) text_pattern_ops)';
        EXECUTE 'CREATE INDEX IF NOT EXISTS xt_prod_description_fr_prefix_idx
            ON public.xt_prod (lower(description_fr) text_pattern_ops)';
    END IF;

    IF to_regclass('public.xt_sam_public_products') IS NOT NULL THEN
        EXECUTE 'CREATE INDEX IF NOT EXISTS sam_public_products_prescription_name_nl_prefix_idx
            ON public.xt_sam_public_products (lower(prescription_name_nl) text_pattern_ops)';
        EXECUTE 'CREATE INDEX IF NOT EXISTS sam_public_products_prescription_name_fr_prefix_idx
            ON public.xt_sam_public_products (lower(prescription_name_fr) text_pattern_ops)';
        EXECUTE 'CREATE INDEX IF NOT EXISTS sam_public_products_pack_display_nl_prefix_idx
            ON public.xt_sam_public_products (lower(pack_display_nl) text_pattern_ops)';
        EXECUTE 'CREATE INDEX IF NOT EXISTS sam_public_products_pack_display_fr_prefix_idx
            ON public.xt_sam_public_products (lower(pack_display_fr) text_pattern_ops)';
    END IF;
END;
$$;

COMMIT;

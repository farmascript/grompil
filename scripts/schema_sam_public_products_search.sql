-- Support case-insensitive name-prefix searches without optional extensions.
-- Run once after schema_sam_public_products.sql, as the table owner.

CREATE INDEX IF NOT EXISTS sam_public_products_prescription_name_nl_prefix_idx
    ON public.xt_sam_public_products (lower(prescription_name_nl) text_pattern_ops);

CREATE INDEX IF NOT EXISTS sam_public_products_prescription_name_fr_prefix_idx
    ON public.xt_sam_public_products (lower(prescription_name_fr) text_pattern_ops);

CREATE INDEX IF NOT EXISTS sam_public_products_pack_display_nl_prefix_idx
    ON public.xt_sam_public_products (lower(pack_display_nl) text_pattern_ops);

CREATE INDEX IF NOT EXISTS sam_public_products_pack_display_fr_prefix_idx
    ON public.xt_sam_public_products (lower(pack_display_fr) text_pattern_ops);

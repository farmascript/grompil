BEGIN;

ALTER TABLE public.xt_compounding_galenic_forms
    ADD COLUMN IF NOT EXISTS description_en VARCHAR(160) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS description_de VARCHAR(160) NOT NULL DEFAULT '';

COMMENT ON COLUMN public.xt_compounding_galenic_forms.description_en IS
    'English display label for this galenic form; blank labels fall back to Dutch in the selector.';
COMMENT ON COLUMN public.xt_compounding_galenic_forms.description_de IS
    'German display label for this galenic form; blank labels fall back to Dutch in the selector.';

COMMIT;

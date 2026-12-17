BEGIN;

ALTER TABLE public.xt_compounding_galenic_forms
    ADD COLUMN IF NOT EXISTS sort_order VARCHAR(32) COLLATE "C" NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS show_in_galenic_forms BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS date_peremption SMALLINT NULL
        CHECK (date_peremption IS NULL OR date_peremption BETWEEN 1 AND 32767);

WITH ordered_forms AS (
    SELECT form_code,
           row_number() OVER (ORDER BY description_nl COLLATE "C", form_code COLLATE "C") AS position
    FROM public.xt_compounding_galenic_forms
)
UPDATE public.xt_compounding_galenic_forms AS form
SET sort_order = lpad(ordered_forms.position::TEXT, 3, '0'),
    show_in_galenic_forms = form.is_active
FROM ordered_forms
WHERE ordered_forms.form_code = form.form_code
  AND (form.sort_order = '' OR form.sort_order IS NULL);

COMMENT ON COLUMN public.xt_compounding_galenic_forms.sort_order IS
    'ASCII/C-collated key used to order the galenic-form selection list.';
COMMENT ON COLUMN public.xt_compounding_galenic_forms.show_in_galenic_forms IS
    'Whether this galenic form is offered when entering a magistral preparation.';
COMMENT ON COLUMN public.xt_compounding_galenic_forms.date_peremption IS
    'Configured validity period in months for a preparation of this galenic form; NULL means unspecified.';

COMMIT;

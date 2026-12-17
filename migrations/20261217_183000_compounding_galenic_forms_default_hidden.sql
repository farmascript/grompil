BEGIN;

ALTER TABLE public.xt_compounding_galenic_forms
    ALTER COLUMN show_in_galenic_forms SET DEFAULT FALSE;

UPDATE public.xt_compounding_galenic_forms
SET show_in_galenic_forms = FALSE
WHERE show_in_galenic_forms IS DISTINCT FROM FALSE;

COMMIT;

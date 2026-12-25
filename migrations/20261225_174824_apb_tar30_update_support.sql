-- Allow APB TAR30 update-file operations while preserving each source record.
BEGIN;

ALTER TABLE public.xt_apb_tar30_rule
    DROP CONSTRAINT IF EXISTS xt_apb_tar30_rule_change_type_check;

ALTER TABLE public.xt_apb_tar30_rule
    ADD CONSTRAINT xt_apb_tar30_rule_change_type_check
    CHECK (change_type IN ('1', '2', '5', '7', '8'));

COMMIT;

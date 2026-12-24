BEGIN;

-- Duplicate checks must see scans in other open sessions for this company.
DROP POLICY IF EXISTS dt_dispensing_line_scans_company_duplicate_read
    ON public.dt_dispensing_line_scans;
CREATE POLICY dt_dispensing_line_scans_company_duplicate_read
    ON public.dt_dispensing_line_scans FOR SELECT
    USING (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT);

CREATE INDEX IF NOT EXISTS dt_dispensing_line_scans_raw_idx
    ON public.dt_dispensing_line_scans (company_id, gtin, raw_scan)
    WHERE serial_number = '';
CREATE INDEX IF NOT EXISTS st_dispensing_history_scans_raw_idx
    ON public.st_dispensing_history_scans (company_id, gtin, raw_scan)
    WHERE serial_number = '';

COMMIT;

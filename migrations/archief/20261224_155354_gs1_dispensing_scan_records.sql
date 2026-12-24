BEGIN;

CREATE TABLE IF NOT EXISTS public.dt_dispensing_line_scans (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    dispensing_session_id UUID NOT NULL,
    dispensing_line_id BIGINT NOT NULL REFERENCES public.dt_dispensing_lines(id) ON DELETE CASCADE,
    gtin VARCHAR(14) NOT NULL CHECK (gtin ~ '^[0-9]{14}$'),
    lot_number VARCHAR(20) NOT NULL DEFAULT '',
    expires_on DATE,
    serial_number VARCHAR(20) NOT NULL DEFAULT '',
    raw_scan VARCHAR(250) NOT NULL,
    scanned_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, dispensing_session_id)
        REFERENCES public.dt_dispensing_sessions(company_id, id) ON DELETE CASCADE,
    CHECK (lot_number <> '' OR expires_on IS NOT NULL OR serial_number <> '')
);
CREATE INDEX IF NOT EXISTS dt_dispensing_line_scans_line_idx
    ON public.dt_dispensing_line_scans (company_id, dispensing_session_id, dispensing_line_id, scanned_at, id);
CREATE INDEX IF NOT EXISTS dt_dispensing_line_scans_serial_idx
    ON public.dt_dispensing_line_scans (company_id, gtin, serial_number)
    WHERE serial_number <> '';

CREATE TABLE IF NOT EXISTS public.st_dispensing_history_scans (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    history_id BIGINT NOT NULL,
    party_type VARCHAR(16) NOT NULL CHECK (party_type IN ('customer', 'anonymous')),
    customer_code VARCHAR(6),
    party_name VARCHAR(260) NOT NULL,
    status_key VARCHAR(80) NOT NULL,
    session_prescription_number INTEGER NOT NULL DEFAULT 1,
    prescription_number BIGINT,
    dispensing_line_id BIGINT NOT NULL,
    cnk VARCHAR(7) NOT NULL CHECK (cnk ~ '^[0-9]{7}$'),
    gtin VARCHAR(14) NOT NULL CHECK (gtin ~ '^[0-9]{14}$'),
    lot_number VARCHAR(20) NOT NULL DEFAULT '',
    expires_on DATE,
    serial_number VARCHAR(20) NOT NULL DEFAULT '',
    raw_scan VARCHAR(250) NOT NULL,
    scanned_at TIMESTAMPTZ NOT NULL,
    archived_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, history_id)
        REFERENCES public.st_dispensing_history(company_id, id) ON DELETE CASCADE,
    CHECK (lot_number <> '' OR expires_on IS NOT NULL OR serial_number <> '')
);
CREATE INDEX IF NOT EXISTS st_dispensing_history_scans_history_idx
    ON public.st_dispensing_history_scans (company_id, history_id, cnk, id);
CREATE INDEX IF NOT EXISTS st_dispensing_history_scans_line_idx
    ON public.st_dispensing_history_scans (company_id, history_id, dispensing_line_id);
CREATE INDEX IF NOT EXISTS st_dispensing_history_scans_serial_idx
    ON public.st_dispensing_history_scans (company_id, gtin, serial_number)
    WHERE serial_number <> '';

ALTER TABLE public.dt_dispensing_line_scans ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS dt_dispensing_line_scans_owner_scope ON public.dt_dispensing_line_scans;
CREATE POLICY dt_dispensing_line_scans_owner_scope ON public.dt_dispensing_line_scans FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM public.dt_dispensing_sessions session
            WHERE session.id = dt_dispensing_line_scans.dispensing_session_id
              AND session.company_id = dt_dispensing_line_scans.company_id
              AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND session.state = 'open'
        )
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM public.dt_dispensing_sessions session
            WHERE session.id = dt_dispensing_line_scans.dispensing_session_id
              AND session.company_id = dt_dispensing_line_scans.company_id
              AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND session.state = 'open'
        )
    );

ALTER TABLE public.st_dispensing_history_scans ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS st_dispensing_history_scans_company_read ON public.st_dispensing_history_scans;
DROP POLICY IF EXISTS st_dispensing_history_scans_company_insert ON public.st_dispensing_history_scans;
CREATE POLICY st_dispensing_history_scans_company_read ON public.st_dispensing_history_scans FOR SELECT
    USING (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT);
CREATE POLICY st_dispensing_history_scans_company_insert ON public.st_dispensing_history_scans FOR INSERT
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM public.st_dispensing_history history
            WHERE history.id = st_dispensing_history_scans.history_id
              AND history.company_id = st_dispensing_history_scans.company_id
              AND (
                  history.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
                  OR EXISTS (
                      SELECT 1 FROM public.dt_dispensing_sessions session
                      WHERE session.company_id = history.company_id
                        AND session.source_history_id = history.id
                        AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
                        AND session.state = 'open'
                  )
              )
        )
    );

DO $$
DECLARE
    app_role TEXT;
BEGIN
    FOR app_role IN
        SELECT rolname FROM pg_roles
        WHERE rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    LOOP
        EXECUTE format('GRANT SELECT, INSERT, DELETE ON public.dt_dispensing_line_scans TO %I', app_role);
        EXECUTE format('GRANT SELECT, INSERT ON public.st_dispensing_history_scans TO %I', app_role);
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE public.dt_dispensing_line_scans_id_seq, public.st_dispensing_history_scans_id_seq TO %I', app_role);
    END LOOP;
END;
$$;

COMMIT;

BEGIN;

-- Dispensing corrections replace the saved line snapshot and update its header.
-- Keep both operations restricted to the active company tenant.
DROP POLICY IF EXISTS st_dispensing_history_company_update ON st_dispensing_history;
CREATE POLICY st_dispensing_history_company_update ON st_dispensing_history FOR UPDATE
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
    );

DROP POLICY IF EXISTS st_dispensing_history_lines_company_insert ON st_dispensing_history_lines;
CREATE POLICY st_dispensing_history_lines_company_insert ON st_dispensing_history_lines FOR INSERT
    WITH CHECK (EXISTS (
        SELECT 1 FROM st_dispensing_history history
        WHERE history.id = st_dispensing_history_lines.history_id
          AND history.company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
    ));

DROP POLICY IF EXISTS st_dispensing_history_lines_company_delete ON st_dispensing_history_lines;
CREATE POLICY st_dispensing_history_lines_company_delete ON st_dispensing_history_lines FOR DELETE
    USING (EXISTS (
        SELECT 1 FROM st_dispensing_history history
        WHERE history.id = st_dispensing_history_lines.history_id
          AND history.company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
    ));

COMMENT ON TABLE st_dispensing_history IS
    'Completed dispensing snapshots, retained as the source for authorized company corrections.';
COMMENT ON TABLE st_dispensing_history_lines IS
    'Product-line snapshots copied from completed dispensing sessions and replaced on authorized corrections.';

COMMIT;

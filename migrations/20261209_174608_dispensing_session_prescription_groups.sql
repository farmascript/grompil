BEGIN;

ALTER TABLE dt_dispensing_sessions
    ADD COLUMN IF NOT EXISTS next_session_prescription_number INTEGER NOT NULL DEFAULT 0;

ALTER TABLE dt_dispensing_parties
    ADD COLUMN IF NOT EXISTS session_prescription_number INTEGER NOT NULL DEFAULT 0;

ALTER TABLE dt_dispensing_lines
    ADD COLUMN IF NOT EXISTS session_prescription_number INTEGER NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS prescription_number BIGINT;

ALTER TABLE st_dispensing_history_lines
    ADD COLUMN IF NOT EXISTS session_prescription_number INTEGER NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS prescription_number BIGINT;

WITH party_groups AS (
    SELECT id,
           row_number() OVER (
               PARTITION BY company_id, dispensing_session_id
               ORDER BY CASE WHEN party_type = 'anonymous' THEN 0 ELSE 1 END, sort_order, id
           )::INTEGER AS session_prescription_number
    FROM dt_dispensing_parties
    WHERE session_prescription_number = 0
)
UPDATE dt_dispensing_parties party
SET session_prescription_number = party_groups.session_prescription_number
FROM party_groups
WHERE party.id = party_groups.id;

UPDATE dt_dispensing_lines line
SET session_prescription_number = party.session_prescription_number
FROM dt_dispensing_parties party
WHERE party.company_id = line.company_id
  AND party.dispensing_session_id = line.dispensing_session_id
  AND party.id = line.party_id;

UPDATE dt_dispensing_sessions session
SET next_session_prescription_number = COALESCE((
        SELECT MAX(party.session_prescription_number)
        FROM dt_dispensing_parties party
        WHERE party.company_id = session.company_id
          AND party.dispensing_session_id = session.id
    ), 0)
WHERE next_session_prescription_number = 0;

UPDATE st_dispensing_history_lines line
SET prescription_number = history.prescription_number
FROM st_dispensing_history history
WHERE history.id = line.history_id
  AND history.prescription_number IS NOT NULL
  AND line.prescription_number IS NULL;

DROP INDEX IF EXISTS dt_dispensing_lines_product_posology_uidx;
CREATE UNIQUE INDEX dt_dispensing_lines_product_posology_uidx
    ON dt_dispensing_lines (
        company_id, dispensing_session_id, party_id, session_prescription_number,
        cnk, amp_code, ampp_code, status_key, (md5(posology_text)), posology_language_code,
        (COALESCE(caregiver_code, ''::VARCHAR))
    );

COMMENT ON COLUMN dt_dispensing_parties.session_prescription_number IS
    'Current R-number group for this party in the open dispensing session.';
COMMENT ON COLUMN dt_dispensing_lines.session_prescription_number IS
    'Temporary prescription group number, unique within a dispensing work session.';
COMMENT ON COLUMN dt_dispensing_lines.prescription_number IS
    'Final company prescription number assigned at receipt preview or completion.';
COMMENT ON COLUMN st_dispensing_history_lines.session_prescription_number IS
    'Session prescription group number shown on the receipt.';
COMMENT ON COLUMN st_dispensing_history_lines.prescription_number IS
    'Final prescription number assigned to this history line.';

COMMIT;

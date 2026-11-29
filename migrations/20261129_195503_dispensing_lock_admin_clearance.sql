BEGIN;

ALTER TABLE dt_dispensing_sessions
    ADD COLUMN IF NOT EXISTS lock_cleared_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS lock_cleared_by_user_code VARCHAR(6)
        REFERENCES bt_users(user_code) ON DELETE RESTRICT;

COMMENT ON COLUMN dt_dispensing_sessions.lock_cleared_at IS
    'Time a company administrator cleared a stale prescription correction lock.';
COMMENT ON COLUMN dt_dispensing_sessions.lock_cleared_by_user_code IS
    'Company administrator who cleared a stale prescription correction lock.';

DROP POLICY IF EXISTS dt_dispensing_sessions_company_lock_admin_read ON dt_dispensing_sessions;
CREATE POLICY dt_dispensing_sessions_company_lock_admin_read ON dt_dispensing_sessions
    FOR SELECT
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND state = 'open'
        AND source_history_id IS NOT NULL
        AND EXISTS (
            SELECT 1
            FROM ct_company_users cu
            JOIN ct_company_roles cr
              ON cr.company_id = cu.company_id
             AND cr.id = cu.company_role_id
            WHERE cu.company_id = dt_dispensing_sessions.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active
              AND cu.approval_status = 'approved'
              AND cr.permissions ? 'company.settings.manage'
        )
    );

DROP POLICY IF EXISTS dt_dispensing_sessions_company_lock_admin_clear ON dt_dispensing_sessions;
CREATE POLICY dt_dispensing_sessions_company_lock_admin_clear ON dt_dispensing_sessions
    FOR UPDATE
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND state = 'open'
        AND source_history_id IS NOT NULL
        AND updated_at <= now() - interval '15 minutes'
        AND EXISTS (
            SELECT 1
            FROM ct_company_users cu
            JOIN ct_company_roles cr
              ON cr.company_id = cu.company_id
             AND cr.id = cu.company_role_id
            WHERE cu.company_id = dt_dispensing_sessions.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active
              AND cu.approval_status = 'approved'
              AND cr.permissions ? 'company.settings.manage'
        )
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND state = 'cancelled'
        AND source_history_id IS NOT NULL
        AND lock_cleared_at IS NOT NULL
        AND lock_cleared_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
    );

INSERT INTO ft_substitutions (company_id, "key", "value", code)
VALUES
    (0, 'dispensing_locks_title', 'Open prescription corrections', 'EN'),
    (0, 'dispensing_locks_intro', 'Review open correction sessions for this company. A lock can only be released after at least 15 minutes without activity.', 'EN'),
    (0, 'dispensing_locks_empty', 'There are no open prescription corrections.', 'EN'),
    (0, 'dispensing_locks_prescription', 'Prescription', 'EN'),
    (0, 'dispensing_locks_session', 'Dispensing session', 'EN'),
    (0, 'dispensing_locks_opened_by', 'Opened by', 'EN'),
    (0, 'dispensing_locks_last_activity', 'Last activity', 'EN'),
    (0, 'dispensing_locks_inactive_duration', 'Inactive for', 'EN'),
    (0, 'dispensing_locks_inactive_duration_unit', 'minutes', 'EN'),
    (0, 'dispensing_locks_status', 'Status', 'EN'),
    (0, 'dispensing_locks_actions', 'Actions', 'EN'),
    (0, 'dispensing_locks_inactive_minutes', '{minutes} min inactive', 'EN'),
    (0, 'dispensing_locks_active', 'Active', 'EN'),
    (0, 'dispensing_locks_stale', 'Stale', 'EN'),
    (0, 'dispensing_locks_clear', 'Release lock', 'EN'),
    (0, 'dispensing_locks_confirm', 'Release this stale lock? The correction session will be cancelled. The dispensing history will be preserved.', 'EN'),
    (0, 'dispensing_locks_cleared', 'The lock was released. The correction session was cancelled and its history preserved.', 'EN'),
    (0, 'dispensing_locks_not_stale', 'This session was recently active or has already been released.', 'EN'),
    (0, 'dispensing_locks_failed', 'The lock could not be released. Please try again later.', 'EN'),
    (0, 'dispensing_locks_title', 'Corrections de prescription ouvertes', 'FR'),
    (0, 'dispensing_locks_intro', 'Consultez les sessions de correction ouvertes pour cette entreprise. Un verrou ne peut être libéré qu’après au moins 15 minutes d’inactivité.', 'FR'),
    (0, 'dispensing_locks_empty', 'Aucune correction de prescription n’est ouverte.', 'FR'),
    (0, 'dispensing_locks_prescription', 'Prescription', 'FR'),
    (0, 'dispensing_locks_session', 'Session de délivrance', 'FR'),
    (0, 'dispensing_locks_opened_by', 'Ouverte par', 'FR'),
    (0, 'dispensing_locks_last_activity', 'Dernière activité', 'FR'),
    (0, 'dispensing_locks_inactive_duration', 'Inactive depuis', 'FR'),
    (0, 'dispensing_locks_inactive_duration_unit', 'minutes', 'FR'),
    (0, 'dispensing_locks_status', 'Statut', 'FR'),
    (0, 'dispensing_locks_actions', 'Actions', 'FR'),
    (0, 'dispensing_locks_inactive_minutes', 'Inactive depuis {minutes} min', 'FR'),
    (0, 'dispensing_locks_active', 'Active', 'FR'),
    (0, 'dispensing_locks_stale', 'En attente', 'FR'),
    (0, 'dispensing_locks_clear', 'Libérer le verrou', 'FR'),
    (0, 'dispensing_locks_confirm', 'Libérer ce verrou inactif ? La session de correction sera annulée. L’historique de délivrance sera conservé.', 'FR'),
    (0, 'dispensing_locks_cleared', 'Le verrou a été libéré. La session a été annulée et son historique est conservé.', 'FR'),
    (0, 'dispensing_locks_not_stale', 'Cette session a été active récemment ou a déjà été libérée.', 'FR'),
    (0, 'dispensing_locks_failed', 'Impossible de libérer le verrou. Veuillez réessayer plus tard.', 'FR'),
    (0, 'dispensing_locks_title', 'Offene Rezeptkorrekturen', 'DE'),
    (0, 'dispensing_locks_intro', 'Offene Korrektursitzungen dieses Unternehmens anzeigen. Eine Sperre kann erst nach mindestens 15 Minuten ohne Aktivität freigegeben werden.', 'DE'),
    (0, 'dispensing_locks_empty', 'Es sind keine offenen Rezeptkorrekturen vorhanden.', 'DE'),
    (0, 'dispensing_locks_prescription', 'Rezept', 'DE'),
    (0, 'dispensing_locks_session', 'Abgabesitzung', 'DE'),
    (0, 'dispensing_locks_opened_by', 'Geöffnet von', 'DE'),
    (0, 'dispensing_locks_last_activity', 'Letzte Aktivität', 'DE'),
    (0, 'dispensing_locks_inactive_duration', 'Inaktiv seit', 'DE'),
    (0, 'dispensing_locks_inactive_duration_unit', 'Minuten', 'DE'),
    (0, 'dispensing_locks_status', 'Status', 'DE'),
    (0, 'dispensing_locks_actions', 'Aktionen', 'DE'),
    (0, 'dispensing_locks_inactive_minutes', 'Seit {minutes} Min. inaktiv', 'DE'),
    (0, 'dispensing_locks_active', 'Aktiv', 'DE'),
    (0, 'dispensing_locks_stale', 'Verwaist', 'DE'),
    (0, 'dispensing_locks_clear', 'Sperre freigeben', 'DE'),
    (0, 'dispensing_locks_confirm', 'Diese verwaiste Sperre freigeben? Die Korrektursitzung wird abgebrochen. Der Abgabeverlauf bleibt erhalten.', 'DE'),
    (0, 'dispensing_locks_cleared', 'Die Sperre wurde freigegeben. Die Korrektursitzung wurde abgebrochen und der Verlauf bleibt erhalten.', 'DE'),
    (0, 'dispensing_locks_not_stale', 'Diese Sitzung war kürzlich aktiv oder wurde bereits freigegeben.', 'DE'),
    (0, 'dispensing_locks_failed', 'Die Sperre konnte nicht freigegeben werden. Bitte versuchen Sie es später erneut.', 'DE'),
    (0, 'dispensing_locks_title', 'Open receptcorrecties', 'NL'),
    (0, 'dispensing_locks_intro', 'Bekijk open correctiesessies van dit bedrijf. Een lock kan pas worden vrijgegeven na minstens 15 minuten zonder activiteit.', 'NL'),
    (0, 'dispensing_locks_empty', 'Er zijn geen open receptcorrecties.', 'NL'),
    (0, 'dispensing_locks_prescription', 'Recept', 'NL'),
    (0, 'dispensing_locks_session', 'Afleversessie', 'NL'),
    (0, 'dispensing_locks_opened_by', 'Geopend door', 'NL'),
    (0, 'dispensing_locks_last_activity', 'Laatste activiteit', 'NL'),
    (0, 'dispensing_locks_inactive_duration', 'Inactiefgrens', 'NL'),
    (0, 'dispensing_locks_inactive_duration_unit', 'minuten', 'NL'),
    (0, 'dispensing_locks_status', 'Status', 'NL'),
    (0, 'dispensing_locks_actions', 'Acties', 'NL'),
    (0, 'dispensing_locks_inactive_minutes', '{minutes} min inactief', 'NL'),
    (0, 'dispensing_locks_active', 'Actief', 'NL'),
    (0, 'dispensing_locks_stale', 'Hangend', 'NL'),
    (0, 'dispensing_locks_clear', 'Lock vrijgeven', 'NL'),
    (0, 'dispensing_locks_confirm', 'Deze hangende lock vrijgeven? De correctiesessie wordt geannuleerd. De afleverhistoriek blijft bewaard.', 'NL'),
    (0, 'dispensing_locks_cleared', 'De lock is vrijgegeven. De correctiesessie is geannuleerd en de historiek bleef bewaard.', 'NL'),
    (0, 'dispensing_locks_not_stale', 'Deze sessie is recent actief geweest of werd al vrijgegeven.', 'NL'),
    (0, 'dispensing_locks_failed', 'De lock kon niet worden vrijgegeven. Probeer later opnieuw.', 'NL')
ON CONFLICT (company_id, "key", code) DO UPDATE
SET "value" = EXCLUDED."value", updated_at = now();

COMMIT;
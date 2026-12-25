<?php
/**
 * @date_cre: Fri 2026-11-20 11:24:48
 * @date_mut: Thu 2026-12-24 16:41:05
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Manages per-tab dispensing sessions and their customer groups and product lines.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:dispensing_sessions
 */
declare(strict_types=1);

require_once __DIR__ . '/company_products.php';
require_once dirname(__DIR__) . '/src/pharmacy/tarification/TariffCalculationService.php';

/** Archive GS1 package identifiers alongside the completed dispensing record. */
function grompil_dispensing_archive_scan_records(int $companyId, int $historyId, string $sessionId): void
{
    $scanLocks = db_query_params(
        'dispensing.history_scans_archive_serial_locks',
        'SELECT pg_advisory_xact_lock(hashtextextended(scan.company_id::TEXT || \':\' || scan.gtin || \':\'
                    || COALESCE(NULLIF(scan.serial_number, \'\'), scan.raw_scan), 0))
         FROM dt_dispensing_line_scans scan
         WHERE scan.company_id = $1 AND scan.dispensing_session_id = $2::UUID
         ORDER BY scan.gtin, scan.serial_number, scan.id',
        [$companyId, $sessionId]
    );
    if (!$scanLocks) throw new RuntimeException('Could not lock GS1 identifiers before archiving.');
    $result = db_query_params(
        'dispensing.history_scans_archive',
        'INSERT INTO st_dispensing_history_scans (
            company_id, history_id, party_type, customer_code, party_name, status_key,
            session_prescription_number, prescription_number, dispensing_line_id, cnk, gtin, lot_number,
            expires_on, serial_number, raw_scan, scanned_at
         )
         SELECT line.company_id, $2, party.party_type, party.customer_code, party.display_name,
                line.status_key, line.session_prescription_number, line.prescription_number, line.id,
                line.cnk, scan.gtin, scan.lot_number, scan.expires_on, scan.serial_number,
                scan.raw_scan, scan.scanned_at
         FROM dt_dispensing_line_scans scan
         JOIN dt_dispensing_lines line ON line.id = scan.dispensing_line_id
           AND line.company_id = scan.company_id AND line.dispensing_session_id = scan.dispensing_session_id
         JOIN dt_dispensing_parties party ON party.id = line.party_id
           AND party.company_id = line.company_id AND party.dispensing_session_id = line.dispensing_session_id
         WHERE scan.company_id = $1 AND scan.dispensing_session_id = $3::UUID',
        [$companyId, $historyId, $sessionId]
    );
    if (!$result) throw new RuntimeException('Could not retain GS1 scan data in dispensing history.');
}

/** Return the retained GS1 package data for a completed dispensing record. */
function grompil_dispensing_history_scans(int $companyId, int $historyId): array
{
    $result = db_query_params(
        'dispensing.history_scans_load',
        'SELECT id, party_type, customer_code, party_name, status_key, session_prescription_number,
                prescription_number, dispensing_line_id, cnk, gtin, lot_number, expires_on::TEXT AS expiry_date,
                serial_number, raw_scan, scanned_at::TEXT AS scanned_at
         FROM st_dispensing_history_scans
         WHERE company_id = $1 AND history_id = $2
         ORDER BY scanned_at, id',
        [$companyId, $historyId]
    );
    $scans = [];
    while ($result && $row = pg_fetch_assoc($result)) {
        $scans[] = $row;
    }
    return $scans;
}

/**
 * Reconcile the stock effect of a completed dispensing history with its current lines.
 *
 * @param int $companyId Tenant identifier.
 * @param int $historyId Completed history record.
 * @param string $sessionId Open dispensing session being completed.
 * @param string $actorCode User completing the session.
 * @param bool $isCorrection Whether this replaces an existing history.
 * @return void
 */
function grompil_dispensing_sync_history_stock(
    int $companyId,
    int $historyId,
    string $sessionId,
    string $actorCode,
    bool $isCorrection
): void {
    $products = db_query_params(
        'dispensing.stock_ensure_products',
        'SELECT cnk, max(product_name_nl) AS description
         FROM dt_dispensing_lines
         WHERE company_id=$1 AND dispensing_session_id=$2::UUID
         GROUP BY cnk ORDER BY cnk',
        [$companyId, $sessionId]
    );
    while ($products && $product = pg_fetch_assoc($products)) {
        if (grompil_company_product_ensure_for_sale(
            $companyId,
            (string) $product['cnk'],
            (string) $product['description'],
            $actorCode
        ) === null) {
            throw new RuntimeException('Could not register dispensed product in company stock.');
        }
    }

    $targetsResult = db_query_params(
        'dispensing.stock_target_quantities',
        'SELECT product.id AS company_product_id, SUM(line.quantity)::INTEGER AS target_quantity
         FROM dt_dispensing_lines line
         JOIN ct_company_products product
           ON product.company_id=line.company_id AND product.cnk=line.cnk
         WHERE line.company_id=$1 AND line.dispensing_session_id=$2::UUID
         GROUP BY product.id',
        [$companyId, $sessionId]
    );
    $targets = [];
    while ($targetsResult && $target = pg_fetch_assoc($targetsResult)) {
        $targets[(int) $target['company_product_id']] = (int) $target['target_quantity'];
    }

    $current = [];
    if ($isCorrection) {
        $currentResult = db_query_params(
            'dispensing.stock_current_history_effect',
            'SELECT company_product_id, SUM(quantity_delta)::TEXT AS quantity_delta
             FROM st_company_product_stock_movements
             WHERE company_id=$1 AND dispensing_history_id=$2
             GROUP BY company_product_id',
            [$companyId, $historyId]
        );
        while ($currentResult && $row = pg_fetch_assoc($currentResult)) {
            $current[(int) $row['company_product_id']] = (int) round((float) $row['quantity_delta']);
        }
    }

    $productIds = array_unique(array_merge(array_keys($targets), array_keys($current)));
    $note = function_exists('fn_t') ? fn_t('dispensing_history_stock_note') : 'Dispensing history';
    $note = substr($note . ' #' . $historyId, 0, 500);
    foreach ($productIds as $productId) {
        $targetDelta = -(int) ($targets[$productId] ?? 0);
        if ($isCorrection) {
            $movementDelta = $targetDelta - (int) ($current[$productId] ?? 0);
            if ($movementDelta === 0) {
                continue;
            }
            $saved = grompil_company_product_record_stock_movement(
                $companyId,
                (int) $productId,
                'correction',
                (string) $movementDelta,
                $note,
                $actorCode,
                null,
                null,
                $historyId
            );
        } else {
            $saved = grompil_company_product_record_stock_movement(
                $companyId,
                (int) $productId,
                'dispense',
                (string) $targetDelta,
                $note,
                $actorCode,
                null,
                null,
                $historyId
            );
        }
        if (!$saved) {
            throw new RuntimeException('Could not record dispensing stock movement.');
        }
    }
}

/**
 * Format a customer's display name using its stored first name and an uppercase surname.
 *
 * @param string $firstName The customer's first name.
 * @param string $lastName The customer's surname.
 *
 * @return string The formatted display name.
 */
function grompil_dispensing_display_name(string $firstName, string $lastName): string
{
    $firstName = trim($firstName);
    $lastName = mb_strtoupper(trim($lastName), 'UTF-8');
    return trim($firstName . ' ' . $lastName);
}

/**
 * Identify prescription status keys that require a prescriber.
 *
 * @param string $statusKey Stable dispensing status key.
 * @return bool Whether the status represents a prescription.
 */
function grompil_dispensing_status_requires_caregiver(string $statusKey): bool
{
    static $requirementsByKey = null;
    if ($requirementsByKey === null) {
        $requirementsByKey = [];
        foreach (dd_varia_get_options('dispensing_statuses', '_root') as $statusOption) {
            if (is_bool($statusOption['need_prescription'] ?? null)) {
                $requirementsByKey[(string) $statusOption['key']] = $statusOption['need_prescription'];
            }
        }
    }

    $statusKey = strtolower(trim($statusKey));
    if (array_key_exists($statusKey, $requirementsByKey)) {
        return $requirementsByKey[$statusKey];
    }

    // Keep older status values safe while an existing database is being migrated.
    return in_array($statusKey, ['prescription', 'v'], true);
}

/**
 * Allocate the next prescription number for a company.
 *
 * @param int $companyId Company identifier.
 *
 * @return int The allocated prescription number.
 */
function grompil_dispensing_next_prescription_number(int $companyId): int
{
    $counter = db_query_params(
        'dispensing.prescription_number_next',
        'INSERT INTO dt_company_prescription_counters (company_id, last_number)
         VALUES ($1, 1)
         ON CONFLICT (company_id) DO UPDATE
             SET last_number = dt_company_prescription_counters.last_number + 1
         RETURNING last_number',
        [$companyId]
    );
    $counterRow = pg_fetch_assoc($counter);
    if (!$counterRow) throw new RuntimeException('Could not allocate prescription number.');
    return (int) $counterRow['last_number'];
}

/** Allocate or reuse the current R-number group for a party in a work session. */
function grompil_dispensing_session_prescription_group(
    int $companyId,
    string $sessionId,
    int $partyId,
    bool $startNew = false
): int {
    if (!$startNew) {
        $current = db_query_params(
            'dispensing.session_prescription_group_current',
            'SELECT session_prescription_number FROM dt_dispensing_parties
             WHERE company_id = $1 AND dispensing_session_id = $2::UUID AND id = $3',
            [$companyId, $sessionId, $partyId]
        );
        $row = pg_fetch_assoc($current);
        if (!$row) throw new RuntimeException('Dispensing party is unavailable for prescription numbering.');
        if ((int) $row['session_prescription_number'] > 0) return (int) $row['session_prescription_number'];
    }
    $allocated = db_query_params(
        'dispensing.session_prescription_group_next',
        'UPDATE dt_dispensing_sessions
         SET next_session_prescription_number = next_session_prescription_number + 1, updated_at = now()
         WHERE company_id = $1 AND id = $2::UUID AND state = \'open\'
         RETURNING next_session_prescription_number',
        [$companyId, $sessionId]
    );
    $number = (int) (pg_fetch_result($allocated, 0, 'next_session_prescription_number') ?: 0);
    if ($number < 1) throw new RuntimeException('Could not allocate a session prescription number.');
    $updated = db_query_params(
        'dispensing.session_prescription_group_set',
        'UPDATE dt_dispensing_parties SET session_prescription_number = $1
         WHERE company_id = $2 AND dispensing_session_id = $3::UUID AND id = $4',
        [$number, $companyId, $sessionId, $partyId]
    );
    if (pg_affected_rows($updated) !== 1) throw new RuntimeException('Could not assign session prescription number.');
    return $number;
}

/** Assign one permanent prescription number to every prescription group that needs one. */
function grompil_dispensing_reserve_line_prescription_numbers(
    int $companyId,
    string $sessionId,
    ?int $primaryNumber
): void {
    $groupLines = db_query_params(
        'dispensing.session_prescription_groups_reserve_list',
        'SELECT session_prescription_number, prescription_number, status_key
         FROM dt_dispensing_lines
         WHERE company_id = $1 AND dispensing_session_id = $2::UUID
         ORDER BY session_prescription_number, id',
        [$companyId, $sessionId]
    );
    $prescriptionGroups = [];
    while ($line = pg_fetch_assoc($groupLines)) {
        if (!grompil_dispensing_status_requires_caregiver((string) $line['status_key'])) continue;
        $groupNumber = (int) $line['session_prescription_number'];
        if (!isset($prescriptionGroups[$groupNumber])) {
            $prescriptionGroups[$groupNumber] = ['prescription_number' => null];
        }
        if ($line['prescription_number'] !== null) {
            $number = (int) $line['prescription_number'];
            $currentNumber = $prescriptionGroups[$groupNumber]['prescription_number'];
            if ($currentNumber === null || $number < $currentNumber) {
                $prescriptionGroups[$groupNumber]['prescription_number'] = $number;
            }
        }
    }
    $firstUnassigned = true;
    $usedNumbers = [];
    foreach ($prescriptionGroups as $groupNumber => $group) {
        $number = $group['prescription_number'];
        if ($number === null) {
            if ($firstUnassigned && $primaryNumber !== null && !isset($usedNumbers[$primaryNumber])) {
                $number = $primaryNumber;
            } else {
                $number = grompil_dispensing_next_prescription_number($companyId);
            }
        }
        db_query_params(
            'dispensing.session_prescription_group_number_set',
            'UPDATE dt_dispensing_lines SET prescription_number = $1
             WHERE company_id = $2 AND dispensing_session_id = $3::UUID
               AND session_prescription_number = $4 AND prescription_number IS NULL',
            [$number, $companyId, $sessionId, (int) $groupNumber]
        );
        $usedNumbers[$number] = true;
        $firstUnassigned = false;
    }
}

/**
 * Build the localized deceased-customer notice.
 *
 * @param string $deathDate The death date.
 * @param string $ageDisplay The age display.
 *
 * @return string The resulting text.
 */
function grompil_dispensing_deceased_display(string $deathDate, string $ageDisplay): string
{
    $formattedDate = fn_formatDateDisplay($deathDate);
    $formattedDate = preg_replace('/(\\d{2})-(\\d{2})-(\\d{4})/', '$1/$2/$3', $formattedDate) ?? $formattedDate;
    $template = fn_t($ageDisplay !== '' ? 'dispense_deceased_age_summary' : 'dispense_deceased_summary');
    return strtr($template, ['{date}' => $formattedDate, '{age}' => $ageDisplay]);
}

/**
 * JSON API for per-tab dispensing drafts and their customer groups/lines.
 *
 * @param int $companyId Company identifier.
 * @param string $actorCode The actor code.
 * @param array $statusByKey Dispensing statuses indexed by stable key.
 * @param string $walkinTitle Localized label for anonymous walk-in customers.
 *
 * @return never This function does not return.
 */
function grompil_dispensing_session_api(int $companyId, string $actorCode, array $statusByKey, string $walkinTitle): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $respond = static function (array $body, int $status = 200): never {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };

    $payload = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($payload)
        || !is_string($payload['csrf_token'] ?? null)
        || !hash_equals(csrf_token(), $payload['csrf_token'])) {
        $respond(['error' => 'request_rejected'], 403);
    }

    $sessionId = strtolower(trim((string) ($payload['session_id'] ?? '')));
    if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', $sessionId) !== 1) {
        $respond(['error' => 'invalid_session'], 400);
    }
    $action = (string) ($payload['action'] ?? '');
    $requestedStatusKey = strtolower(trim((string) ($payload['status_key'] ?? '')));
    if ($action === 'status_set' && !isset($statusByKey[$requestedStatusKey])) {
        $respond(['error' => 'invalid_status'], 400);
    }
    $statusKey = isset($statusByKey[$requestedStatusKey])
        ? $requestedStatusKey
        : (isset($statusByKey['free_sale']) ? 'free_sale' : (string) array_key_first($statusByKey));
    $transactionStarted = false;

    try {
        $session = false;
        if ($action === 'load') {
            $created = db_query_params(
                'dispensing.session_create',
                'INSERT INTO dt_dispensing_sessions (id, company_id, created_by_user_code, status_key)
                 VALUES ($1::UUID, $2, $3, $4)
                 ON CONFLICT (id) DO NOTHING RETURNING id',
                [$sessionId, $companyId, $actorCode, $statusKey]
            );
            $isNewSession = pg_num_rows($created) === 1;
            $session = db_query_params(
                'dispensing.session_load',
                'SELECT session.id, session.status_key,
                        source_history.prescription_number AS source_prescription_number,
                        source_history.completed_at AS source_completed_at
                 FROM dt_dispensing_sessions session
                 LEFT JOIN st_dispensing_history source_history
                   ON source_history.company_id = session.company_id AND source_history.id = session.source_history_id
                 WHERE session.id = $1::UUID AND session.company_id = $2
                   AND session.created_by_user_code = $3 AND session.state = \'open\'',
                [$sessionId, $companyId, $actorCode]
            );
            if (pg_num_rows($session) !== 1) {
                $respond(['error' => 'session_unavailable'], 404);
            }
            if (!$isNewSession) {
                db_query_params(
                    'dispensing.session_touch',
                    'UPDATE dt_dispensing_sessions SET updated_at = now()
                     WHERE id = $1::UUID AND company_id = $2 AND created_by_user_code = $3 AND state = \'open\'',
                    [$sessionId, $companyId, $actorCode]
                );
            }

            $initialCustomerCode = strtoupper(trim((string) ($payload['customer_code'] ?? '')));
            if ($initialCustomerCode !== '') {
                grompil_dispensing_session_add_customer($companyId, $sessionId, $initialCustomerCode);
            }
            db_query_params(
                'dispensing.session_add_anonymous',
                'INSERT INTO dt_dispensing_parties (company_id, dispensing_session_id, party_type, display_name)
                 VALUES ($1, $2::UUID, \'anonymous\', $3)
                 ON CONFLICT (company_id, dispensing_session_id) WHERE party_type = \'anonymous\' DO NOTHING',
                [$companyId, $sessionId, fn_t('dispense_walkin_title')]
            );
            $anonymous = db_query_params(
                'dispensing.session_anonymous_party_id',
                'SELECT id FROM dt_dispensing_parties
                 WHERE company_id = $1 AND dispensing_session_id = $2::UUID AND party_type = \'anonymous\'',
                [$companyId, $sessionId]
            );
            $anonymousPartyId = (int) (pg_fetch_result($anonymous, 0, 'id') ?: 0);
            if ($anonymousPartyId > 0) {
                grompil_dispensing_session_prescription_group($companyId, $sessionId, $anonymousPartyId);
            }
            $statusKey = (string) (pg_fetch_result($session, 0, 'status_key') ?: $statusKey);
            $sessionSourcePrescriptionNumber = pg_fetch_result($session, 0, 'source_prescription_number');
            $sessionSourceCompletedAt = pg_fetch_result($session, 0, 'source_completed_at');
        } else {
            $session = db_query_params(
                'dispensing.session_require_open',
                'SELECT id, status_key FROM dt_dispensing_sessions
                 WHERE id = $1::UUID AND company_id = $2 AND created_by_user_code = $3 AND state = \'open\'',
                [$sessionId, $companyId, $actorCode]
            );
            if (pg_num_rows($session) !== 1) {
                $respond(['error' => 'session_unavailable'], 404);
            }
        }

        if ($action === 'heartbeat') {
            $touched = db_query_params(
                'dispensing.session_heartbeat',
                'UPDATE dt_dispensing_sessions SET updated_at = now()
                 WHERE id = $1::UUID AND company_id = $2 AND created_by_user_code = $3 AND state = \'open\'',
                [$sessionId, $companyId, $actorCode]
            );
            $respond(['active' => pg_affected_rows($touched) === 1]);
        }
        if ($action === 'status_set') {
            if (!isset($statusByKey[$statusKey])) {
                $respond(['error' => 'invalid_status'], 400);
            }
            $partyId = filter_var($payload['party_id'] ?? null, FILTER_VALIDATE_INT);
            if ($partyId === false || $partyId === null || $partyId < 1) {
                $respond(['error' => 'invalid_party'], 400);
            }
            $startNewGroup = !array_key_exists('start_new_group', $payload)
                || filter_var($payload['start_new_group'], FILTER_VALIDATE_BOOLEAN);
            $groupNumber = grompil_dispensing_session_prescription_group(
                $companyId, $sessionId, $partyId, $startNewGroup
            );
            db_query_params(
                'dispensing.session_status_update',
                'UPDATE dt_dispensing_sessions SET status_key = $1, updated_at = now()
                 WHERE id = $2::UUID AND company_id = $3 AND created_by_user_code = $4 AND state = \'open\'',
                [$statusKey, $sessionId, $companyId, $actorCode]
            );
            $respond([
                'status_key' => $statusKey,
                'session_prescription_number' => $groupNumber,
                'parties' => grompil_dispensing_session_parties($companyId, $sessionId, $walkinTitle),
            ]);
        }

        if ($action === 'prescription_group_start') {
            $partyId = filter_var($payload['party_id'] ?? null, FILTER_VALIDATE_INT);
            if ($partyId === false || $partyId === null || $partyId < 1) {
                $respond(['error' => 'invalid_party'], 400);
            }
            $groupNumber = grompil_dispensing_session_prescription_group($companyId, $sessionId, $partyId, true);
            $respond([
                'session_prescription_number' => $groupNumber,
                'parties' => grompil_dispensing_session_parties($companyId, $sessionId, $walkinTitle),
            ]);
        }

        if ($action === 'prescription_group_select') {
            $partyId = filter_var($payload['party_id'] ?? null, FILTER_VALIDATE_INT);
            $groupNumber = filter_var($payload['session_prescription_number'] ?? null, FILTER_VALIDATE_INT);
            if ($partyId === false || $partyId === null || $partyId < 1
                || $groupNumber === false || $groupNumber === null || $groupNumber < 1) {
                $respond(['error' => 'invalid_prescription_group'], 400);
            }
            $updatedParty = db_query_params(
                'dispensing.session_prescription_group_select',
                'UPDATE dt_dispensing_parties party
                 SET session_prescription_number = $1
                 WHERE party.company_id = $2 AND party.dispensing_session_id = $3::UUID AND party.id = $4
                   AND EXISTS (
                       SELECT 1 FROM dt_dispensing_lines line
                       WHERE line.company_id = party.company_id
                         AND line.dispensing_session_id = party.dispensing_session_id
                         AND line.party_id = party.id
                         AND line.session_prescription_number = $1
                   )
                 RETURNING party.id',
                [$groupNumber, $companyId, $sessionId, $partyId]
            );
            if (pg_num_rows($updatedParty) !== 1) {
                $respond(['error' => 'prescription_group_unavailable'], 409);
            }
            $respond([
                'session_prescription_number' => $groupNumber,
                'parties' => grompil_dispensing_session_parties($companyId, $sessionId, $walkinTitle),
            ]);
        }

        if ($action === 'last_patient') {
            $result = db_query_params(
                'dispensing.session_last_patient',
                'SELECT line.customer_code
                 FROM st_dispensing_history history
                 JOIN st_dispensing_history_lines line ON line.history_id = history.id
                 JOIN bt_customers customer
                   ON customer.company_id = history.company_id
                  AND customer.customer_code = line.customer_code
                  AND customer.is_active
                 WHERE history.company_id = $1
                   AND line.party_type = \'customer\'
                   AND NULLIF(line.customer_code, \'\') IS NOT NULL
                 ORDER BY history.completed_at DESC, history.id DESC, line.sort_order, line.id
                 LIMIT 1',
                [$companyId]
            );
            $row = pg_fetch_assoc($result);
            $respond($row
                ? ['customer_code' => (string) $row['customer_code']]
                : ['customer_code' => null]);
        }

        if ($action === 'party_add') {
            $customerCode = strtoupper(trim((string) ($payload['customer_code'] ?? '')));
            $partyId = grompil_dispensing_session_add_customer($companyId, $sessionId, $customerCode);
            $respond([
                'parties' => grompil_dispensing_session_parties($companyId, $sessionId, $walkinTitle),
                'active_party_id' => $partyId,
                'lines' => grompil_dispensing_session_lines($companyId, $sessionId, $walkinTitle),
            ]);
        }

        if ($action === 'party_lines_reassign') {
            $sourcePartyId = filter_var($payload['source_party_id'] ?? null, FILTER_VALIDATE_INT);
            $customerCode = strtoupper(trim((string) ($payload['customer_code'] ?? '')));
            if ($sourcePartyId === false || $sourcePartyId === null || $sourcePartyId < 1
                || preg_match('/^[A-Z0-9]{6}$/D', $customerCode) !== 1) {
                $respond(['error' => 'invalid_party'], 400);
            }
            $begin = db_query_params('dispensing.party_lines_reassign_begin', 'BEGIN');
            if (!$begin) throw new RuntimeException('Could not start party reassignment.');
            $transactionStarted = true;
            $sourceResult = db_query_params(
                'dispensing.party_lines_reassign_source',
                'SELECT id, party_type, customer_code
                 FROM dt_dispensing_parties
                 WHERE id = $1 AND company_id = $2 AND dispensing_session_id = $3::UUID
                 FOR UPDATE',
                [$sourcePartyId, $companyId, $sessionId]
            );
            $sourceParty = pg_fetch_assoc($sourceResult);
            if (!$sourceParty || !in_array($sourceParty['party_type'], ['anonymous', 'customer'], true)) {
                db_query_params('dispensing.party_lines_reassign_rollback_source', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'party_unavailable'], 404);
            }
            $targetPartyId = grompil_dispensing_session_add_customer($companyId, $sessionId, $customerCode);
            if ($targetPartyId === (int) $sourcePartyId) {
                db_query_params('dispensing.party_lines_reassign_rollback_same', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'same_party'], 409);
            }
            $sourceLinesResult = db_query_params(
                'dispensing.party_lines_reassign_lines',
                'SELECT id, cnk, amp_code, ampp_code, status_key, caregiver_code,
                        posology_text, posology_language_code, quantity
                 FROM dt_dispensing_lines
                 WHERE company_id = $1 AND dispensing_session_id = $2::UUID AND party_id = $3
                 ORDER BY id FOR UPDATE',
                [$companyId, $sessionId, (int) $sourcePartyId]
            );
            while ($sourceLine = pg_fetch_assoc($sourceLinesResult)) {
                $targetLineResult = db_query_params(
                    'dispensing.party_lines_reassign_match',
                    'SELECT id, quantity
                     FROM dt_dispensing_lines
                     WHERE company_id = $1 AND dispensing_session_id = $2::UUID AND party_id = $3
                       AND cnk = $4 AND amp_code = $5 AND ampp_code = $6 AND status_key = $7
                       AND caregiver_code IS NOT DISTINCT FROM $8
                       AND posology_text = $9 AND posology_language_code = $10
                     FOR UPDATE',
                    [$companyId, $sessionId, $targetPartyId, $sourceLine['cnk'], $sourceLine['amp_code'],
                        $sourceLine['ampp_code'], $sourceLine['status_key'], $sourceLine['caregiver_code'],
                        $sourceLine['posology_text'], $sourceLine['posology_language_code']]
                );
                $targetLine = pg_fetch_assoc($targetLineResult);
                if ($targetLine) {
                    $mergedQuantity = (int) $targetLine['quantity'] + (int) $sourceLine['quantity'];
                    if ($mergedQuantity > 999) {
                        db_query_params('dispensing.party_lines_reassign_rollback_quantity', 'ROLLBACK');
                        $transactionStarted = false;
                        $respond(['error' => 'quantity_limit'], 409);
                    }
                    db_query_params(
                        'dispensing.party_lines_reassign_merge',
                        'UPDATE dt_dispensing_lines SET quantity = $1, updated_at = now()
                         WHERE id = $2 AND company_id = $3 AND dispensing_session_id = $4::UUID',
                        [$mergedQuantity, (int) $targetLine['id'], $companyId, $sessionId]
                    );
                    db_query_params(
                        'dispensing.party_lines_reassign_remove_source',
                        'DELETE FROM dt_dispensing_lines
                         WHERE id = $1 AND company_id = $2 AND dispensing_session_id = $3::UUID',
                        [(int) $sourceLine['id'], $companyId, $sessionId]
                    );
                } else {
                    db_query_params(
                        'dispensing.party_lines_reassign_move',
                        'UPDATE dt_dispensing_lines SET party_id = $1, updated_at = now()
                         WHERE id = $2 AND company_id = $3 AND dispensing_session_id = $4::UUID',
                        [$targetPartyId, (int) $sourceLine['id'], $companyId, $sessionId]
                    );
                }
            }
            db_query_params('dispensing.party_lines_reassign_commit', 'COMMIT');
            $transactionStarted = false;
            $respond([
                'parties' => grompil_dispensing_session_parties($companyId, $sessionId, $walkinTitle),
                'lines' => grompil_dispensing_session_lines($companyId, $sessionId, $walkinTitle),
                'active_party_id' => $targetPartyId,
            ]);
        }

        if ($action === 'party_caregiver_set') {
            $partyId = filter_var($payload['party_id'] ?? null, FILTER_VALIDATE_INT);
            $caregiverCode = strtoupper(trim((string) ($payload['caregiver_code'] ?? '')));
            if ($partyId === false || $partyId === null || preg_match('/^[A-Z0-9]{6}$/D', $caregiverCode) !== 1) {
                $respond(['error' => 'invalid_caregiver'], 400);
            }
            $caregiverCheck = db_query_params(
                'dispensing.session_party_caregiver_validate',
                'SELECT caregiver_code FROM bt_caregivers
                 WHERE caregiver_code = $1 AND is_active
                   AND caregiver_type_key IN (\'physician\', \'dentist\')
                   AND (owner_company_id IS NULL OR owner_company_id = $2)',
                [$caregiverCode, $companyId]
            );
            if (pg_num_rows($caregiverCheck) !== 1) {
                $respond(['error' => 'invalid_caregiver'], 400);
            }
            $updatedParty = db_query_params(
                'dispensing.session_party_caregiver_update',
                'UPDATE dt_dispensing_parties
                 SET caregiver_code = $1
                 WHERE id = $2 AND company_id = $3 AND dispensing_session_id = $4::UUID
                 RETURNING id',
                [$caregiverCode, $partyId, $companyId, $sessionId]
            );
            if (pg_num_rows($updatedParty) !== 1) {
                $respond(['error' => 'party_unavailable'], 409);
            }
            $respond([
                'parties' => grompil_dispensing_session_parties($companyId, $sessionId, $walkinTitle),
                'lines' => grompil_dispensing_session_lines($companyId, $sessionId, $walkinTitle),
            ]);
        }

        if (in_array($action, ['prescription_copy', 'history_copy'], true)) {
            $historyIdRequested = null;
            $prescriptionNumber = null;
            if ($action === 'history_copy') {
                $rawHistoryId = trim((string) ($payload['history_id'] ?? ''));
                if (preg_match('/^[1-9][0-9]{0,18}$/D', $rawHistoryId) !== 1
                    || (strlen($rawHistoryId) === 19 && strcmp($rawHistoryId, '9223372036854775807') > 0)) {
                    $respond(['error' => 'invalid_history_id'], 400);
                }
                $historyIdRequested = $rawHistoryId;
            } else {
                $rawPrescriptionNumber = trim((string) ($payload['prescription_number'] ?? ''));
                $normalizedPrescriptionNumber = ltrim($rawPrescriptionNumber, '0');
                $normalizedPrescriptionNumber = $normalizedPrescriptionNumber === '' ? '0' : $normalizedPrescriptionNumber;
                if (preg_match('/^[0-9]{1,19}$/D', $rawPrescriptionNumber) !== 1
                    || strlen($normalizedPrescriptionNumber) > 19
                    || (strlen($normalizedPrescriptionNumber) === 19
                        && strcmp($normalizedPrescriptionNumber, '9223372036854775807') > 0)) {
                    $respond(['error' => 'invalid_prescription_number'], 400);
                }
                $prescriptionNumber = (int) $normalizedPrescriptionNumber;
            }
            db_query_params('dispensing.prescription_copy_begin', 'BEGIN');
            $transactionStarted = true;
            $sessionState = db_query_params(
                'dispensing.prescription_copy_session_state',
                'SELECT session.source_history_id,
                        EXISTS (
                            SELECT 1 FROM dt_dispensing_lines line
                            WHERE line.company_id = session.company_id
                              AND line.dispensing_session_id = session.id
                        ) AS has_lines
                 FROM dt_dispensing_sessions session
                 WHERE session.company_id = $1 AND session.id = $2::UUID
                   AND session.created_by_user_code = $3 AND session.state = \'open\'
                 FOR UPDATE',
                [$companyId, $sessionId, $actorCode]
            );
            $sessionStateRow = pg_fetch_assoc($sessionState);
            if (!$sessionStateRow) {
                db_query_params('dispensing.prescription_copy_rollback_session', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'session_unavailable'], 404);
            }
            if ($sessionStateRow['source_history_id'] !== null || $sessionStateRow['has_lines'] === 't') {
                db_query_params('dispensing.prescription_copy_rollback_not_empty', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'session_not_empty'], 409);
            }
            $historyRows = db_query_params(
                'dispensing.prescription_copy_source',
                'SELECT history.id AS history_id, history.prescription_number, history.completed_at,
                        line.party_type, line.customer_code, line.party_name, line.status_key,
                        line.session_prescription_number, line.prescription_number,
                        line.caregiver_code, line.posology_text, line.posology_language_code,
                        line.cnk, line.amp_code, line.ampp_code,
                        line.product_name_nl, line.product_name_fr,
                        line.package_display_nl, line.package_display_fr, line.quantity, line.sort_order
                 FROM st_dispensing_history history
                 JOIN st_dispensing_history_lines line ON line.history_id = history.id
                 WHERE history.company_id = $1
                   AND (($2::BIGINT IS NOT NULL AND history.id = $2::BIGINT)
                     OR ($2::BIGINT IS NULL AND history.prescription_number = $3::BIGINT))
                 ORDER BY history.completed_at, history.id, line.sort_order, line.id',
                [$companyId, $historyIdRequested, $prescriptionNumber]
            );
            $sourceLines = [];
            while ($sourceLine = pg_fetch_assoc($historyRows)) {
                $sourceLines[] = $sourceLine;
            }
            if ($sourceLines === []) {
                db_query_params('dispensing.prescription_copy_rollback_missing', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => $action === 'history_copy' ? 'history_not_found' : 'prescription_not_found'], 404);
            }
            $historyId = (int) $sourceLines[0]['history_id'];
            $alreadyBeingCorrected = db_query_params(
                'dispensing.prescription_copy_already_open',
                'SELECT 1 FROM dt_dispensing_sessions
                 WHERE company_id = $1 AND source_history_id = $2 AND state = \'open\' AND id <> $3::UUID
                 LIMIT 1',
                [$companyId, $historyId, $sessionId]
            );
            if (pg_num_rows($alreadyBeingCorrected) > 0) {
                db_query_params('dispensing.prescription_copy_rollback_open', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'prescription_already_open'], 409);
            }

            $activePartyId = 0;
            $defaultStatusKey = '';
            $activePartyIsPrescription = false;
            $copiedSessionGroups = [];
            foreach ($sourceLines as $sourceLine) {
                $lineStatusKey = strtolower(trim((string) $sourceLine['status_key']));
                $isPrescriptionLine = grompil_dispensing_status_requires_caregiver($lineStatusKey);
                $isPrescriptionCustomerLine = $isPrescriptionLine && $sourceLine['party_type'] === 'customer';
                if (!isset($statusByKey[$lineStatusKey])) {
                    throw new InvalidArgumentException('prescription_status_unavailable');
                }
                if ($defaultStatusKey === '') {
                    $defaultStatusKey = $lineStatusKey;
                }

                if ($sourceLine['party_type'] === 'anonymous') {
                    db_query_params(
                        'dispensing.prescription_copy_anonymous_party_add',
                        'INSERT INTO dt_dispensing_parties (company_id, dispensing_session_id, party_type, display_name)
                         VALUES ($1, $2::UUID, \'anonymous\', $3)
                         ON CONFLICT (company_id, dispensing_session_id) WHERE party_type = \'anonymous\' DO NOTHING',
                        [$companyId, $sessionId, $walkinTitle]
                    );
                    $partyResult = db_query_params(
                        'dispensing.prescription_copy_anonymous_party_load',
                        'SELECT id FROM dt_dispensing_parties
                         WHERE company_id = $1 AND dispensing_session_id = $2::UUID AND party_type = \'anonymous\'',
                        [$companyId, $sessionId]
                    );
                } else {
                    $customerCode = strtoupper(trim((string) ($sourceLine['customer_code'] ?? '')));
                    if (preg_match('/^[A-Z0-9]{6}$/D', $customerCode) !== 1) {
                        throw new InvalidArgumentException('prescription_customer_unavailable');
                    }
                    $customerResult = db_query_params(
                        'dispensing.prescription_copy_customer_check',
                        'SELECT customer_code FROM bt_customers WHERE company_id = $1 AND customer_code = $2',
                        [$companyId, $customerCode]
                    );
                    if (pg_num_rows($customerResult) !== 1) {
                        throw new InvalidArgumentException('prescription_customer_unavailable');
                    }
                    db_query_params(
                        'dispensing.prescription_copy_customer_party_add',
                        'INSERT INTO dt_dispensing_parties (company_id, dispensing_session_id, party_type, customer_code, display_name)
                         VALUES ($1, $2::UUID, \'customer\', $3, $4)
                         ON CONFLICT (company_id, dispensing_session_id, customer_code)
                             WHERE customer_code IS NOT NULL DO NOTHING',
                        [$companyId, $sessionId, $customerCode, (string) $sourceLine['party_name']]
                    );
                    $partyResult = db_query_params(
                        'dispensing.prescription_copy_customer_party_load',
                        'SELECT id FROM dt_dispensing_parties
                         WHERE company_id = $1 AND dispensing_session_id = $2::UUID AND customer_code = $3',
                        [$companyId, $sessionId, $customerCode]
                    );
                }
                $partyId = (int) (pg_fetch_result($partyResult, 0, 'id') ?: 0);
                if ($partyId < 1) {
                    throw new RuntimeException('Could not create copied prescription party.');
                }
                $sessionGroupKey = $sourceLine['party_type'] . ':' . (string) ($sourceLine['customer_code'] ?? '')
                    . ':' . (int) ($sourceLine['session_prescription_number'] ?? 1);
                if (!isset($copiedSessionGroups[$sessionGroupKey])) {
                    $copiedSessionGroups[$sessionGroupKey] = grompil_dispensing_session_prescription_group(
                        $companyId, $sessionId, $partyId, true
                    );
                }
                if ($activePartyId === 0 || ($isPrescriptionCustomerLine && !$activePartyIsPrescription)) {
                    $activePartyId = $partyId;
                    $activePartyIsPrescription = $isPrescriptionCustomerLine;
                }
                if ($isPrescriptionLine && $sourceLine['party_type'] === 'customer') {
                    $defaultStatusKey = $lineStatusKey;
                }

                db_query_params(
                    'dispensing.prescription_copy_line',
                    'INSERT INTO dt_dispensing_lines (
                        company_id, dispensing_session_id, party_id, session_prescription_number, prescription_number,
                        status_key, caregiver_code,
                        posology_text, posology_language_code,
                        cnk, amp_code, ampp_code, product_name_nl, product_name_fr,
                        package_display_nl, package_display_fr, quantity, sort_order
                     ) VALUES ($1, $2::UUID, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, $14, $15, $16, $17, $18)
                     ON CONFLICT (
                        company_id, dispensing_session_id, party_id, session_prescription_number,
                        cnk, amp_code, ampp_code, status_key,
                        (md5(posology_text)), posology_language_code, (COALESCE(caregiver_code, \'\'::VARCHAR))
                     ) DO UPDATE SET quantity = LEAST(999, dt_dispensing_lines.quantity + EXCLUDED.quantity), updated_at = now()',
                    [$companyId, $sessionId, $partyId, $copiedSessionGroups[$sessionGroupKey],
                        $sourceLine['prescription_number'] === null ? null : (int) $sourceLine['prescription_number'],
                        $lineStatusKey, $sourceLine['caregiver_code'],
                        (string) $sourceLine['posology_text'], (string) $sourceLine['posology_language_code'],
                        (string) $sourceLine['cnk'], (string) $sourceLine['amp_code'], (string) $sourceLine['ampp_code'],
                        (string) $sourceLine['product_name_nl'], (string) $sourceLine['product_name_fr'],
                        (string) $sourceLine['package_display_nl'], (string) $sourceLine['package_display_fr'],
                        (int) $sourceLine['quantity'], (int) $sourceLine['sort_order']]
                );
            }
            db_query_params(
                'dispensing.prescription_copy_mark_session',
                'UPDATE dt_dispensing_sessions SET source_history_id = $1, updated_at = now()
                 WHERE company_id = $2 AND id = $3::UUID AND created_by_user_code = $4 AND state = \'open\'',
                [$historyId, $companyId, $sessionId, $actorCode]
            );
            db_query_params('dispensing.prescription_copy_commit', 'COMMIT');
            $transactionStarted = false;
            $respond([
                'copied' => true,
                'prescription_number' => $prescriptionNumber,
                'source_history_id' => $historyId,
                'source_prescription_number' => $sourceLines[0]['prescription_number'] === null
                    ? null : (int) $sourceLines[0]['prescription_number'],
                'source_completed_at' => (string) $sourceLines[0]['completed_at'],
                'default_status_key' => $defaultStatusKey,
                'active_party_id' => $activePartyId,
                'parties' => grompil_dispensing_session_parties($companyId, $sessionId, $walkinTitle),
                'lines' => grompil_dispensing_session_lines($companyId, $sessionId, $walkinTitle),
            ]);
        }

        if ($action === 'line_add') {
            $partyId = filter_var($payload['party_id'] ?? null, FILTER_VALIDATE_INT);
            $lineStatus = strtolower(trim((string) ($payload['status_key'] ?? '')));
            $quantity = filter_var($payload['quantity'] ?? 1, FILTER_VALIDATE_INT);
            $requestedCaregiverCode = strtoupper(trim((string) ($payload['caregiver_code'] ?? '')));
            $caregiverCode = $requestedCaregiverCode !== '' ? $requestedCaregiverCode : null;
            $cnk = preg_replace('/[ .-]/', '', trim((string) ($payload['cnk'] ?? ''))) ?? '';
            $ampCode = trim((string) ($payload['amp_code'] ?? ''));
            $amppCode = trim((string) ($payload['ampp_code'] ?? ''));
            $gs1Scan = $payload['gs1_scan'] ?? null;
            if ($gs1Scan !== null && !is_array($gs1Scan)) {
                $respond(['error' => 'invalid_gs1_scan'], 400);
            }
            if (is_array($gs1Scan)) {
                $gs1Scan = [
                    'gtin' => trim((string) ($gs1Scan['gtin'] ?? '')),
                    'lot_number' => trim((string) ($gs1Scan['lot_number'] ?? '')),
                    'expiry_date' => trim((string) ($gs1Scan['expiry_date'] ?? '')),
                    'serial_number' => trim((string) ($gs1Scan['serial_number'] ?? '')),
                    'raw_scan' => trim((string) ($gs1Scan['raw_scan'] ?? '')),
                ];
                $expiryDate = $gs1Scan['expiry_date'];
                $expiryObject = $expiryDate === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate);
                $expiryIsValid = $expiryDate === '' || ($expiryObject !== false && $expiryObject->format('Y-m-d') === $expiryDate);
                if (preg_match('/^[0-9]{14}$/D', $gs1Scan['gtin']) !== 1
                    || strlen($gs1Scan['lot_number']) > 20 || strlen($gs1Scan['serial_number']) > 20
                    || strlen($gs1Scan['raw_scan']) > 250 || $gs1Scan['raw_scan'] === '' || !$expiryIsValid
                    || ($gs1Scan['lot_number'] === '' && $expiryDate === '' && $gs1Scan['serial_number'] === '')) {
                    $respond(['error' => 'invalid_gs1_scan'], 400);
                }
            }
            if ($partyId === false || $partyId === null
                || $quantity === false || $quantity < 1 || $quantity > 999
                || !isset($statusByKey[$lineStatus])
                || preg_match('/^[0-9]{1,7}$/D', $cnk) !== 1
                || (($ampCode === '') !== ($amppCode === ''))
                || strlen($ampCode) > 80
                || strlen($amppCode) > 80) {
                $respond(['error' => 'invalid_line'], 400);
            }
            $partyCheck = db_query_params(
                'dispensing.session_line_party_check',
                'SELECT party.party_type, party.customer_code, party.caregiver_code AS party_caregiver_code,
                        customer.date_of_death, session.source_history_id
                 FROM dt_dispensing_parties party
                 JOIN dt_dispensing_sessions session
                   ON session.company_id = party.company_id AND session.id = party.dispensing_session_id
                 LEFT JOIN bt_customers customer
                   ON customer.company_id = party.company_id AND customer.customer_code = party.customer_code
                 WHERE party.id = $1 AND party.company_id = $2 AND party.dispensing_session_id = $3::UUID',
                [$partyId, $companyId, $sessionId]
            );
            $partyRow = pg_fetch_assoc($partyCheck);
            if (!$partyRow) {
                $respond(['error' => 'party_unavailable'], 409);
            }
            if ($caregiverCode === null && trim((string) ($partyRow['party_caregiver_code'] ?? '')) !== '') {
                $caregiverCode = (string) $partyRow['party_caregiver_code'];
            }
            if ($caregiverCode !== null) {
                $caregiverCheck = db_query_params(
                    'dispensing.session_line_add_caregiver_validate',
                    'SELECT caregiver_code FROM bt_caregivers
                     WHERE caregiver_code = $1 AND is_active
                       AND caregiver_type_key IN (\'physician\', \'dentist\')
                       AND (owner_company_id IS NULL OR owner_company_id = $2)',
                    [$caregiverCode, $companyId]
                );
                if (pg_num_rows($caregiverCheck) !== 1) {
                    $respond(['error' => 'invalid_caregiver'], 400);
                }
            }
            if (($partyRow['party_type'] ?? '') === 'customer' && trim((string) ($partyRow['date_of_death'] ?? '')) !== '') {
                $respond(['error' => 'deceased_customer'], 409);
            }
            $sessionPrescriptionNumber = grompil_dispensing_session_prescription_group(
                $companyId, $sessionId, $partyId
            );
            $product = null;
            if ($ampCode !== '') {
                $productResult = db_query_params(
                    'dispensing.session_product_validate',
                    'SELECT cnk, amp_code, ampp_code,
                            COALESCE(NULLIF(prescription_name_nl, \'\'), prescription_name_fr, official_name) AS product_name_nl,
                            COALESCE(prescription_name_fr, \'\') AS product_name_fr,
                            COALESCE(pack_display_nl, \'\') AS package_display_nl,
                            COALESCE(pack_display_fr, \'\') AS package_display_fr
                     FROM public.xt_sam_public_products
                     WHERE cnk = $1 AND amp_code = $2 AND ampp_code = $3
                       AND amp_status IN (\'AUTHORIZED\', \'REVOKED\', \'SUSPENDED\')
                       AND ampp_status IN (\'AUTHORIZED\', \'REVOKED\', \'SUSPENDED\')
                     ORDER BY CASE WHEN ampp_status = \'AUTHORIZED\' THEN 0 ELSE 1 END
                     LIMIT 1',
                    [$cnk, $ampCode, $amppCode]
                );
                $product = pg_fetch_assoc($productResult) ?: null;
            }
            if (in_array('xt_prod', grompil_company_product_catalog_sources(), true)) {
                $xtProductResult = db_query_params(
                    'dispensing.session_xt_prod_validate',
                    "SELECT cnk,
                            COALESCE(MAX(NULLIF(description_nl, '')) FILTER (WHERE volgcode = 0), MIN(NULLIF(description_nl, '')), '') AS product_name_nl,
                            COALESCE(MAX(NULLIF(description_fr, '')) FILTER (WHERE volgcode = 0), MIN(NULLIF(description_fr, '')), '') AS product_name_fr
                     FROM public.xt_prod WHERE cnk = $1 GROUP BY cnk",
                    [$cnk]
                );
                $xtProduct = pg_fetch_assoc($xtProductResult);
                if ($xtProduct) {
                    if ($product === null) {
                        $ampCode = '';
                        $amppCode = '';
                        $product = [
                            'cnk' => $cnk, 'amp_code' => '', 'ampp_code' => '',
                            'package_display_nl' => '', 'package_display_fr' => '',
                        ];
                    }
                    $product['product_name_nl'] = (string) $xtProduct['product_name_nl'];
                    $product['product_name_fr'] = (string) $xtProduct['product_name_fr'];
                }
            }
            if (!$product) {
                $respond(['error' => 'product_unavailable'], 404);
            }
            $priorProductHistory = [];
            if (($partyRow['party_type'] ?? '') === 'customer' && trim((string) ($partyRow['customer_code'] ?? '')) !== '') {
                try {
                    $historyResult = db_query_params(
                        'dispensing.session_line_prior_customer_product_history',
                        'SELECT history.completed_at, history.prescription_number,
                                COALESCE(NULLIF(btrim(line.caregiver_name), \'\'), \'\') AS prescriber_name
                         FROM st_dispensing_history_lines line
                         JOIN st_dispensing_history history ON history.id = line.history_id
                         WHERE history.company_id = $1 AND line.party_type = \'customer\'
                           AND line.customer_code = $2 AND line.cnk = $3
                           AND ($4::BIGINT IS NULL OR history.id <> $4::BIGINT)
                         ORDER BY history.completed_at DESC, history.id DESC, line.sort_order, line.id
                         LIMIT 5',
                        [$companyId, (string) $partyRow['customer_code'], $cnk, $partyRow['source_history_id']]
                    );
                    while ($historyResult && $historyRow = pg_fetch_assoc($historyResult)) {
                        $priorProductHistory[] = [
                            'completed_at' => (string) $historyRow['completed_at'],
                            'completed_at_display' => fn_formatDateDisplay((string) $historyRow['completed_at']),
                            'prescription_number' => $historyRow['prescription_number'] === null
                                ? null : (int) $historyRow['prescription_number'],
                            'prescriber_name' => (string) $historyRow['prescriber_name'],
                        ];
                    }
                } catch (Throwable $error) {
                    error_log('Previous patient product history unavailable: ' . get_class($error));
                }
            }
            $begin = db_query_params('dispensing.session_line_add_begin', 'BEGIN');
            if (!$begin) throw new RuntimeException('Could not start product add transaction.');
            $transactionStarted = true;
            if (is_array($gs1Scan)) {
                if ($gs1Scan['serial_number'] !== '') {
                    $scanLockValue = $companyId . ':' . $gs1Scan['gtin'] . ':' . $gs1Scan['serial_number'];
                    $scanLock = db_query_params(
                        'dispensing.session_line_scan_serial_lock',
                        'SELECT pg_advisory_xact_lock(hashtextextended($1, 0))',
                        [$scanLockValue]
                    );
                    if (!$scanLock) throw new RuntimeException('Could not lock the GS1 identifier.');
                    $duplicateScanResult = db_query_params(
                        'dispensing.session_line_scan_duplicate_check',
                        'SELECT EXISTS (
                            SELECT 1 FROM dt_dispensing_line_scans
                            WHERE company_id = $1 AND gtin = $2 AND serial_number = $3
                        ) OR EXISTS (
                            SELECT 1 FROM st_dispensing_history_scans
                            WHERE company_id = $1 AND gtin = $2 AND serial_number = $3
                        ) AS already_processed',
                        [$companyId, $gs1Scan['gtin'], $gs1Scan['serial_number']]
                    );
                    if (pg_fetch_result($duplicateScanResult, 0, 'already_processed') === 't') {
                        db_query_params('dispensing.session_line_scan_duplicate_rollback', 'ROLLBACK');
                        $transactionStarted = false;
                        $respond(['error' => 'duplicate_scan', 'product_name' => (string) $product['product_name_nl']], 409);
                    }
                }
            }
            $lineResult = db_query_params(
                'dispensing.session_line_add',
                'INSERT INTO dt_dispensing_lines (
                    company_id, dispensing_session_id, party_id, session_prescription_number,
                    status_key, caregiver_code, cnk, amp_code, ampp_code,
                    product_name_nl, product_name_fr, package_display_nl, package_display_fr, quantity
                 ) SELECT $1, $2::UUID, party.id, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13
                   FROM dt_dispensing_parties party
                   WHERE party.company_id = $1 AND party.dispensing_session_id = $2::UUID AND party.id = $14
                 ON CONFLICT (
                    company_id, dispensing_session_id, party_id, session_prescription_number,
                    cnk, amp_code, ampp_code, status_key,
                    (md5(posology_text)), posology_language_code, (COALESCE(caregiver_code, \'\'::VARCHAR))
                 )
                 DO UPDATE SET quantity = LEAST(999, dt_dispensing_lines.quantity + EXCLUDED.quantity), updated_at = now()
                 RETURNING id, party_id, status_key, cnk, amp_code, ampp_code,
                           product_name_nl, product_name_fr, package_display_nl, package_display_fr, quantity,
                           caregiver_code, posology_text, posology_language_code, session_prescription_number,
                           prescription_number',
                [$companyId, $sessionId, $sessionPrescriptionNumber, $lineStatus, $caregiverCode, $cnk, $ampCode, $amppCode,
                    (string) $product['product_name_nl'], (string) $product['product_name_fr'],
                    (string) $product['package_display_nl'], (string) $product['package_display_fr'], $quantity, $partyId]
            );
            $line = pg_fetch_assoc($lineResult);
            if (!$line) {
                db_query_params('dispensing.session_line_add_rollback_party', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'party_unavailable'], 409);
            }
            if (is_array($gs1Scan)) {
                $scanInsert = db_query_params(
                    'dispensing.session_line_scan_add',
                    'INSERT INTO dt_dispensing_line_scans (
                        company_id, dispensing_session_id, dispensing_line_id, gtin,
                        lot_number, expires_on, serial_number, raw_scan
                     ) VALUES ($1, $2::UUID, $3, $4, $5, NULLIF($6, \'\')::DATE, $7, $8)',
                    [$companyId, $sessionId, (int) $line['id'], $gs1Scan['gtin'], $gs1Scan['lot_number'],
                        $gs1Scan['expiry_date'], $gs1Scan['serial_number'], $gs1Scan['raw_scan']]
                );
                if (!$scanInsert) throw new RuntimeException('Could not store GS1 scan data.');
                if ($gs1Scan['expiry_date'] !== '') {
                    if (!grompil_company_product_set_catalog_vvd_if_blank($companyId, $cnk, $gs1Scan['expiry_date'])) {
                        throw new RuntimeException('Could not save the scanned expiry date.');
                    }
                }
            }
            $partyResult = db_query_params(
                'dispensing.session_line_party',
                'SELECT party.display_name, party.party_type, party.customer_code, customer.name_first, customer.name_last
                 FROM dt_dispensing_parties party
                 LEFT JOIN bt_customers customer
                   ON customer.company_id = party.company_id AND customer.customer_code = party.customer_code
                 WHERE party.id = $1 AND party.company_id = $2',
                [(int) $line['party_id'], $companyId]
            );
            $party = pg_fetch_assoc($partyResult) ?: ['display_name' => '', 'customer_code' => null];
            if (($party['party_type'] ?? '') === 'anonymous') {
                $party['display_name'] = $walkinTitle;
            } elseif (($party['customer_code'] ?? null) !== null) {
                $party['display_name'] = grompil_dispensing_display_name(
                    (string) ($party['name_first'] ?? ''), (string) ($party['name_last'] ?? '')
                );
            }
            if (($line['caregiver_code'] ?? '') !== '') {
                $caregiverNameResult = db_query_params(
                    'dispensing.session_line_add_caregiver_name',
                    'SELECT name_first, name_last FROM bt_caregivers WHERE caregiver_code = $1',
                    [(string) $line['caregiver_code']]
                );
                $caregiverName = pg_fetch_assoc($caregiverNameResult) ?: [];
                $line['caregiver_first'] = (string) ($caregiverName['name_first'] ?? '');
                $line['caregiver_last'] = (string) ($caregiverName['name_last'] ?? '');
            }
            $statusResult = db_query_params(
                'dispensing.session_line_status',
                'SELECT COALESCE(short_codes ->> $2, \'\') FROM ft_dd_varia
                 WHERE list_key = \'dispensing_statuses\' AND "key" = $1',
                [$lineStatus, strtoupper((string) ($_SESSION['language'] ?? 'NL'))]
            );
            $lineData = grompil_dispensing_session_line_data($line, $party, (string) pg_fetch_result($statusResult, 0, 0));
            $lineScanResult = db_query_params(
                'dispensing.session_line_scan_expiries',
                'SELECT string_agg(DISTINCT expires_on::TEXT, \', \' ORDER BY expires_on::TEXT) AS scan_expiry_dates
                 FROM dt_dispensing_line_scans
                 WHERE company_id = $1 AND dispensing_line_id = $2 AND expires_on IS NOT NULL',
                [$companyId, (int) $line['id']]
            );
            $lineData['scan_expiry_dates'] = (string) (pg_fetch_result($lineScanResult, 0, 'scan_expiry_dates') ?: '');
            $commit = db_query_params('dispensing.session_line_add_commit', 'COMMIT');
            if (!$commit) throw new RuntimeException('Could not commit product add transaction.');
            $transactionStarted = false;
            $lineData = grompil_dispensing_enrich_company_product_info($companyId, [$lineData]);
            $respond(['line' => $lineData[0], 'prior_product_history' => $priorProductHistory]);
        }

        if ($action === 'line_update') {
            $lineId = filter_var($payload['line_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($payload['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($lineId === false || $lineId === null || $quantity === false || $quantity === null || $quantity < 1 || $quantity > 999) {
                $respond(['error' => 'invalid_quantity'], 400);
            }
            $requestedLineStatus = array_key_exists('status_key', $payload)
                ? strtolower(trim((string) $payload['status_key']))
                : null;
            if ($requestedLineStatus !== null && !isset($statusByKey[$requestedLineStatus])) {
                $respond(['error' => 'invalid_status'], 400);
            }
            $requestedPartyId = array_key_exists('party_id', $payload)
                ? filter_var($payload['party_id'], FILTER_VALIDATE_INT)
                : null;
            if ($requestedPartyId === false || ($requestedPartyId !== null && $requestedPartyId < 1)) {
                $respond(['error' => 'invalid_party'], 400);
            }
            db_query_params('dispensing.session_line_update_begin', 'BEGIN');
            $transactionStarted = true;
            $targetResult = db_query_params(
                'dispensing.session_line_update_target',
                'SELECT id, party_id, session_prescription_number, status_key, caregiver_code, cnk, amp_code, ampp_code, quantity,
                        posology_text, posology_language_code
                 FROM dt_dispensing_lines
                 WHERE id = $1 AND company_id = $2 AND dispensing_session_id = $3::UUID
                 FOR UPDATE',
                [$lineId, $companyId, $sessionId]
            );
            $target = pg_fetch_assoc($targetResult);
            if (!$target) {
                db_query_params('dispensing.session_line_update_rollback_missing', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['updated' => false]);
            }
            $newStatus = $requestedLineStatus ?? (string) $target['status_key'];
            $newPartyId = $requestedPartyId ?? (int) $target['party_id'];
            $oldCaregiverCode = (string) ($target['caregiver_code'] ?? '');
            $requestedCaregiverCode = array_key_exists('caregiver_code', $payload)
                ? strtoupper(trim((string) $payload['caregiver_code']))
                : $oldCaregiverCode;
            $newCaregiverCode = $requestedCaregiverCode !== '' ? $requestedCaregiverCode : null;
            if ($newCaregiverCode !== null && $newCaregiverCode !== $oldCaregiverCode) {
                $caregiverCheck = db_query_params(
                    'dispensing.session_line_caregiver_validate',
                    'SELECT caregiver_code FROM bt_caregivers
                     WHERE caregiver_code = $1 AND is_active
                       AND caregiver_type_key IN (\'physician\', \'dentist\')
                       AND (owner_company_id IS NULL OR owner_company_id = $2)',
                    [$newCaregiverCode, $companyId]
                );
                if (pg_num_rows($caregiverCheck) !== 1) {
                    db_query_params('dispensing.session_line_update_rollback_caregiver', 'ROLLBACK');
                    $transactionStarted = false;
                    $respond(['error' => 'invalid_caregiver'], 400);
                }
            }
            $partyResult = db_query_params(
                'dispensing.session_line_update_party_validate',
                'SELECT party.id, party.party_type, customer.date_of_death
                 FROM dt_dispensing_parties party
                 LEFT JOIN bt_customers customer
                   ON customer.company_id = party.company_id AND customer.customer_code = party.customer_code
                 WHERE party.id = $1 AND party.company_id = $2 AND party.dispensing_session_id = $3::UUID',
                [$newPartyId, $companyId, $sessionId]
            );
            $newParty = pg_fetch_assoc($partyResult);
            if (!$newParty) {
                db_query_params('dispensing.session_line_update_rollback_party', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'invalid_party'], 400);
            }
            if (($newParty['party_type'] ?? '') === 'customer' && trim((string) ($newParty['date_of_death'] ?? '')) !== '') {
                db_query_params('dispensing.session_line_update_rollback_deceased', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'deceased_customer'], 409);
            }
            $lineMoved = $newStatus !== (string) $target['status_key']
                || $newPartyId !== (int) $target['party_id']
                || ($newCaregiverCode ?? '') !== $oldCaregiverCode;
            $newSessionGroupNumber = (int) ($target['session_prescription_number'] ?? 1);
            if ($newStatus !== (string) $target['status_key'] || $newPartyId !== (int) $target['party_id']) {
                $newSessionGroupNumber = grompil_dispensing_session_prescription_group(
                    $companyId, $sessionId, $newPartyId, true
                );
            }
            if ($lineMoved) {
                $duplicateResult = db_query_params(
                    'dispensing.session_line_update_duplicate',
                    'SELECT id, quantity FROM dt_dispensing_lines
                     WHERE company_id = $1 AND dispensing_session_id = $2::UUID AND party_id = $3
                       AND session_prescription_number = $4 AND status_key = $5 AND cnk = $6
                       AND amp_code = $7 AND ampp_code = $8
                       AND posology_text = $9 AND posology_language_code = $10
                       AND caregiver_code IS NOT DISTINCT FROM $11 AND id <> $12
                     FOR UPDATE',
                    [$companyId, $sessionId, $newPartyId, $newSessionGroupNumber, $newStatus, $target['cnk'],
                        $target['amp_code'], $target['ampp_code'], (string) $target['posology_text'],
                        (string) $target['posology_language_code'], $newCaregiverCode, $lineId]
                );
                $duplicate = pg_fetch_assoc($duplicateResult);
                if ($duplicate) {
                    $mergedQuantity = (int) $duplicate['quantity'] + $quantity;
                    if ($mergedQuantity > 999) {
                        db_query_params('dispensing.session_line_update_rollback_quantity', 'ROLLBACK');
                        $transactionStarted = false;
                        $respond(['error' => 'invalid_quantity'], 409);
                    }
                    db_query_params(
                        'dispensing.session_line_update_merge',
                        'UPDATE dt_dispensing_lines SET quantity = $1, updated_at = now() WHERE id = $2',
                        [$mergedQuantity, (int) $duplicate['id']]
                    );
                    db_query_params(
                        'dispensing.session_line_update_remove_source',
                        'DELETE FROM dt_dispensing_lines WHERE id = $1 AND company_id = $2 AND dispensing_session_id = $3::UUID',
                        [$lineId, $companyId, $sessionId]
                    );
                } else {
                    db_query_params(
                        'dispensing.session_line_update',
                        'UPDATE dt_dispensing_lines SET quantity = $1, status_key = $2, party_id = $3,
                         session_prescription_number = $4, prescription_number = NULL,
                         caregiver_code = $5, updated_at = now()
                         WHERE id = $6 AND company_id = $7 AND dispensing_session_id = $8::UUID',
                        [$quantity, $newStatus, $newPartyId, $newSessionGroupNumber, $newCaregiverCode,
                            $lineId, $companyId, $sessionId]
                    );
                }
            } else {
                db_query_params(
                    'dispensing.session_line_update',
                    'UPDATE dt_dispensing_lines SET quantity = $1, caregiver_code = $2, updated_at = now()
                     WHERE id = $3 AND company_id = $4 AND dispensing_session_id = $5::UUID',
                    [$quantity, $newCaregiverCode, $lineId, $companyId, $sessionId]
                );
            }
            db_query_params('dispensing.session_line_update_commit', 'COMMIT');
            $transactionStarted = false;
            $respond([
                'updated' => true,
                'lines' => grompil_dispensing_session_lines($companyId, $sessionId, $walkinTitle),
            ]);
        }

        if ($action === 'line_remove') {
            $lineId = filter_var($payload['line_id'] ?? null, FILTER_VALIDATE_INT);
            if ($lineId === false || $lineId === null) {
                $respond(['error' => 'invalid_line'], 400);
            }
            $removed = db_query_params(
                'dispensing.session_line_remove',
                'DELETE FROM dt_dispensing_lines
                 WHERE id = $1 AND company_id = $2 AND dispensing_session_id = $3::UUID',
                [$lineId, $companyId, $sessionId]
            );
            $respond(['removed' => pg_affected_rows($removed) === 1]);
        }

        if ($action === 'line_posology_set') {
            $lineId = filter_var($payload['line_id'] ?? null, FILTER_VALIDATE_INT);
            $posologyText = trim((string) ($payload['posology_text'] ?? ''));
            $languageCode = strtoupper(trim((string) ($payload['language_code'] ?? $_SESSION['language'] ?? 'NL')));
            $posologyLength = function_exists('mb_strlen') ? mb_strlen($posologyText, 'UTF-8') : strlen($posologyText);
            if ($lineId === false || $lineId === null || $posologyLength > 1000
                || !in_array($languageCode, ['NL', 'FR', 'EN', 'DE'], true)) {
                $respond(['error' => 'invalid_posology'], 400);
            }
            $posologyBegin = db_query_params('dispensing.session_line_posology_begin', 'BEGIN');
            if (!$posologyBegin) throw new RuntimeException('Could not start posology update.');
            $transactionStarted = true;
            $targetResult = db_query_params(
                'dispensing.session_line_posology_target',
                'SELECT id, party_id, status_key, caregiver_code, cnk, amp_code, ampp_code, quantity
                 FROM dt_dispensing_lines
                 WHERE id = $1 AND company_id = $2 AND dispensing_session_id = $3::UUID
                 FOR UPDATE',
                [$lineId, $companyId, $sessionId]
            );
            $target = pg_fetch_assoc($targetResult);
            if (!$target) {
                db_query_params('dispensing.session_line_posology_rollback_missing', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'line_unavailable'], 404);
            }
            $duplicateResult = db_query_params(
                'dispensing.session_line_posology_duplicate',
                'SELECT id, quantity FROM dt_dispensing_lines
                 WHERE company_id = $1 AND dispensing_session_id = $2::UUID AND party_id = $3
                   AND status_key = $4 AND cnk = $5 AND amp_code = $6 AND ampp_code = $7
                   AND posology_text = $8 AND posology_language_code = $9
                   AND caregiver_code IS NOT DISTINCT FROM $10 AND id <> $11
                 FOR UPDATE',
                [$companyId, $sessionId, (int) $target['party_id'], (string) $target['status_key'],
                    (string) $target['cnk'], (string) $target['amp_code'], (string) $target['ampp_code'],
                    $posologyText, $languageCode, $target['caregiver_code'], $lineId]
            );
            $duplicate = pg_fetch_assoc($duplicateResult);
            if ($duplicate) {
                $mergedQuantity = (int) $target['quantity'] + (int) $duplicate['quantity'];
                if ($mergedQuantity > 999) {
                    db_query_params('dispensing.session_line_posology_rollback_quantity', 'ROLLBACK');
                    $transactionStarted = false;
                    $respond(['error' => 'invalid_quantity'], 409);
                }
                db_query_params(
                    'dispensing.session_line_posology_merge',
                    'UPDATE dt_dispensing_lines SET quantity = $1, updated_at = now() WHERE id = $2',
                    [$mergedQuantity, (int) $duplicate['id']]
                );
                db_query_params(
                    'dispensing.session_line_posology_remove_source',
                    'DELETE FROM dt_dispensing_lines WHERE id = $1 AND company_id = $2 AND dispensing_session_id = $3::UUID',
                    [$lineId, $companyId, $sessionId]
                );
            } else {
                db_query_params(
                    'dispensing.session_line_posology_update',
                    'UPDATE dt_dispensing_lines
                     SET posology_text = $1, posology_language_code = $2, updated_at = now()
                     WHERE id = $3 AND company_id = $4 AND dispensing_session_id = $5::UUID',
                    [$posologyText, $languageCode, $lineId, $companyId, $sessionId]
                );
            }
            $posologyCommit = db_query_params('dispensing.session_line_posology_commit', 'COMMIT');
            if (!$posologyCommit) throw new RuntimeException('Could not commit posology update.');
            $transactionStarted = false;
            $respond(['lines' => grompil_dispensing_session_lines($companyId, $sessionId, $walkinTitle)]);
        }

        if ($action === 'posology_options') {
            $languageCode = strtoupper(trim((string) ($payload['language_code'] ?? $_SESSION['language'] ?? 'NL')));
            if (!in_array($languageCode, ['NL', 'FR', 'EN', 'DE'], true)) {
                $languageCode = 'NL';
            }
            $cnk = trim((string) ($payload['cnk'] ?? ''));
            $cnkPosology = null;
            if (preg_match('/^[0-9]{7}$/D', $cnk) === 1) {
                $cnkResult = db_query_params(
                    'dispensing.posology_cnk_get',
                    'SELECT posology_text, language_code FROM dt_posology_templates
                     WHERE company_id = $1 AND cnk = $2 AND language_code = $3
                       AND context_key = \'specialty\' AND is_active',
                    [$companyId, $cnk, $languageCode]
                );
                if ($cnkRow = pg_fetch_assoc($cnkResult)) {
                    $cnkPosology = ['text' => (string) $cnkRow['posology_text'], 'language_code' => (string) $cnkRow['language_code']];
                }
            }
            $favoritesResult = db_query_params(
                'dispensing.posology_templates_list',
                'SELECT id, posology_text FROM dt_posology_templates
                 WHERE company_id = $1 AND language_code = $2 AND context_key = \'specialty\'
                   AND is_active AND cnk IS NULL
                 ORDER BY id DESC LIMIT 100',
                [$companyId, $languageCode]
            );
            $favorites = [];
            while ($row = pg_fetch_assoc($favoritesResult)) {
                $favorites[] = ['id' => (int) $row['id'], 'text' => (string) $row['posology_text']];
            }
            $recentResult = db_query_params(
                'dispensing.posology_recent_list',
                'WITH recent AS (
                    SELECT DISTINCT ON (lower(btrim(line.posology_text)))
                           line.posology_text, history.completed_at, history.id AS history_id, line.sort_order, line.id
                    FROM st_dispensing_history_lines line
                    JOIN st_dispensing_history history ON history.id = line.history_id
                    WHERE history.company_id = $1 AND line.posology_language_code = $2
                      AND btrim(line.posology_text) <> \'\'
                    ORDER BY lower(btrim(line.posology_text)), history.completed_at DESC, history.id DESC, line.sort_order, line.id
                )
                SELECT posology_text FROM recent
                ORDER BY completed_at DESC, history_id DESC, sort_order, id LIMIT 25',
                [$companyId, $languageCode]
            );
            $recent = [];
            while ($row = pg_fetch_assoc($recentResult)) {
                $recent[] = (string) $row['posology_text'];
            }
            $respond(['favorites' => $favorites, 'recent' => $recent, 'cnk_posology' => $cnkPosology]);
        }

        if ($action === 'posology_cnk_save') {
            $cnk = trim((string) ($payload['cnk'] ?? ''));
            $posologyText = trim((string) ($payload['posology_text'] ?? ''));
            $languageCode = strtoupper(trim((string) ($payload['language_code'] ?? $_SESSION['language'] ?? 'NL')));
            $posologyLength = function_exists('mb_strlen') ? mb_strlen($posologyText, 'UTF-8') : strlen($posologyText);
            if (preg_match('/^[0-9]{7}$/D', $cnk) !== 1 || $posologyText === '' || $posologyLength > 1000
                || !in_array($languageCode, ['NL', 'FR', 'EN', 'DE'], true)) {
                $respond(['error' => 'invalid_posology'], 400);
            }
            $saved = db_query_params(
                'dispensing.posology_cnk_save',
                'INSERT INTO dt_posology_templates (
                    company_id, context_key, cnk, language_code, posology_text, created_by_user_code
                 ) VALUES ($1, \'specialty\', $2, $3, $4, $5)
                 ON CONFLICT (company_id, context_key, cnk, language_code) WHERE cnk IS NOT NULL DO UPDATE SET
                    posology_text = EXCLUDED.posology_text,
                    is_active = TRUE
                 RETURNING cnk, language_code, posology_text',
                [$companyId, $cnk, $languageCode, $posologyText, $actorCode]
            );
            $row = pg_fetch_assoc($saved);
            $respond(['cnk_posology' => [
                'cnk' => (string) $row['cnk'],
                'language_code' => (string) $row['language_code'],
                'text' => (string) $row['posology_text'],
            ]]);
        }

        if ($action === 'posology_template_save') {
            $posologyText = trim((string) ($payload['posology_text'] ?? ''));
            $languageCode = strtoupper(trim((string) ($payload['language_code'] ?? $_SESSION['language'] ?? 'NL')));
            $posologyLength = function_exists('mb_strlen') ? mb_strlen($posologyText, 'UTF-8') : strlen($posologyText);
            if ($posologyText === '' || $posologyLength > 1000
                || !in_array($languageCode, ['NL', 'FR', 'EN', 'DE'], true)) {
                $respond(['error' => 'invalid_posology'], 400);
            }
            $saved = db_query_params(
                'dispensing.posology_template_save',
                'INSERT INTO dt_posology_templates (company_id, context_key, language_code, posology_text, created_by_user_code)
                 VALUES ($1, \'specialty\', $2, $3, $4)
                 ON CONFLICT (company_id, context_key, language_code, posology_text) WHERE cnk IS NULL
                 DO UPDATE SET is_active = TRUE
                 RETURNING id, posology_text',
                [$companyId, $languageCode, $posologyText, $actorCode]
            );
            $row = pg_fetch_assoc($saved);
            $respond(['favorite' => ['id' => (int) $row['id'], 'text' => (string) $row['posology_text']]]);
        }

        if ($action === 'posology_template_delete') {
            $templateId = filter_var($payload['template_id'] ?? null, FILTER_VALIDATE_INT);
            if ($templateId === false || $templateId === null || $templateId < 1) {
                $respond(['error' => 'invalid_posology'], 400);
            }
            $deleted = db_query_params(
                'dispensing.posology_template_delete',
                'UPDATE dt_posology_templates SET is_active = FALSE
                 WHERE id = $1 AND company_id = $2 AND context_key = \'specialty\'
                   AND is_active AND cnk IS NULL RETURNING id',
                [$templateId, $companyId]
            );
            $respond(['deleted' => pg_affected_rows($deleted) === 1]);
        }

        if ($action === 'discard') {
            $begin = db_query_params('dispensing.session_discard_begin', 'BEGIN');
            if (!$begin) throw new RuntimeException('Could not start dispensing discard transaction.');
            $transactionStarted = true;
            $deleted = db_query_params(
                'dispensing.session_discard',
                'DELETE FROM dt_dispensing_sessions
                 WHERE id = $1::UUID AND company_id = $2
                   AND created_by_user_code = $3 AND state = \'open\'
                 RETURNING id',
                [$sessionId, $companyId, $actorCode]
            );
            if (pg_num_rows($deleted) !== 1) {
                db_query_params('dispensing.session_discard_rollback_missing', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'session_unavailable'], 404);
            }
            $commit = db_query_params('dispensing.session_discard_commit', 'COMMIT');
            if (!$commit) throw new RuntimeException('Could not commit dispensing discard.');
            $transactionStarted = false;
            $respond(['discarded' => true]);
        }

        if (in_array($action, ['receipt_preview', 'complete'], true)) {
            if ($action === 'receipt_preview') {
                $begin = db_query_params('dispensing.receipt_preview_begin', 'BEGIN');
                if (!$begin) throw new RuntimeException('Could not start receipt preview transaction.');
                $transactionStarted = true;
                $lockedSession = db_query_params(
                    'dispensing.receipt_preview_lock',
                    'SELECT prescription_number, source_history_id FROM dt_dispensing_sessions
                     WHERE id = $1::UUID AND company_id = $2 AND created_by_user_code = $3 AND state = \'open\'
                     FOR UPDATE',
                    [$sessionId, $companyId, $actorCode]
                );
                $lockedSessionRow = pg_fetch_assoc($lockedSession);
                if (!$lockedSessionRow) {
                    db_query_params('dispensing.receipt_preview_rollback_missing', 'ROLLBACK');
                    $transactionStarted = false;
                    $respond(['error' => 'session_unavailable'], 404);
                }
                $receipt = grompil_dispensing_receipt_data($companyId, $sessionId, $walkinTitle, $actorCode);
                if ($receipt['lines'] === []) {
                    db_query_params('dispensing.receipt_preview_rollback_empty', 'ROLLBACK');
                    $transactionStarted = false;
                    $respond(['error' => 'empty_session'], 409);
                }
                $hasPrescriptionLine = false;
                $missingCaregiverLines = [];
                foreach ($receipt['lines'] as $receiptLine) {
                    if (!grompil_dispensing_status_requires_caregiver((string) ($receiptLine['status'] ?? ''))) continue;
                    $hasPrescriptionLine = true;
                    if (trim((string) ($receiptLine['caregiver_code'] ?? '')) === '') {
                        $missingCaregiverLines[] = [
                            'id' => (int) $receiptLine['id'],
                            'party_name' => (string) $receiptLine['party_name'],
                            'cnk' => (string) $receiptLine['cnk'],
                            'product_name' => (string) ($receiptLine['name_nl'] ?? ''),
                            'quantity' => (int) $receiptLine['quantity'],
                        ];
                    }
                }
                if ($missingCaregiverLines !== []) {
                    db_query_params('dispensing.receipt_preview_rollback_missing_caregiver', 'ROLLBACK');
                    $transactionStarted = false;
                    $respond(['error' => 'missing_caregiver', 'lines' => $missingCaregiverLines], 409);
                }
                if ($lockedSessionRow['source_history_id'] !== null) {
                    $prescriptionNumber = $receipt['prescription_number'] === null
                        ? null : (int) $receipt['prescription_number'];
                    if ($prescriptionNumber === null && $hasPrescriptionLine) {
                        $prescriptionNumber = $lockedSessionRow['prescription_number'] === null
                            ? grompil_dispensing_next_prescription_number($companyId)
                            : (int) $lockedSessionRow['prescription_number'];
                        if ($lockedSessionRow['prescription_number'] === null) {
                            db_query_params(
                                'dispensing.correction_preview_reserve_prescription_number',
                                'UPDATE dt_dispensing_sessions
                                 SET prescription_number = $1, updated_at = now()
                                 WHERE id = $2::UUID AND company_id = $3 AND created_by_user_code = $4 AND state = \'open\'',
                                [$prescriptionNumber, $sessionId, $companyId, $actorCode]
                            );
                        }
                    }
                } else {
                    $prescriptionNumber = $lockedSessionRow['prescription_number'] === null
                        ? null
                        : (int) $lockedSessionRow['prescription_number'];
                    if ($hasPrescriptionLine && $prescriptionNumber === null) {
                        $prescriptionNumber = grompil_dispensing_next_prescription_number($companyId);
                        db_query_params(
                            'dispensing.receipt_preview_reserve_prescription_number',
                            'UPDATE dt_dispensing_sessions
                             SET prescription_number = $1, updated_at = now()
                             WHERE id = $2::UUID AND company_id = $3 AND created_by_user_code = $4 AND state = \'open\'',
                            [$prescriptionNumber, $sessionId, $companyId, $actorCode]
                        );
                    }
                }
                $receipt['prescription_number'] = $lockedSessionRow['source_history_id'] !== null
                    ? ($prescriptionNumber === null ? null : (int) $prescriptionNumber)
                    : ($hasPrescriptionLine ? $prescriptionNumber : null);
                grompil_dispensing_reserve_line_prescription_numbers(
                    $companyId, $sessionId, $hasPrescriptionLine ? $prescriptionNumber : null
                );
                $receipt = grompil_dispensing_receipt_data($companyId, $sessionId, $walkinTitle, $actorCode);
                $receipt['prescription_number'] = $lockedSessionRow['source_history_id'] !== null
                    ? ($prescriptionNumber === null ? null : (int) $prescriptionNumber)
                    : ($hasPrescriptionLine ? $prescriptionNumber : null);
                $commit = db_query_params('dispensing.receipt_preview_commit', 'COMMIT');
                if (!$commit) throw new RuntimeException('Could not commit receipt preview reservation.');
                $transactionStarted = false;
                $pdf = grompil_dispensing_receipt_pdf($receipt, strtoupper((string) ($_SESSION['language'] ?? 'NL')));
                $respond(['pdf_base64' => base64_encode($pdf)]);
            }

            $begin = db_query_params('dispensing.session_complete_begin', 'BEGIN');
            if (!$begin) throw new RuntimeException('Could not start receipt transaction.');
            $transactionStarted = true;
            $lockedSession = db_query_params(
                'dispensing.session_complete_lock',
                'SELECT id, status_key, prescription_number, source_history_id FROM dt_dispensing_sessions
                 WHERE id = $1::UUID AND company_id = $2 AND created_by_user_code = $3 AND state = \'open\'
                 FOR UPDATE',
                [$sessionId, $companyId, $actorCode]
            );
            $lockedSessionRow = pg_fetch_assoc($lockedSession);
            if (!$lockedSessionRow) {
                db_query_params('dispensing.session_complete_rollback_empty', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'session_unavailable'], 404);
            }
            db_query_params(
                'dispensing.session_complete_lock_lines',
                'SELECT id FROM dt_dispensing_lines
                 WHERE company_id = $1 AND dispensing_session_id = $2::UUID
                 ORDER BY id FOR UPDATE',
                [$companyId, $sessionId]
            );
            $receipt = grompil_dispensing_receipt_data($companyId, $sessionId, $walkinTitle, $actorCode);
            if ($receipt['lines'] === []) {
                db_query_params('dispensing.session_complete_rollback_empty', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'empty_session'], 409);
            }
            $hasPrescriptionLine = false;
            $missingCaregiverLines = [];
            foreach ($receipt['lines'] as $receiptLine) {
                if (grompil_dispensing_status_requires_caregiver((string) ($receiptLine['status'] ?? ''))) {
                    $hasPrescriptionLine = true;
                    if (trim((string) ($receiptLine['caregiver_code'] ?? '')) === '') {
                        $missingCaregiverLines[] = [
                            'id' => (int) $receiptLine['id'],
                            'party_name' => (string) $receiptLine['party_name'],
                            'cnk' => (string) $receiptLine['cnk'],
                            'product_name' => (string) ($receiptLine['name_nl'] ?? ''),
                            'quantity' => (int) $receiptLine['quantity'],
                        ];
                    }
                }
            }
            if ($missingCaregiverLines !== []) {
                db_query_params('dispensing.session_complete_rollback_missing_caregiver', 'ROLLBACK');
                $transactionStarted = false;
                $respond(['error' => 'missing_caregiver', 'lines' => $missingCaregiverLines], 409);
            }
            $sourceHistoryId = $lockedSessionRow['source_history_id'] === null
                ? null
                : (int) $lockedSessionRow['source_history_id'];
            $prescriptionNumber = null;
            if ($sourceHistoryId !== null) {
                $sourceHistory = db_query_params(
                    'dispensing.correction_history_lock',
                    'SELECT id, prescription_number FROM st_dispensing_history
                     WHERE company_id = $1 AND id = $2 FOR UPDATE',
                    [$companyId, $sourceHistoryId]
                );
                $sourceHistoryRow = pg_fetch_assoc($sourceHistory);
                if (!$sourceHistoryRow) {
                    db_query_params('dispensing.session_complete_rollback_missing_history', 'ROLLBACK');
                    $transactionStarted = false;
                    $respond(['error' => 'history_not_found'], 404);
                }
                $prescriptionNumber = $sourceHistoryRow['prescription_number'] === null
                    ? null : (int) $sourceHistoryRow['prescription_number'];
                if ($prescriptionNumber === null && $hasPrescriptionLine) {
                    $prescriptionNumber = $lockedSessionRow['prescription_number'] === null
                        ? grompil_dispensing_next_prescription_number($companyId)
                        : (int) $lockedSessionRow['prescription_number'];
                    if ($lockedSessionRow['prescription_number'] === null) {
                        db_query_params(
                            'dispensing.correction_complete_reserve_prescription_number',
                            'UPDATE dt_dispensing_sessions
                             SET prescription_number = $1, updated_at = now()
                             WHERE id = $2::UUID AND company_id = $3 AND created_by_user_code = $4 AND state = \'open\'',
                            [$prescriptionNumber, $sessionId, $companyId, $actorCode]
                        );
                    }
                }
            } elseif ($hasPrescriptionLine) {
                $prescriptionNumber = $lockedSessionRow['prescription_number'] === null
                    ? grompil_dispensing_next_prescription_number($companyId)
                    : (int) $lockedSessionRow['prescription_number'];
                if ($lockedSessionRow['prescription_number'] === null) {
                    db_query_params(
                        'dispensing.session_complete_reserve_prescription_number',
                        'UPDATE dt_dispensing_sessions
                         SET prescription_number = $1, updated_at = now()
                         WHERE id = $2::UUID AND company_id = $3 AND created_by_user_code = $4 AND state = \'open\'',
                        [$prescriptionNumber, $sessionId, $companyId, $actorCode]
                    );
                }
            }
            $receipt['prescription_number'] = $prescriptionNumber;
            grompil_dispensing_reserve_line_prescription_numbers(
                $companyId, $sessionId, $hasPrescriptionLine ? $prescriptionNumber : null
            );
            $receipt = grompil_dispensing_receipt_data($companyId, $sessionId, $walkinTitle, $actorCode);
            $receipt['prescription_number'] = $prescriptionNumber;
            $receiptLanguage = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
            // Keep the exact document that was previewed/printed with the
            // history record, so a later reprint never depends on live data.
            $receipt['_language'] = $receiptLanguage;
            $previewPdfBase64 = trim((string) ($payload['receipt_pdf_base64'] ?? ''));
            $previewPdf = $previewPdfBase64 !== '' ? base64_decode($previewPdfBase64, true) : false;
            if (!is_string($previewPdf) || strlen($previewPdf) > 10_000_000 || !str_starts_with($previewPdf, '%PDF-')) {
                $previewPdfBase64 = base64_encode(grompil_dispensing_receipt_pdf($receipt, $receiptLanguage));
            }
            $receipt['_pdf_base64'] = $previewPdfBase64;
            $snapshotJson = json_encode($receipt, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $historyUpdated = false;
            if ($sourceHistoryId !== null) {
                $changedRows = db_query_params(
                    'dispensing.correction_history_content_changed',
                    'SELECT 1
                     FROM (
                         (SELECT party_type, customer_code, status_key, caregiver_code,
                                 posology_text, posology_language_code, cnk, amp_code, ampp_code, product_name_nl, product_name_fr,
                                 package_display_nl, package_display_fr, quantity, sort_order,
                                 session_prescription_number, prescription_number
                          FROM st_dispensing_history_lines WHERE history_id = $1
                          EXCEPT
                          SELECT party.party_type, party.customer_code, line.status_key,
                                 COALESCE(line.caregiver_code, party.caregiver_code),
                                 line.posology_text, line.posology_language_code, line.cnk, line.amp_code, line.ampp_code,
                                 line.product_name_nl, line.product_name_fr, line.package_display_nl,
                                 line.package_display_fr, line.quantity, line.sort_order,
                                 line.session_prescription_number, line.prescription_number
                          FROM dt_dispensing_lines line
                          JOIN dt_dispensing_parties party
                            ON party.company_id = line.company_id AND party.dispensing_session_id = line.dispensing_session_id
                           AND party.id = line.party_id
                          WHERE line.company_id = $2 AND line.dispensing_session_id = $3::UUID)
                         UNION ALL
                         (SELECT party.party_type, party.customer_code, line.status_key,
                                 COALESCE(line.caregiver_code, party.caregiver_code),
                                 line.posology_text, line.posology_language_code, line.cnk, line.amp_code, line.ampp_code,
                                 line.product_name_nl, line.product_name_fr, line.package_display_nl,
                                 line.package_display_fr, line.quantity, line.sort_order,
                                 line.session_prescription_number, line.prescription_number
                          FROM dt_dispensing_lines line
                          JOIN dt_dispensing_parties party
                            ON party.company_id = line.company_id AND party.dispensing_session_id = line.dispensing_session_id
                           AND party.id = line.party_id
                          WHERE line.company_id = $2 AND line.dispensing_session_id = $3::UUID
                          EXCEPT
                          SELECT party_type, customer_code, status_key, caregiver_code,
                                 posology_text, posology_language_code, cnk, amp_code, ampp_code, product_name_nl, product_name_fr,
                                 package_display_nl, package_display_fr, quantity, sort_order,
                                 session_prescription_number, prescription_number
                          FROM st_dispensing_history_lines WHERE history_id = $1)
                     ) difference LIMIT 1',
                    [$sourceHistoryId, $companyId, $sessionId]
                );
                db_query_params(
                    'dispensing.correction_history_header_update',
                    'UPDATE st_dispensing_history
                     SET status_key = $1, prescription_number = $2, receipt_thank_you = $3, receipt_snapshot = $4::jsonb,
                         corrected_at = now(), corrected_by_user_code = $5
                     WHERE company_id = $6 AND id = $7',
                    [(string) $lockedSessionRow['status_key'], $prescriptionNumber, (string) $receipt['thank_you'],
                        (string) $snapshotJson, $actorCode, $companyId, $sourceHistoryId]
                );
                $historyUpdated = true;
                if (pg_num_rows($changedRows) > 0) {
                    $oldHistoryLineMaxResult = db_query_params(
                        'dispensing.correction_history_lines_max_id',
                        'SELECT COALESCE(MAX(id), 0) AS max_id
                         FROM st_dispensing_history_lines WHERE history_id = $1',
                        [$sourceHistoryId]
                    );
                    $oldHistoryLineMax = (int) (pg_fetch_result($oldHistoryLineMaxResult, 0, 'max_id') ?: 0);
                    db_query_params(
                        'dispensing.correction_history_lines_replace',
                        'INSERT INTO st_dispensing_history_lines
                            (history_id, party_type, customer_code, party_name, status_key, caregiver_code, caregiver_name,
                             posology_text, posology_language_code,
                             cnk, amp_code, ampp_code, product_name_nl, product_name_fr, package_display_nl, package_display_fr,
                             quantity, sort_order, session_prescription_number, prescription_number)
                         SELECT $1, party.party_type, party.customer_code,
                                COALESCE(previous_line.party_name,
                                    CASE WHEN party.party_type = \'anonymous\' THEN $4::VARCHAR(260) ELSE party.display_name END),
                                line.status_key, COALESCE(line.caregiver_code, party.caregiver_code),
                                COALESCE(previous_line.caregiver_name,
                                    btrim(COALESCE(caregiver.name_first, \'\') || \' \' || COALESCE(caregiver.name_last, \'\'))),
                                line.posology_text, line.posology_language_code,
                                line.cnk, line.amp_code, line.ampp_code, line.product_name_nl, line.product_name_fr,
                                line.package_display_nl, line.package_display_fr, line.quantity, line.sort_order,
                                line.session_prescription_number, line.prescription_number
                         FROM dt_dispensing_lines line
                         JOIN dt_dispensing_parties party
                           ON party.company_id = line.company_id AND party.dispensing_session_id = line.dispensing_session_id
                          AND party.id = line.party_id
                         LEFT JOIN bt_caregivers caregiver
                           ON caregiver.caregiver_code = COALESCE(line.caregiver_code, party.caregiver_code)
                         LEFT JOIN LATERAL (
                             SELECT old_line.party_name, old_line.caregiver_name
                             FROM st_dispensing_history_lines old_line
                             WHERE old_line.history_id = $1
                               AND old_line.party_type = party.party_type
                               AND old_line.customer_code IS NOT DISTINCT FROM party.customer_code
                               AND old_line.status_key = line.status_key
                               AND old_line.caregiver_code IS NOT DISTINCT FROM COALESCE(line.caregiver_code, party.caregiver_code)
                               AND old_line.cnk = line.cnk AND old_line.amp_code = line.amp_code
                               AND old_line.ampp_code = line.ampp_code
                             ORDER BY old_line.id LIMIT 1
                         ) previous_line ON TRUE
                         WHERE line.company_id = $2 AND line.dispensing_session_id = $3::UUID',
                        [$sourceHistoryId, $companyId, $sessionId, $walkinTitle]
                    );
                    db_query_params(
                        'dispensing.correction_history_lines_clear',
                        'DELETE FROM st_dispensing_history_lines WHERE history_id = $1 AND id <= $2',
                        [$sourceHistoryId, $oldHistoryLineMax]
                    );
                    grompil_dispensing_sync_history_stock($companyId, $sourceHistoryId, $sessionId, $actorCode, true);
                    grompil_dispensing_archive_scan_records($companyId, $sourceHistoryId, $sessionId);
                }
            } else {
                $history = db_query_params(
                    'dispensing.history_create',
                    'INSERT INTO st_dispensing_history
                        (company_id, dispensing_session_id, created_by_user_code, status_key, prescription_number,
                         receipt_thank_you, receipt_snapshot)
                     SELECT $1, session.id, $3::VARCHAR(6), session.status_key, $6::BIGINT, $4, $5::jsonb
                     FROM dt_dispensing_sessions session
                     WHERE session.id = $2::UUID AND session.company_id = $1
                       AND session.created_by_user_code = $3::VARCHAR(6) AND session.state = \'open\'
                     RETURNING id',
                    [$companyId, $sessionId, $actorCode, (string) $receipt['thank_you'], (string) $snapshotJson, $prescriptionNumber]
                );
                $historyRow = pg_fetch_assoc($history);
                if (!$historyRow) throw new RuntimeException('Could not create dispensing history header.');
                $historyId = (int) $historyRow['id'];
                db_query_params(
                    'dispensing.history_lines_create',
                    'INSERT INTO st_dispensing_history_lines
                        (history_id, party_type, customer_code, party_name, status_key, caregiver_code, caregiver_name,
                         posology_text, posology_language_code,
                         cnk, amp_code, ampp_code, product_name_nl, product_name_fr, package_display_nl, package_display_fr,
                         quantity, sort_order, session_prescription_number, prescription_number)
                     SELECT $1, party.party_type, party.customer_code,
                            CASE WHEN party.party_type = \'anonymous\' THEN $4::VARCHAR(260) ELSE party.display_name END,
                            line.status_key, COALESCE(line.caregiver_code, party.caregiver_code),
                            btrim(COALESCE(caregiver.name_first, \'\') || \' \' || COALESCE(caregiver.name_last, \'\')),
                            line.posology_text, line.posology_language_code,
                            line.cnk, line.amp_code, line.ampp_code, line.product_name_nl, line.product_name_fr,
                            line.package_display_nl, line.package_display_fr, line.quantity, line.sort_order,
                            line.session_prescription_number, line.prescription_number
                     FROM dt_dispensing_lines line
                     JOIN dt_dispensing_parties party
                       ON party.company_id = line.company_id AND party.dispensing_session_id = line.dispensing_session_id
                      AND party.id = line.party_id
                     LEFT JOIN bt_caregivers caregiver
                       ON caregiver.caregiver_code = COALESCE(line.caregiver_code, party.caregiver_code)
                     WHERE line.company_id = $2 AND line.dispensing_session_id = $3::UUID',
                    [$historyId, $companyId, $sessionId, $walkinTitle]
                );
                grompil_dispensing_sync_history_stock($companyId, $historyId, $sessionId, $actorCode, false);
                grompil_dispensing_archive_scan_records($companyId, $historyId, $sessionId);
            }
            db_query_params(
                'dispensing.session_lines_clear',
                'DELETE FROM dt_dispensing_lines WHERE company_id = $1 AND dispensing_session_id = $2::UUID',
                [$companyId, $sessionId]
            );
            db_query_params(
                'dispensing.session_parties_clear',
                'DELETE FROM dt_dispensing_parties WHERE company_id = $1 AND dispensing_session_id = $2::UUID',
                [$companyId, $sessionId]
            );
            db_query_params(
                'dispensing.session_mark_complete',
                'UPDATE dt_dispensing_sessions SET state = \'completed\', completed_at = now(), updated_at = now()
                 WHERE company_id = $1 AND id = $2::UUID AND created_by_user_code = $3 AND state = \'open\'',
                [$companyId, $sessionId, $actorCode]
            );
            $commit = db_query_params('dispensing.session_complete_commit', 'COMMIT');
            if (!$commit) throw new RuntimeException('Could not commit dispensing history.');
            $transactionStarted = false;
            $respond(['completed' => true, 'history_updated' => $historyUpdated]);
        }

        if ($action !== 'load') {
            $respond(['error' => 'unknown_action'], 400);
        }
        $respond([
            'session_id' => $sessionId,
            'status_key' => $statusKey,
            'source_prescription_number' => $sessionSourcePrescriptionNumber === null
                ? null : (int) $sessionSourcePrescriptionNumber,
            'source_completed_at' => $sessionSourceCompletedAt,
            'parties' => grompil_dispensing_session_parties($companyId, $sessionId, $walkinTitle),
            'lines' => grompil_dispensing_session_lines($companyId, $sessionId, $walkinTitle),
        ]);
    } catch (InvalidArgumentException $error) {
        if ($transactionStarted) db_query_params('dispensing.session_complete_rollback', 'ROLLBACK');
        $respond(['error' => $error->getMessage()], 400);
    } catch (Throwable $error) {
        if ($transactionStarted) db_query_params('dispensing.session_complete_rollback', 'ROLLBACK');
        error_log('Dispensing session request failed: ' . get_class($error));
        $respond(['error' => 'session_unavailable'], 503);
    }
}

/**
 * Load the company and product data for a dispensing receipt.
 *
 * @param int $companyId Company identifier.
 * @param string $sessionId Dispensing session identifier.
 * @param string $walkinTitle Localized label for anonymous walk-in customers.
 * @param string $actorCode User code of the dispensing user.
 *
 * @return array<string, mixed> The resulting data.
 */
function grompil_dispensing_receipt_data(int $companyId, string $sessionId, string $walkinTitle, string $actorCode): array
{
    $companyResult = db_query_params(
        'dispensing.receipt_company',
        'SELECT company.name, company.legal_name, company.enterprise_number, company.vat_number,
                company.apb_number, billing.email AS billing_email,
                location.street, location.house_number, location.box_number, location.postal_code,
                location.city, location.country_code
         FROM bt_companies company
         LEFT JOIN LATERAL (
             SELECT contact_value AS email FROM dt_company_contacts
             WHERE company_id = company.id AND contact_type_key = \'email\' AND purpose_key = \'billing\' AND is_active
             ORDER BY is_primary DESC, id LIMIT 1
         ) billing ON TRUE
         LEFT JOIN LATERAL (
             SELECT * FROM dt_company_locations
             WHERE company_id = company.id AND is_active AND is_primary
             ORDER BY sort_order, id LIMIT 1
         ) location ON TRUE
         WHERE company.id = $1',
        [$companyId]
    );
    $company = pg_fetch_assoc($companyResult) ?: [];
    $sessionResult = db_query_params(
        'dispensing.receipt_session',
        'SELECT session.created_at, session.status_key, session.prescription_number,
                source_history.prescription_number AS source_prescription_number
         FROM dt_dispensing_sessions session
         LEFT JOIN st_dispensing_history source_history
           ON source_history.company_id = session.company_id AND source_history.id = session.source_history_id
         WHERE session.company_id = $1 AND session.id = $2::UUID AND session.state = \'open\'',
        [$companyId, $sessionId]
    );
    $session = pg_fetch_assoc($sessionResult);
    if (!$session) throw new RuntimeException('Dispensing session is unavailable for receipt preview.');
    $thankYouResult = db_query_params(
        'dispensing.receipt_company_thank_you',
        'SELECT dispensing_receipt_thank_you FROM ct_company_preferences WHERE company_id = $1',
        [$companyId]
    );
    $thankYouRow = pg_fetch_assoc($thankYouResult) ?: [];
    $thankYou = trim((string) ($thankYouRow['dispensing_receipt_thank_you'] ?? ''));
    if ($thankYou === '') $thankYou = fn_t('dispense_receipt_thank_you_default');

    $receiptAt = new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels'));
    $lang = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
    $weekdays = [
        'NL' => ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'],
        'FR' => ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'],
        'EN' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
        'DE' => ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'],
    ][$lang] ?? ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'];
    $addressParts = [trim((string) ($company['street'] ?? '') . ' ' . (string) ($company['house_number'] ?? '')
        . ((string) ($company['box_number'] ?? '') !== '' ? ' ' . (string) $company['box_number'] : '')),
        trim((string) ($company['postal_code'] ?? '') . ' ' . (string) ($company['city'] ?? '')),
        strtoupper((string) ($company['country_code'] ?? ''))];
    $groupsById = [];
    foreach (grompil_dispensing_session_parties($companyId, $sessionId, $walkinTitle) as $party) {
        $groupsById[(int) $party['id']] = [
            'name' => (string) $party['name'],
            'customer_code' => (string) $party['customer_code'],
            'type' => (string) $party['type'],
            'lines' => [],
        ];
    }
    $lines = grompil_dispensing_session_lines($companyId, $sessionId, $walkinTitle);
    $customerLines = [];
    foreach ($lines as $line) {
        $customerCode = strtoupper(trim((string) ($line['customer_code'] ?? '')));
        if ($customerCode !== '') {
            $customerLines[$customerCode][] = $line;
        }
    }
    $tariffRepository = new \Grompil\Pharmacy\Tarification\TariffCalculationRepository();
    $quotesByCustomer = [];
    foreach ($customerLines as $customerCode => $groupLines) {
        $tariffProducts = [];
        foreach ($groupLines as $line) {
            $tariffProducts[] = [
                'cnk' => (string) ($line['cnk'] ?? ''),
                'public_price' => $line['public_price'] ?? null,
                'reimbursement_basis' => $line['reimbursement_basis'] ?? null,
            ];
        }
        try {
            $quotesByCustomer[$customerCode] = $tariffRepository->quotesForCustomer(
                $companyId,
                $customerCode,
                $tariffProducts
            );
        } catch (Throwable $error) {
            error_log('Dispensing receipt tariff quote unavailable: ' . get_class($error));
            $quotesByCustomer[$customerCode] = [];
        }
    }
    foreach ($lines as &$line) {
        $customerCode = strtoupper(trim((string) ($line['customer_code'] ?? '')));
        $cnk = (string) ($line['cnk'] ?? '');
        if ($customerCode !== '') {
            $line['tariff_quote'] = $quotesByCustomer[$customerCode][$cnk] ?? [
                'status' => 'tariff_calculation_unavailable',
                'amount_cents' => null,
                'amount_due_cents' => null,
                'source' => 'unresolved',
            ];
            continue;
        }
        $publicPriceCents = \Grompil\Pharmacy\Tarification\TariffCalculationService::decimalToCents(
            $line['public_price'] ?? null
        );
        $line['tariff_quote'] = (new \Grompil\Pharmacy\Tarification\TariffCalculationService())->calculate(
            'OXX',
            $publicPriceCents,
            null,
            []
        );
    }
    unset($line);
    foreach ($lines as $line) {
        $partyId = (int) $line['party_id'];
        if (!isset($groupsById[$partyId])) {
            $groupsById[$partyId] = [
                'name' => (string) $line['party_name'],
                'customer_code' => (string) $line['customer_code'],
                'type' => (string) ($line['customer_code'] === '' ? 'anonymous' : 'customer'),
                'lines' => [],
            ];
        }
        $groupsById[$partyId]['lines'][] = $line;
    }
    foreach ($groupsById as &$partyGroup) {
        $byPrescription = [];
        foreach ($partyGroup['lines'] as $line) {
            $number = (int) ($line['session_prescription_number'] ?? 1);
            $byPrescription[$number][] = $line;
        }
        $partyGroup['prescriptions'] = [];
        foreach ($byPrescription as $number => $prescriptionLines) {
            $partyGroup['prescriptions'][] = [
                'session_number' => (int) $number,
                'prescription_number' => $prescriptionLines[0]['prescription_number'] ?? null,
                'lines' => $prescriptionLines,
            ];
        }
    }
    unset($partyGroup);
    $groups = array_values(array_filter($groupsById, static fn(array $group): bool => $group['lines'] !== []));
    return [
        'company_name' => (string) ($company['name'] ?? ''),
        'legal_name' => (string) ($company['legal_name'] ?? ''),
        'enterprise_number' => trim((string) ($company['enterprise_number'] ?? '')),
        'vat_number' => trim((string) ($company['vat_number'] ?? '')),
        'apb_number' => trim((string) ($company['apb_number'] ?? '')),
        'email' => trim((string) ($company['billing_email'] ?? '')),
        'address' => implode(' · ', array_values(array_filter($addressParts, static fn(string $part): bool => $part !== ''))),
        'session_id' => $sessionId,
        'user_code' => $actorCode,
        'prescription_number' => $session['source_prescription_number'] !== null
            ? (int) $session['source_prescription_number']
            : ($session['prescription_number'] === null ? null : (int) $session['prescription_number']),
        'status_key' => (string) $session['status_key'],
        'date' => $weekdays[(int) $receiptAt->format('w')] . ' ' . $receiptAt->format('d-m-Y H:i'),
        'thank_you' => $thankYou,
        'groups' => $groups,
        'lines' => $lines,
        'total_quantity' => array_sum(array_map(static fn(array $line): int => (int) $line['quantity'], $lines)),
    ];
}

/**
 * Add a customer to an open dispensing session.
 *
 * @param int $companyId Company identifier.
 * @param string $sessionId Dispensing session identifier.
 * @param string $customerCode Customer code.
 *
 * @return int The resulting identifier.
 */
function grompil_dispensing_session_add_customer(int $companyId, string $sessionId, string $customerCode): int
{
    $customerCode = strtoupper(trim($customerCode));
    if (preg_match('/^[A-Z0-9]{6}$/D', $customerCode) !== 1) {
        throw new InvalidArgumentException('invalid_customer');
    }
    $customerResult = db_query_params(
        'dispensing.session_customer',
        'SELECT customer_code, name_first, name_last FROM bt_customers
         WHERE company_id = $1 AND customer_code = $2 AND is_active',
        [$companyId, $customerCode]
    );
    $customer = pg_fetch_assoc($customerResult);
    if (!$customer) {
        throw new InvalidArgumentException('customer_unavailable');
    }
    $displayName = grompil_dispensing_display_name(
        (string) $customer['name_first'], (string) $customer['name_last']
    );
    $insert = db_query_params(
        'dispensing.session_party_add',
        'INSERT INTO dt_dispensing_parties (company_id, dispensing_session_id, party_type, customer_code, display_name)
         VALUES ($1, $2::UUID, \'customer\', $3, $4)
         ON CONFLICT (company_id, dispensing_session_id, customer_code)
             WHERE customer_code IS NOT NULL DO NOTHING
         RETURNING id',
        [$companyId, $sessionId, $customerCode, $displayName]
    );
    $row = pg_fetch_assoc($insert);
    if ($row) {
        $partyId = (int) $row['id'];
        grompil_dispensing_session_prescription_group($companyId, $sessionId, $partyId);
        return $partyId;
    }
    $existing = db_query_params(
        'dispensing.session_party_find',
        'SELECT id FROM dt_dispensing_parties
         WHERE company_id = $1 AND dispensing_session_id = $2::UUID AND customer_code = $3',
        [$companyId, $sessionId, $customerCode]
    );
    $row = pg_fetch_assoc($existing);
    if (!$row) {
        throw new RuntimeException('Could not load dispensing party.');
    }
    $partyId = (int) $row['id'];
    grompil_dispensing_session_prescription_group($companyId, $sessionId, $partyId);
    return $partyId;
}

/**
 * Load the parties and their product lines in a dispensing session.
 *
 * @param int $companyId Company identifier.
 * @param string $sessionId Dispensing session identifier.
 * @param string $walkinTitle Localized label for anonymous walk-in customers.
 *
 * @return array The resulting data.
 */
function grompil_dispensing_session_parties(int $companyId, string $sessionId, string $walkinTitle = ''): array
{
    $result = db_query_params(
        'dispensing.session_parties_load',
        'SELECT party.id, party.party_type, party.customer_code, party.display_name,
                party.caregiver_code, party.session_prescription_number,
                btrim(COALESCE(party_caregiver.name_first, \'\') || \' \' || COALESCE(party_caregiver.name_last, \'\')) AS caregiver_name,
                COALESCE(party_caregiver.title, \'\') AS caregiver_title,
                customer.name_first, customer.name_last, customer.date_of_birth, customer.date_of_death,
                location.street, location.house_number, location.box_number, location.postal_code,
                location.city, location.country_code, location.wgs84_latitude, location.wgs84_longitude,
                (SELECT COUNT(*) FROM dt_user_contacts contact
                 WHERE contact.company_id = party.company_id AND contact.customer_code = party.customer_code
                   AND contact.user_code IS NULL AND contact.is_active) AS contact_count
         FROM dt_dispensing_parties party
         LEFT JOIN bt_customers customer
           ON customer.company_id = party.company_id AND customer.customer_code = party.customer_code
         LEFT JOIN bt_caregivers party_caregiver ON party_caregiver.caregiver_code = party.caregiver_code
         LEFT JOIN LATERAL (
             SELECT street, house_number, box_number, postal_code, city, country_code, wgs84_latitude, wgs84_longitude
             FROM dt_customer_locations
             WHERE company_id = party.company_id AND customer_code = party.customer_code AND is_active
             ORDER BY is_primary DESC, sort_order, id LIMIT 1
         ) location ON TRUE
         WHERE party.company_id = $1 AND party.dispensing_session_id = $2::UUID
         ORDER BY party.sort_order, party.id',
        [$companyId, $sessionId]
    );
    $parties = [];
    while ($row = pg_fetch_assoc($result)) {
        $isCustomer = $row['party_type'] === 'customer';
        $birthDate = trim((string) ($row['date_of_birth'] ?? ''));
        $deathDate = trim((string) ($row['date_of_death'] ?? ''));
        $referenceDate = $deathDate !== '' ? $deathDate : (new DateTimeImmutable('today'))->format('Y-m-d');
        $ageDisplay = '';
        $birth = $birthDate !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate) : false;
        $ageDate = DateTimeImmutable::createFromFormat('!Y-m-d', $referenceDate);
        if ($birth !== false && $birth->format('Y-m-d') === $birthDate
            && $ageDate !== false && $ageDate->format('Y-m-d') === $referenceDate && $birth <= $ageDate) {
            $age = $birth->diff($ageDate);
            if ($age->y < 2) {
                $months = $age->y * 12 + $age->m;
                $ageDisplay = $months . ' ' . fn_t($months === 1 ? 'patient_age_month' : 'patient_age_months');
            } else {
                $ageDisplay = $age->y . ' ' . fn_t($age->y === 1 ? 'patient_age_year' : 'patient_age_years');
            }
        }
        $address = trim(implode(', ', array_filter([
            trim((string) ($row['street'] ?? '') . ' ' . (string) ($row['house_number'] ?? '')
                . ((string) ($row['box_number'] ?? '') !== '' ? ' bus ' . $row['box_number'] : '')),
            trim((string) ($row['postal_code'] ?? '') . ' ' . (string) ($row['city'] ?? '')),
        ])));
        $parties[] = [
            'id' => (int) $row['id'],
            'session_prescription_number' => (int) $row['session_prescription_number'],
            'type' => (string) $row['party_type'],
            'customer_code' => (string) ($row['customer_code'] ?? ''),
            'caregiver_code' => (string) ($row['caregiver_code'] ?? ''),
            'caregiver_name' => (string) ($row['caregiver_name'] ?? ''),
            'caregiver_title' => (string) ($row['caregiver_title'] ?? ''),
            'name' => $row['party_type'] === 'customer'
                ? grompil_dispensing_display_name((string) $row['name_first'], (string) $row['name_last'])
                : ($walkinTitle !== '' ? $walkinTitle : (string) $row['display_name']),
            'first_name' => (string) ($row['name_first'] ?? ''),
            'last_name' => (string) ($row['name_last'] ?? ''),
            'age_display' => $isCustomer ? $ageDisplay : '',
            'is_deceased' => $isCustomer && $deathDate !== '',
            'deceased_display' => $isCustomer && $deathDate !== ''
                ? grompil_dispensing_deceased_display($deathDate, $ageDisplay) : '',
            'address' => $isCustomer ? $address : '',
            'latitude' => (string) ($row['wgs84_latitude'] ?? ''),
            'longitude' => (string) ($row['wgs84_longitude'] ?? ''),
            'contact_count' => $isCustomer ? (int) ($row['contact_count'] ?? 0) : 0,
        ];
    }
    return $parties;
}

/**
 * Normalize a dispensing product line for display.
 *
 * @param array<string, mixed> $line The line.
 * @param array $party The party.
 * @param string $statusCode The status code.
 *
 * @return array The resulting data.
 */
function grompil_dispensing_session_line_data(array $line, array $party, string $statusCode): array
{
    return [
        'id' => (int) $line['id'],
        'party_id' => (int) $line['party_id'],
        'session_prescription_number' => (int) ($line['session_prescription_number'] ?? 1),
        'prescription_number' => $line['prescription_number'] === null
            ? null : (int) $line['prescription_number'],
        'party_name' => (string) ($party['display_name'] ?? ''),
        'customer_code' => (string) ($party['customer_code'] ?? ''),
        'status' => (string) $line['status_key'],
        'requires_caregiver' => grompil_dispensing_status_requires_caregiver((string) $line['status_key']),
        'statusShortCode' => $statusCode,
        'caregiver_code' => (string) ($line['caregiver_code'] ?? ''),
        'caregiver_name' => trim((string) ($line['caregiver_first'] ?? '') . ' ' . (string) ($line['caregiver_last'] ?? '')),
        'caregiver_title' => (string) ($line['caregiver_title'] ?? ''),
        'posology_text' => (string) ($line['posology_text'] ?? ''),
        'posology_language_code' => (string) ($line['posology_language_code'] ?? 'NL'),
        'cnk' => (string) $line['cnk'],
        'amp_code' => (string) $line['amp_code'],
        'ampp_code' => (string) $line['ampp_code'],
        'name_nl' => (string) $line['product_name_nl'],
        'name_fr' => (string) $line['product_name_fr'],
        'package_nl' => (string) $line['package_display_nl'],
        'package_fr' => (string) $line['package_display_fr'],
        'scan_expiry_dates' => (string) ($line['scan_expiry_dates'] ?? ''),
        'quantity' => (int) $line['quantity'],
    ];
}

/**
 * Add current company stock and location codes to session lines in one catalog query.
 *
 * @param int $companyId Company identifier.
 * @param array $lines Normalized session lines.
 * @return array Enriched session lines.
 */
function grompil_dispensing_enrich_company_product_info(int $companyId, array $lines): array
{
    try {
        $companyInfo = grompil_company_product_dispensing_info($companyId, array_column($lines, 'cnk'));
    } catch (Throwable $error) {
        error_log('Dispensing session company product information failed: ' . $error->getMessage());
        $companyInfo = [];
    }
    $samInfo = [];
    if ($lines !== []) {
        require_once __DIR__ . '/sam_products.php';
        try {
            $samInfo = grompil_sam_product_details_by_cnks(array_column($lines, 'cnk'), true);
        } catch (Throwable $error) {
            error_log('Dispensing session ATC information failed: ' . $error->getMessage());
        }
    }
    foreach ($lines as &$line) {
        $info = $companyInfo[(string) ($line['cnk'] ?? '')] ?? [];
        $sam = $samInfo[(string) ($line['cnk'] ?? '')] ?? [];
        $line['company_stock'] = (string) ($info['stock'] ?? '');
        $line['company_locations'] = (string) ($info['locations'] ?? '');
        $line['public_price'] = (string) ($info['public_price'] ?? '');
        $line['reimbursement_basis'] = (string) ($info['reimbursement_basis'] ?? '');
        $line['code_wett'] = (string) ($info['code_wett'] ?? '');
        $line['atc_code'] = (string) ($sam['atc_code'] ?? '');
        $line['atc_class_path'] = (string) ($sam['atc_class_path'] ?? '');
        $line['pending_order_tooltip'] = '';
        if (($info['order_quantity'] ?? '') !== '' && ($info['order_wholesaler'] ?? '') !== '') {
            $line['pending_order_tooltip'] = strtr(fn_t('dispense_pending_order_tooltip'), [
                '{quantity}' => (string) $info['order_quantity'],
                '{order_number}' => (string) ($info['order_number'] ?? ''),
                '{wholesaler}' => (string) $info['order_wholesaler'],
                '{date}' => (string) ($info['order_date'] ?? ''),
                '{time}' => (string) ($info['order_time'] ?? ''),
            ]);
        }
    }
    unset($line);
    return $lines;
}

/**
 * Load the product lines for a dispensing session.
 *
 * @param int $companyId Company identifier.
 * @param string $sessionId Dispensing session identifier.
 * @param string $walkinTitle Localized label for anonymous walk-in customers.
 *
 * @return array The resulting data.
 */
function grompil_dispensing_session_lines(int $companyId, string $sessionId, string $walkinTitle = ''): array
{
    $result = db_query_params(
        'dispensing.session_lines_load',
        'SELECT line.id, line.party_id, line.session_prescription_number, line.prescription_number,
                line.status_key, COALESCE(line.caregiver_code, party.caregiver_code) AS caregiver_code,
                caregiver.name_first AS caregiver_first, caregiver.name_last AS caregiver_last,
                COALESCE(caregiver.title, \'\') AS caregiver_title,
                line.posology_text, line.posology_language_code,
                line.cnk, line.amp_code, line.ampp_code,
                line.product_name_nl, line.product_name_fr,
                line.package_display_nl, line.package_display_fr, line.quantity,
                COALESCE((SELECT string_agg(DISTINCT scan.expires_on::TEXT, \', \' ORDER BY scan.expires_on::TEXT)
                          FROM dt_dispensing_line_scans scan
                          WHERE scan.company_id = line.company_id AND scan.dispensing_line_id = line.id
                            AND scan.expires_on IS NOT NULL), \'\') AS scan_expiry_dates,
                COALESCE(status.short_codes ->> $3, \'\') AS status_short_code,
                party.display_name, party.party_type, party.customer_code
         FROM dt_dispensing_lines line
         JOIN dt_dispensing_parties party
           ON party.company_id = line.company_id AND party.dispensing_session_id = line.dispensing_session_id
          AND party.id = line.party_id
         LEFT JOIN ft_dd_varia status
           ON status.list_key = \'dispensing_statuses\' AND status."key" = line.status_key
         LEFT JOIN bt_caregivers caregiver ON caregiver.caregiver_code = COALESCE(line.caregiver_code, party.caregiver_code)
         WHERE line.company_id = $1 AND line.dispensing_session_id = $2::UUID
         ORDER BY party.sort_order, party.id, line.sort_order, line.id',
        [$companyId, $sessionId, strtoupper((string) ($_SESSION['language'] ?? 'NL'))]
    );
    $lines = [];
    while ($row = pg_fetch_assoc($result)) {
        if ($row['party_type'] === 'anonymous' && $walkinTitle !== '') {
            $row['display_name'] = $walkinTitle;
        }
        $lines[] = grompil_dispensing_session_line_data($row, $row, (string) $row['status_short_code']);
    }
    return grompil_dispensing_enrich_company_product_info($companyId, $lines);
}


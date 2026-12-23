<?php
/**
 * @date_cre: Sat 2026-11-28 16:56:21
 * @date_mut: Sun 2026-12-06 18:20:00
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Stores company-specific customer profile settings used in dispensing.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:customer_profile
 */

declare(strict_types=1);

require_once __DIR__ . '/kbo.php';

/**
 * Load the optional company-specific customer profile.
 *
 * @param int $companyId Company identifier.
 * @param string $customerCode Customer code.
 * @return array<string, mixed> The profile fields, with defaults when no row exists.
 */
function grompil_customer_profile_get(int $companyId, string $customerCode): array
{
    try {
        $result = db_query_params(
            'customer_profile.load',
            'SELECT profile.fixed_caregiver_code,
                    btrim(COALESCE(caregiver.name_first, \'\') || \' \' || COALESCE(caregiver.name_last, \'\')) AS fixed_caregiver_name,
                    COALESCE(caregiver.title, \'\') AS fixed_caregiver_title,
                    profile.is_home_pharmacist, profile.print_bvac, profile.invoice_group, profile.vat_number
             FROM dt_company_customer_profiles AS profile
             LEFT JOIN bt_caregivers AS caregiver ON caregiver.caregiver_code = profile.fixed_caregiver_code
             WHERE profile.company_id = $1 AND profile.customer_code = $2',
            [$companyId, $customerCode]
        );
    } catch (Throwable $error) {
        error_log('Customer profile load failed: ' . get_class($error));
        return [
            'fixed_caregiver_code' => '', 'fixed_caregiver_name' => '', 'fixed_caregiver_title' => '',
            'is_home_pharmacist' => false, 'print_bvac' => false,
            'invoice_group' => '', 'vat_number' => '', 'has_data' => false,
        ];
    }
    $row = pg_fetch_assoc($result);
    if (!$row) {
        return [
            'fixed_caregiver_code' => '', 'fixed_caregiver_name' => '', 'fixed_caregiver_title' => '',
            'is_home_pharmacist' => false, 'print_bvac' => false,
            'invoice_group' => '', 'vat_number' => '', 'has_data' => false,
        ];
    }

    $profile = [
        'fixed_caregiver_code' => (string) ($row['fixed_caregiver_code'] ?? ''),
        'fixed_caregiver_name' => (string) ($row['fixed_caregiver_name'] ?? ''),
        'fixed_caregiver_title' => (string) ($row['fixed_caregiver_title'] ?? ''),
        'is_home_pharmacist' => ($row['is_home_pharmacist'] ?? 'f') === 't',
        'print_bvac' => ($row['print_bvac'] ?? 'f') === 't',
        'invoice_group' => (string) ($row['invoice_group'] ?? ''),
        'vat_number' => (string) ($row['vat_number'] ?? ''),
    ];
    $profile['has_data'] = $profile['fixed_caregiver_code'] !== ''
        || $profile['is_home_pharmacist'] || $profile['print_bvac']
        || $profile['invoice_group'] !== '' || $profile['vat_number'] !== '';
    return $profile;
}

/**
 * Save or clear a company-specific customer profile.
 *
 * @param int $companyId Company identifier.
 * @param string $customerCode Customer code.
 * @param array<string, mixed> $profile Submitted profile data.
 * @param string $actorCode Authenticated user code.
 * @return void
 */
function grompil_customer_profile_save(int $companyId, string $customerCode, array $profile, string $actorCode): void
{
    if (preg_match('/^[A-Z0-9]{6}$/D', $customerCode) !== 1) {
        throw new InvalidArgumentException('invalid_customer');
    }
    $customer = db_query_params(
        'customer_profile.customer_check',
        'SELECT 1 FROM bt_customers WHERE company_id = $1 AND customer_code = $2 AND is_active',
        [$companyId, $customerCode]
    );
    if (pg_num_rows($customer) !== 1) {
        throw new InvalidArgumentException('invalid_customer');
    }

    $caregiverValue = $profile['fixed_caregiver_code'] ?? '';
    if (!is_string($caregiverValue)) {
        throw new InvalidArgumentException('invalid_caregiver');
    }
    $caregiverCode = strtoupper(trim($caregiverValue));
    if ($caregiverCode !== '' && preg_match('/^[A-Z0-9]{6}$/D', $caregiverCode) !== 1) {
        throw new InvalidArgumentException('invalid_caregiver');
    }
    if ($caregiverCode !== '') {
        $caregiver = db_query_params(
            'customer_profile.caregiver_check',
            'SELECT 1 FROM bt_caregivers
             WHERE caregiver_code = $1 AND is_active
               AND (owner_company_id IS NULL OR owner_company_id = $2)
               AND caregiver_type_key IN (\'physician\', \'dentist\')',
            [$caregiverCode, $companyId]
        );
        if (pg_num_rows($caregiver) !== 1) {
            throw new InvalidArgumentException('invalid_caregiver');
        }
    }

    $isHomePharmacist = $profile['is_home_pharmacist'] ?? null;
    $printBvac = $profile['print_bvac'] ?? null;
    if (!is_bool($isHomePharmacist) || !is_bool($printBvac)) {
        throw new InvalidArgumentException('invalid_profile');
    }
    $invoiceGroupValue = $profile['invoice_group'] ?? '';
    $vatNumberValue = $profile['vat_number'] ?? '';
    if (!is_string($invoiceGroupValue) || !is_string($vatNumberValue)) {
        throw new InvalidArgumentException('invalid_profile');
    }
    $invoiceGroup = trim($invoiceGroupValue);
    $vatNumber = trim($vatNumberValue);
    if (mb_strlen($invoiceGroup) > 80 || mb_strlen($vatNumber) > 32) {
        throw new InvalidArgumentException('invalid_profile');
    }

    $hasData = $caregiverCode !== '' || $isHomePharmacist || $printBvac
        || $invoiceGroup !== '' || $vatNumber !== '';
    if (!$hasData) {
        db_query_params(
            'customer_profile.clear',
            'DELETE FROM dt_company_customer_profiles WHERE company_id = $1 AND customer_code = $2',
            [$companyId, $customerCode]
        );
        return;
    }

    db_query_params(
        'customer_profile.save',
        'INSERT INTO dt_company_customer_profiles (
            company_id, customer_code, fixed_caregiver_code, is_home_pharmacist,
            print_bvac, invoice_group, vat_number, created_by_user_code, updated_by_user_code
         ) VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$8)
         ON CONFLICT (company_id, customer_code) DO UPDATE SET
            fixed_caregiver_code = EXCLUDED.fixed_caregiver_code,
            is_home_pharmacist = EXCLUDED.is_home_pharmacist,
            print_bvac = EXCLUDED.print_bvac,
            invoice_group = EXCLUDED.invoice_group,
            vat_number = EXCLUDED.vat_number,
            updated_by_user_code = EXCLUDED.updated_by_user_code,
            updated_at = now()',
        [$companyId, $customerCode, $caregiverCode !== '' ? $caregiverCode : null,
            $isHomePharmacist ? 'true' : 'false', $printBvac ? 'true' : 'false',
            $invoiceGroup !== '' ? $invoiceGroup : null, $vatNumber !== '' ? $vatNumber : null, $actorCode]
    );
}

/**
 * Load current and historical tariff-relevant patient details for the dispensing modals.
 *
 * @param int $companyId Company identifier.
 * @param string $customerCode Customer code.
 * @return array{reimbursement_profiles: array<int, array<string, mixed>>, attestations: array<int, array<string, mixed>>}
 */
function grompil_customer_tariff_data_get(int $companyId, string $customerCode): array
{
    $languageColumn = match (strtoupper((string) ($_SESSION['language'] ?? 'NL'))) {
        'FR' => 'label_fr', 'EN' => 'label_en', 'DE' => 'label_de', default => 'label_nl',
    };
    $data = ['reimbursement_profiles' => [], 'attestations' => [], 'reimbursement_categories' => []];
    try {
        $categories = db_query_params(
            'customer_tariff.reimbursement_categories',
            'SELECT code, ' . $languageColumn . ' AS label
             FROM xt_apb_reimbursement_categories WHERE is_active ORDER BY sort_order, code',
            []
        );
        while ($row = pg_fetch_assoc($categories)) {
            $data['reimbursement_categories'][] = $row;
        }
        $profiles = db_query_params(
            'customer_tariff.reimbursement_profiles',
            'SELECT profile.id, profile.is_active, profile.reimbursement_category_code, category.' . $languageColumn . ' AS reimbursement_category_label,
                    profile.mutuality_code, profile.mutuality_category_code, profile.cg1_code, profile.cg2_code,
                    profile.valid_from, profile.valid_until, profile.source_checked_at
             FROM dt_customer_reimbursement_profiles profile
             JOIN xt_apb_reimbursement_categories category
               ON category.code = profile.reimbursement_category_code
             WHERE profile.company_id = $1 AND profile.customer_code = $2
             ORDER BY profile.valid_from DESC, profile.id DESC',
            [$companyId, $customerCode]
        );
        while ($row = pg_fetch_assoc($profiles)) {
            $data['reimbursement_profiles'][] = $row;
        }
        $attestations = db_query_params(
            'customer_tariff.attestations',
            'SELECT id, is_active, attestation_type_code, attestation_number, is_hospitalized,
                    valid_from, valid_until, source_checked_at
             FROM dt_customer_tariff_attestations
             WHERE company_id = $1 AND customer_code = $2
             ORDER BY valid_from DESC, id DESC',
            [$companyId, $customerCode]
        );
        while ($row = pg_fetch_assoc($attestations)) {
            $data['attestations'][] = $row;
        }
    } catch (Throwable $error) {
        error_log('Customer tariff data load failed: ' . get_class($error));
        throw new RuntimeException('customer_tariff_data_unavailable', 0, $error);
    }
    return $data;
}

/**
 * Save one reimbursement-profile or attestation row for a patient.
 *
 * @param int $companyId Company identifier.
 * @param string $customerCode Customer code.
 * @param string $type Tariff record type.
 * @param array<string, mixed> $record Submitted values.
 * @param string $actorCode Authenticated user code.
 * @return void
 */
function grompil_customer_tariff_record_save(
    int $companyId,
    string $customerCode,
    string $type,
    array $record,
    string $actorCode
): void {
    if (preg_match('/^[A-Z0-9]{6}$/D', $customerCode) !== 1) {
        throw new InvalidArgumentException('invalid_customer');
    }
    $customer = db_query_params(
        'customer_tariff.customer_check',
        'SELECT 1 FROM bt_customers WHERE company_id = $1 AND customer_code = $2 AND is_active',
        [$companyId, $customerCode]
    );
    if (pg_num_rows($customer) !== 1) {
        throw new InvalidArgumentException('invalid_customer');
    }
    $idValue = $record['id'] ?? '';
    if (!is_int($idValue) && !is_string($idValue)) {
        throw new InvalidArgumentException('invalid_tariff_record');
    }
    $id = $idValue === '' ? null : filter_var($idValue, FILTER_VALIDATE_INT);
    if ($idValue !== '' && ($id === false || $id < 1)) {
        throw new InvalidArgumentException('invalid_tariff_record');
    }
    $parseDate = static function (mixed $value, bool $required): ?string {
        if (!is_string($value)) {
            throw new InvalidArgumentException('invalid_tariff_date');
        }
        $value = trim($value);
        if ($value === '') {
            if ($required) throw new InvalidArgumentException('invalid_tariff_date');
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('invalid_tariff_date');
        }
        return $value;
    };
    $validFrom = $parseDate($record['valid_from'] ?? '', true);
    $validUntil = $parseDate($record['valid_until'] ?? '', false);
    if ($validUntil !== null && $validUntil < $validFrom) {
        throw new InvalidArgumentException('invalid_tariff_date_range');
    }
    $sourceCheckedAtValue = $record['source_checked_at'] ?? '';
    if (!is_string($sourceCheckedAtValue)) {
        throw new InvalidArgumentException('invalid_tariff_date');
    }
    $sourceCheckedAt = trim($sourceCheckedAtValue);
    if ($sourceCheckedAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?$/D', $sourceCheckedAt)) {
        throw new InvalidArgumentException('invalid_tariff_date');
    }

    if ($type === 'reimbursement') {
        $categoryCode = strtoupper(trim((string) ($record['reimbursement_category_code'] ?? '')));
        $category = db_query_params(
            'customer_tariff.category_check',
            'SELECT 1 FROM xt_apb_reimbursement_categories WHERE code = $1 AND is_active',
            [$categoryCode]
        );
        if (pg_num_rows($category) !== 1) {
            throw new InvalidArgumentException('invalid_tariff_category');
        }
        $values = [];
        foreach (['mutuality_code', 'mutuality_category_code', 'cg1_code', 'cg2_code'] as $field) {
            $value = $record[$field] ?? '';
            if (!is_string($value)) throw new InvalidArgumentException('invalid_tariff_record');
            $value = trim($value);
            $limit = $field === 'mutuality_code' ? 40 : 40;
            if (mb_strlen($value) > $limit) throw new InvalidArgumentException('invalid_tariff_record');
            $values[$field] = $value === '' ? null : ($field === 'mutuality_code' ? strtoupper($value) : $value);
        }
        if ($id === null) {
            db_query_params(
                'customer_tariff.reimbursement_insert',
                'INSERT INTO dt_customer_reimbursement_profiles (
                    company_id, customer_code, reimbursement_category_code, mutuality_code,
                    mutuality_category_code, cg1_code, cg2_code, valid_from, valid_until,
                    source_checked_at, source_key, created_by_user_code, updated_by_user_code
                 ) VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,NULLIF($10, \'\')::timestamptz, \'manual\',$11,$11)',
                [$companyId, $customerCode, $categoryCode, $values['mutuality_code'],
                    $values['mutuality_category_code'], $values['cg1_code'], $values['cg2_code'],
                    $validFrom, $validUntil, $sourceCheckedAt, $actorCode]
            );
        } else {
            db_query_params(
                'customer_tariff.reimbursement_update',
                'UPDATE dt_customer_reimbursement_profiles
                 SET reimbursement_category_code=$1, mutuality_code=$2, mutuality_category_code=$3,
                     cg1_code=$4, cg2_code=$5, valid_from=$6, valid_until=$7,
                     source_checked_at=NULLIF($8, \'\')::timestamptz,
                     updated_by_user_code=$9, updated_at=now()
                 WHERE id=$10 AND company_id=$11 AND customer_code=$12',
                [$categoryCode, $values['mutuality_code'], $values['mutuality_category_code'],
                    $values['cg1_code'], $values['cg2_code'], $validFrom, $validUntil,
                    $sourceCheckedAt, $actorCode, $id, $companyId, $customerCode]
            );
        }
        return;
    }

    if ($type !== 'attestations') {
        throw new InvalidArgumentException('invalid_tariff_type');
    }
    $attestationType = $record['attestation_type_code'] ?? '';
    $attestationNumber = $record['attestation_number'] ?? '';
    $hospitalizedValue = $record['is_hospitalized'] ?? '';
    if (!is_string($attestationType) || !is_string($attestationNumber) || !is_string($hospitalizedValue)) {
        throw new InvalidArgumentException('invalid_tariff_record');
    }
    $attestationType = trim($attestationType);
    $attestationNumber = trim($attestationNumber);
    if ($attestationType === '' || mb_strlen($attestationType) > 80 || mb_strlen($attestationNumber) > 120
        || !in_array($hospitalizedValue, ['', 'true', 'false'], true)) {
        throw new InvalidArgumentException('invalid_tariff_record');
    }
    $hospitalized = $hospitalizedValue === '' ? null : $hospitalizedValue;
    if ($id === null) {
        db_query_params(
            'customer_tariff.attestation_insert',
            'INSERT INTO dt_customer_tariff_attestations (
                company_id, customer_code, attestation_type_code, attestation_number,
                is_hospitalized, valid_from, valid_until, source_checked_at,
                source_key, created_by_user_code, updated_by_user_code
             ) VALUES ($1,$2,$3,$4,$5::boolean,$6,$7,NULLIF($8, \'\')::timestamptz, \'manual\',$9,$9)',
            [$companyId, $customerCode, $attestationType, $attestationNumber === '' ? null : $attestationNumber,
                $hospitalized, $validFrom, $validUntil, $sourceCheckedAt, $actorCode]
        );
    } else {
        db_query_params(
            'customer_tariff.attestation_update',
            'UPDATE dt_customer_tariff_attestations
             SET attestation_type_code=$1, attestation_number=$2, is_hospitalized=$3::boolean,
                 valid_from=$4, valid_until=$5, source_checked_at=NULLIF($6, \'\')::timestamptz,
                 updated_by_user_code=$7, updated_at=now()
             WHERE id=$8 AND company_id=$9 AND customer_code=$10',
            [$attestationType, $attestationNumber === '' ? null : $attestationNumber, $hospitalized,
                $validFrom, $validUntil, $sourceCheckedAt, $actorCode, $id, $companyId, $customerCode]
        );
    }
}

/**
 * Set the active state of one stored tariff record without deleting its history.
 *
 * @param int $companyId Company identifier.
 * @param string $customerCode Customer code.
 * @param string $type Tariff record type.
 * @param int $id Record identifier.
 * @param bool $isActive New state.
 * @param string $actorCode Authenticated user code.
 * @return void
 */
function grompil_customer_tariff_record_set_active(
    int $companyId,
    string $customerCode,
    string $type,
    int $id,
    bool $isActive,
    string $actorCode
): void {
    $table = match ($type) {
        'reimbursement' => 'dt_customer_reimbursement_profiles',
        'attestations' => 'dt_customer_tariff_attestations',
        default => throw new InvalidArgumentException('invalid_tariff_type'),
    };
    db_query_params(
        'customer_tariff.set_active',
        'UPDATE ' . $table . '
         SET is_active=$1, updated_by_user_code=$2, updated_at=now()
         WHERE company_id=$3 AND customer_code=$4 AND id=$5',
        [$isActive ? 'true' : 'false', $actorCode, $companyId, $customerCode, $id]
    );
}

/**
 * Serve the dispensing screen's JSON API for one customer's profile.
 *
 * @param int $companyId Company identifier.
 * @param string $actorCode Authenticated user code.
 * @return never
 */
function grompil_customer_profile_api(int $companyId, string $actorCode): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $respond = static function (array $body, int $status = 200): never {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $payload = [];
    if ($method === 'POST') {
        $payload = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($payload) || !is_string($payload['csrf_token'] ?? null)
            || !hash_equals(csrf_token(), $payload['csrf_token'])) {
            $respond(['error' => 'request_rejected'], 403);
        }
    } elseif ($method !== 'GET') {
        $respond(['error' => 'method_not_allowed'], 405);
    }

    $customerCodeValue = $payload['customer_code'] ?? $_GET['customer_code'] ?? '';
    if (!is_string($customerCodeValue)) {
        $respond(['error' => 'invalid_customer'], 400);
    }
    $customerCode = strtoupper(trim($customerCodeValue));
    if (preg_match('/^[A-Z0-9]{6}$/D', $customerCode) !== 1) {
        $respond(['error' => 'invalid_customer'], 400);
    }
    if ($method === 'GET' && ($_GET['tariff_data'] ?? '') === '1') {
        try {
            $customer = db_query_params(
                'customer_tariff.customer_check',
                'SELECT 1 FROM bt_customers WHERE company_id = $1 AND customer_code = $2',
                [$companyId, $customerCode]
            );
            if (pg_num_rows($customer) !== 1) {
                $respond(['error' => 'invalid_customer'], 404);
            }
            $respond(['tariff_data' => grompil_customer_tariff_data_get($companyId, $customerCode)]);
        } catch (Throwable $error) {
            error_log('Customer tariff data request failed: ' . get_class($error));
            $respond(['error' => 'tariff_data_unavailable'], 503);
        }
    }
    if ($method === 'POST' && ($payload['action'] ?? '') === 'kbo_lookup') {
        $vatNumber = is_string($payload['vat_number'] ?? null) ? trim($payload['vat_number']) : '';
        $digits = preg_replace('/\D+/', '', $vatNumber) ?? '';
        if (!preg_match('/^(?:0|1)?\d{9}$/D', $digits)) {
            $respond(['error' => 'invalid_vat_number', 'message' => fn_t('customer_profile_kbo_invalid')], 422);
        }
        try {
            $details = grompil_kbo_lookup($digits);
            $respond(['kbo' => $details, 'status_label' => fn_t('company_kbo_status')]);
        } catch (Throwable $error) {
            $message = $error->getMessage();
            $errorKey = match (true) {
                $message === 'kbo_not_configured' => 'company_kbo_not_configured',
                $message === 'kbo_weekly_limit_reached' => 'company_kbo_weekly_limit',
                $message === 'kbo_service_quota_exceeded' => 'company_kbo_service_quota_exceeded',
                $message === 'kbo_terms_not_accepted' => 'company_kbo_terms_not_accepted',
                $message === 'kbo_authentication_failed' => 'company_kbo_authentication_failed',
                str_starts_with($message, 'kbo_transport_error:') || str_starts_with($message, 'kbo_http_error:')
                    => 'company_kbo_service_unavailable',
                default => 'company_kbo_failed',
            };
            $respond(['error' => 'kbo_lookup_failed', 'message' => fn_t($errorKey)], 503);
        }
    }
    try {
        if ($method === 'POST' && ($payload['action'] ?? '') === 'tariff_save') {
            $type = is_string($payload['type'] ?? null) ? $payload['type'] : '';
            $record = is_array($payload['record'] ?? null) ? $payload['record'] : [];
            grompil_customer_tariff_record_save($companyId, $customerCode, $type, $record, $actorCode);
            $respond(['tariff_data' => grompil_customer_tariff_data_get($companyId, $customerCode)]);
        }
        if ($method === 'POST' && ($payload['action'] ?? '') === 'tariff_set_active') {
            $type = is_string($payload['type'] ?? null) ? $payload['type'] : '';
            $idValue = $payload['id'] ?? null;
            $activeValue = $payload['is_active'] ?? null;
            if ((!is_int($idValue) && !(is_string($idValue) && ctype_digit($idValue))) || !is_bool($activeValue)) {
                $respond(['error' => 'invalid_tariff_record'], 422);
            }
            grompil_customer_tariff_record_set_active(
                $companyId, $customerCode, $type, (int) $idValue, $activeValue, $actorCode
            );
            $respond(['tariff_data' => grompil_customer_tariff_data_get($companyId, $customerCode)]);
        }
        if ($method === 'POST') {
            grompil_customer_profile_save($companyId, $customerCode, $payload, $actorCode);
        }
        $respond(['profile' => grompil_customer_profile_get($companyId, $customerCode)]);
    } catch (InvalidArgumentException $error) {
        $respond(['error' => $error->getMessage()], 422);
    } catch (Throwable $error) {
        error_log('Customer profile request failed: ' . get_class($error));
        $respond(['error' => 'profile_unavailable'], 503);
    }
}

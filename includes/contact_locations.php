<?php
/**
 * @date_cre: Sat 2026-11-07 14:57:26
 * @date_mut: Sun 2026-11-29
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Provides reusable access to user and company contacts and locations.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:contact_locations
 */

declare(strict_types=1);

/**
 * Return a user's active login email address.
 *
 * @param string $userCode The stable user code.
 * @return string
 */
function grompil_user_login_email(string $userCode): string
{
    $result = db_query_params(
        'contacts.user_login_email',
        'SELECT contact_value FROM dt_user_contacts
         WHERE user_code = $1 AND is_login_email AND is_active
         LIMIT 1',
        [$userCode]
    );
    $row = $result ? pg_fetch_assoc($result) : false;
    return $row ? (string) $row['contact_value'] : '';
}

/**
 * Save or replace the login email contact for a user.
 *
 * @param string $userCode The stable user code.
 * @param ?int $companyId The user's tenant, if any.
 * @param string $email The normalized email address.
 * @return bool
 */
function grompil_save_user_login_email(string $userCode, ?int $companyId, string $email): bool
{
    $result = db_query_params(
        'contacts.save_user_login_email',
        "INSERT INTO dt_user_contacts (
            user_code, company_id, contact_type_key, purpose_key, contact_value,
            is_login_email, is_primary, is_active
         ) VALUES ($1, $2, 'email', 'login', $3, TRUE, TRUE, TRUE)
         ON CONFLICT (user_code, contact_type_key, purpose_key) DO UPDATE
         SET company_id = EXCLUDED.company_id, contact_value = EXCLUDED.contact_value,
             is_login_email = TRUE, is_primary = TRUE, is_active = TRUE, updated_at = now()",
        [$userCode, $companyId, strtolower(trim($email))]
    );
    return $result !== false;
}

/**
 * Load the user's primary residential address for legacy single-address forms.
 *
 * @param string $userCode The stable user code.
 * @return array<string, string>
 */
function grompil_user_primary_address(string $userCode): array
{
    $empty = grompil_empty_address();
    $result = db_query_params(
        'contacts.user_primary_address',
        "SELECT street, house_number, box_number, postal_code, city, country_code, address_reference_id,
                lambert72_x, lambert72_y, wgs84_latitude, wgs84_longitude
         FROM dt_user_locations
         WHERE user_code = $1 AND address_type_key = 'residential' AND is_primary AND is_active
         LIMIT 1",
        [$userCode]
    );
    $row = $result ? pg_fetch_assoc($result) : false;
    return $row ? array_map('strval', $row) : $empty;
}

/**
 * Load the company's active head-office address for legacy single-address forms.
 *
 * @param int $companyId The company identifier.
 * @return array<string, string>
 */
function grompil_company_head_office(int $companyId): array
{
    $empty = grompil_empty_address();
    $result = db_query_params(
        'contacts.company_head_office',
        "SELECT street, house_number, box_number, postal_code, city, country_code, address_reference_id,
                lambert72_x, lambert72_y, wgs84_latitude, wgs84_longitude
         FROM dt_company_locations
         WHERE company_id = $1 AND address_type_key = 'headquarters' AND is_primary AND is_active
         LIMIT 1",
        [$companyId]
    );
    $row = $result ? pg_fetch_assoc($result) : false;
    return $row ? array_map('strval', $row) : $empty;
}

/**
 * Validate and normalize an IBAN using its country length and MOD-97 checksum.
 *
 * @param mixed $value Submitted bank account value.
 * @return ?string The normalized IBAN, or null when invalid.
 */
function grompil_normalize_valid_iban(mixed $value): ?string
{
    $iban = strtoupper(preg_replace('/\s+/u', '', trim((string) ($value ?? ''))) ?? '');
    if ($iban === '') {
        return '';
    }
    $countryLengths = [
        'AD' => 24, 'AE' => 23, 'AL' => 28, 'AT' => 20, 'AZ' => 28, 'BA' => 20, 'BE' => 16,
        'BG' => 22, 'BH' => 22, 'BR' => 29, 'BY' => 28, 'CH' => 21, 'CR' => 22, 'CY' => 28,
        'CZ' => 24, 'DE' => 22, 'DK' => 18, 'DO' => 28, 'EE' => 20, 'EG' => 29, 'ES' => 24,
        'FI' => 18, 'FO' => 18, 'FR' => 27, 'GB' => 22, 'GE' => 22, 'GI' => 23, 'GL' => 18,
        'GR' => 27, 'GT' => 28, 'HR' => 21, 'HU' => 28, 'IE' => 22, 'IL' => 23, 'IQ' => 23,
        'IS' => 26, 'IT' => 27, 'JO' => 30, 'KW' => 30, 'KZ' => 20, 'LB' => 28, 'LC' => 32,
        'LI' => 21, 'LT' => 20, 'LU' => 20, 'LV' => 21, 'LY' => 25, 'MC' => 27, 'MD' => 24,
        'ME' => 22, 'MK' => 19, 'MN' => 20, 'MR' => 27, 'MT' => 31, 'MU' => 30, 'NL' => 18,
        'NO' => 15, 'OM' => 23, 'PK' => 24, 'PL' => 28, 'PS' => 29, 'PT' => 25, 'QA' => 29,
        'RO' => 24, 'RS' => 22, 'RU' => 33, 'SA' => 24, 'SC' => 31, 'SE' => 24, 'SI' => 19,
        'SK' => 24, 'SM' => 27, 'ST' => 25, 'SV' => 28, 'TL' => 23, 'TN' => 24, 'TR' => 26,
        'UA' => 29, 'VA' => 22, 'VG' => 24, 'XK' => 20,
    ];
    if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]+$/D', $iban) !== 1
        || strlen($iban) !== ($countryLengths[substr($iban, 0, 2)] ?? -1)) {
        return null;
    }
    $reordered = substr($iban, 4) . substr($iban, 0, 4);
    $remainder = 0;
    foreach (str_split($reordered) as $character) {
        if ($character >= '0' && $character <= '9') {
            $remainder = (($remainder * 10) + (int) $character) % 97;
        } else {
            $remainder = (($remainder * 100) + (ord($character) - 55)) % 97;
        }
    }
    return $remainder === 1 ? $iban : null;
}

/**
 * Return a consistent empty address structure.
 *
 * @return array<string, string>
 */
function grompil_empty_address(): array
{
    return [
        'street' => '', 'house_number' => '', 'box_number' => '', 'postal_code' => '',
        'city' => '', 'country_code' => 'BE', 'address_reference_id' => '',
        'lambert72_x' => '', 'lambert72_y' => '', 'wgs84_latitude' => '', 'wgs84_longitude' => '',
    ];
}

/**
 * Validate and normalize one coordinate received from an address form.
 *
 * @param mixed $value Submitted coordinate.
 * @param float $minimum Inclusive minimum.
 * @param float $maximum Inclusive maximum.
 * @param int $precision Decimal places to keep.
 * @return ?string
 */
function grompil_address_coordinate(mixed $value, float $minimum, float $maximum, int $precision): ?string
{
    $value = trim((string) ($value ?? ''));
    if ($value === '' || !is_numeric($value)) {
        return null;
    }
    $number = (float) $value;
    return is_finite($number) && $number >= $minimum && $number <= $maximum
        ? number_format($number, $precision, '.', '')
        : null;
}

/**
 * Build a Google Maps search URL from stored WGS84 coordinates.
 *
 * @param mixed $latitude Latitude.
 * @param mixed $longitude Longitude.
 * @return ?string
 */
function grompil_google_maps_url(mixed $latitude, mixed $longitude): ?string
{
    $latitude = grompil_address_coordinate($latitude, -90, 90, 7);
    $longitude = grompil_address_coordinate($longitude, -180, 180, 7);
    return $latitude === null || $longitude === null
        ? null
        : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($latitude . ',' . $longitude);
}

/**
 * Return an icon-only, accessible Google Maps link for an address.
 *
 * @param mixed $latitude Latitude.
 * @param mixed $longitude Longitude.
 * @param string $address The address.
 *
 * @return string The resulting text.
 */
function grompil_google_maps_link(mixed $latitude, mixed $longitude, string $address = ''): string
{
    $url = grompil_google_maps_url($latitude, $longitude);
    if ($url === null && trim($address) !== '') {
        $url = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(trim($address));
    }
    if ($url === null) {
        return '';
    }
    $label = fn_t('address_google_maps');
    return '<a class="address-map-link link-primary text-decoration-none ms-2" href="' . e($url)
        . '" target="_blank" rel="noopener noreferrer" title="' . e($label)
        . '" aria-label="' . e($label) . '"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">'
        . '<path d="M8 0a8 8 0 1 0 0 16A8 8 0 0 0 8 0ZM6.5 1.6a6.5 6.5 0 0 0-3.8 2.1h2.1c.4-.8 1-1.5 1.7-2.1ZM2 5.2a6.4 6.4 0 0 0-.5 2.1h2.2c.1-.7.2-1.4.5-2.1H2Zm-.5 3.5a6.4 6.4 0 0 0 .5 2.1h2.2a8 8 0 0 1-.5-2.1H1.5Zm1.2 3.4a6.5 6.5 0 0 0 3.8 2.1c-.7-.6-1.3-1.3-1.7-2.1H2.7ZM7.3 14a8 8 0 0 1-1.2-2.1h3.8A8 8 0 0 1 8.7 14a6.7 6.7 0 0 1-1.4 0Zm3.9-.3a6.5 6.5 0 0 0 2.1-1.6h-2.1c-.4.6-.8 1.2-1.3 1.7.4 0 .9 0 1.3-.1ZM11.2 10.6H4.8a6.6 6.6 0 0 1-.6-2.1h7.6a6.6 6.6 0 0 1-.6 2.1Zm.6-3.3H4.2c.1-.8.3-1.5.6-2.1h6.4c.3.6.5 1.3.6 2.1Zm2.7 0h-2.2a8 8 0 0 0-.5-2.1H14a6.4 6.4 0 0 1 .5 2.1Zm-1.7-3.4h-2.1c-.4-.8-1-1.5-1.7-2.1a6.5 6.5 0 0 1 3.8 2.1ZM8.7 2c.6.6 1.1 1.3 1.4 2.1H5.9C6.2 3.3 6.7 2.6 7.3 2a6.7 6.7 0 0 1 1.4 0Z"/></svg><span class="visually-hidden">'
        . e($label) . '</span></a>';
}

/**
 * Require an official address selection or an explicit manual-entry confirmation for Belgian addresses.
 *
 * @param array<string, mixed> $address Submitted address fields.
 * @param bool $manualConfirmed Whether the user confirmed saving without an official match.
 * @return bool
 */
function grompil_address_selection_allowed(array $address, bool $manualConfirmed): bool
{
    $hasAddress = false;
    foreach (['street', 'house_number', 'postal_code', 'city'] as $field) {
        if (trim((string) ($address[$field] ?? '')) !== '') {
            $hasAddress = true;
            break;
        }
    }
    if (!$hasAddress || strtoupper((string) ($address['country_code'] ?? 'BE')) !== 'BE') {
        return true;
    }
    return trim((string) ($address['address_reference_id'] ?? '')) !== '' || $manualConfirmed;
}

/**
 * Save a user's residential address without disturbing any other address type.
 *
 * @param string $userCode The stable user code.
 * @param ?int $companyId The user's tenant, if any.
 * @param array<string, string> $address The address fields.
 * @return bool
 */
function grompil_save_user_primary_address(string $userCode, ?int $companyId, array $address): bool
{
    $clearOtherPrimary = db_query_params(
        'contacts.clear_user_other_primary_addresses',
        "UPDATE dt_user_locations
         SET is_primary = FALSE, updated_at = now()
         WHERE user_code = $1 AND address_type_key <> 'residential'
           AND is_primary AND is_active",
        [$userCode]
    );
    if ($clearOtherPrimary === false) {
        return false;
    }

    $result = db_query_params(
        'contacts.save_user_primary_address',
        "INSERT INTO dt_user_locations (
            user_code, company_id, address_type_key, street, house_number, box_number,
            postal_code, city, country_code, address_reference_id, lambert72_x, lambert72_y,
            wgs84_latitude, wgs84_longitude, is_primary, is_active
         ) VALUES ($1, $2, 'residential', $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, TRUE, TRUE)
         ON CONFLICT (user_code, address_type_key) WHERE is_primary AND is_active DO UPDATE
         SET company_id = EXCLUDED.company_id, street = EXCLUDED.street,
             house_number = EXCLUDED.house_number, box_number = EXCLUDED.box_number,
             postal_code = EXCLUDED.postal_code, city = EXCLUDED.city,
             country_code = EXCLUDED.country_code, address_reference_id = EXCLUDED.address_reference_id,
             lambert72_x = EXCLUDED.lambert72_x, lambert72_y = EXCLUDED.lambert72_y,
             wgs84_latitude = EXCLUDED.wgs84_latitude, wgs84_longitude = EXCLUDED.wgs84_longitude,
             is_primary = TRUE, is_active = TRUE, updated_at = now()",
        [
            $userCode, $companyId, $address['street'] ?? '', $address['house_number'] ?? '',
            $address['box_number'] ?? '', $address['postal_code'] ?? '', $address['city'] ?? '',
            $address['country_code'] ?? 'BE', $address['address_reference_id'] ?? '',
            grompil_address_coordinate($address['lambert72_x'] ?? '', -1000000, 1000000, 3),
            grompil_address_coordinate($address['lambert72_y'] ?? '', -1000000, 1000000, 3),
            grompil_address_coordinate($address['wgs84_latitude'] ?? '', -90, 90, 7),
            grompil_address_coordinate($address['wgs84_longitude'] ?? '', -180, 180, 7),
        ]
    );
    return $result !== false;
}

/**
 * Save the company's head-office address without disturbing its other locations.
 *
 * @param int $companyId The company identifier.
 * @param array<string, string> $address The address fields.
 * @return bool
 */
function grompil_save_company_head_office(int $companyId, array $address): bool
{
    $result = db_query_params(
        'contacts.save_company_head_office',
        "INSERT INTO dt_company_locations (
            company_id, address_type_key, street, house_number, box_number,
            postal_code, city, country_code, address_reference_id, lambert72_x, lambert72_y,
            wgs84_latitude, wgs84_longitude, is_primary, is_public, is_active
         ) VALUES ($1, 'headquarters', $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, TRUE, TRUE, TRUE)
         ON CONFLICT (company_id, address_type_key) WHERE is_primary AND is_active DO UPDATE
         SET street = EXCLUDED.street, house_number = EXCLUDED.house_number,
             box_number = EXCLUDED.box_number, postal_code = EXCLUDED.postal_code,
             city = EXCLUDED.city, country_code = EXCLUDED.country_code,
             address_reference_id = EXCLUDED.address_reference_id,
             lambert72_x = EXCLUDED.lambert72_x, lambert72_y = EXCLUDED.lambert72_y,
             wgs84_latitude = EXCLUDED.wgs84_latitude, wgs84_longitude = EXCLUDED.wgs84_longitude,
             is_primary = TRUE, is_public = TRUE, is_active = TRUE, updated_at = now()",
        [
            $companyId, $address['street'] ?? '', $address['house_number'] ?? '',
            $address['box_number'] ?? '', $address['postal_code'] ?? '', $address['city'] ?? '',
            $address['country_code'] ?? 'BE', $address['address_reference_id'] ?? '',
            grompil_address_coordinate($address['lambert72_x'] ?? '', -1000000, 1000000, 3),
            grompil_address_coordinate($address['lambert72_y'] ?? '', -1000000, 1000000, 3),
            grompil_address_coordinate($address['wgs84_latitude'] ?? '', -90, 90, 7),
            grompil_address_coordinate($address['wgs84_longitude'] ?? '', -180, 180, 7),
        ]
    );
    return $result !== false;
}

/**
 * Save or remove one company contact identified by its type and purpose.
 *
 * @param int $companyId The company identifier.
 * @param string $typeKey The dd_varia contact type key.
 * @param string $purposeKey The contact purpose key.
 * @param string $value The contact value.
 * @return bool
 */
function grompil_save_company_contact(int $companyId, string $typeKey, string $purposeKey, string $value): bool
{
    $value = trim($value);
    if ($value === '') {
        $result = db_query_params(
            'contacts.delete_company_contact',
            'DELETE FROM dt_company_contacts WHERE company_id = $1 AND contact_type_key = $2 AND purpose_key = $3',
            [$companyId, $typeKey, $purposeKey]
        );
    } else {
        $result = db_query_params(
            'contacts.save_company_contact',
            'INSERT INTO dt_company_contacts (
                company_id, contact_type_key, purpose_key, contact_value, is_primary, is_public, is_active
             ) VALUES ($1, $2, $3, $4, TRUE, $5, TRUE)
             ON CONFLICT (company_id, contact_type_key, purpose_key) DO UPDATE
             SET contact_value = EXCLUDED.contact_value, is_primary = TRUE,
                 is_public = EXCLUDED.is_public, is_active = TRUE, updated_at = now()',
            [$companyId, $typeKey, $purposeKey, $value, $typeKey === 'phone' && $purposeKey === 'main' ? 'true' : 'false']
        );
    }
    return $result !== false;
}

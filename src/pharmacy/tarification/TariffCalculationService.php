<?php
/** First, deliberately conservative patient-contribution calculation. */

declare(strict_types=1);

namespace Grompil\Pharmacy\Tarification;

use InvalidArgumentException;
use RuntimeException;

final class TariffCalculationService
{
    /**
     * Calculate an initial patient contribution from the stored insurance code
     * and applicable APB TAR30 contributions. Returns an explicit unresolved
     * status whenever the tariff data does not identify one unambiguous rate.
     *
     * @param array<int, array<string, mixed>> $rules Latest applicable APB RIZIV rules.
     * @return array{status: string, amount_cents: ?int, amount_due_cents: ?int, source: string, details?: array<string, mixed>}
     */
    public function calculate(
        string $insuranceCode,
        ?int $publicPriceCents,
        ?int $reimbursementBasisCents,
        array $rules
    ): array
    {
        $insuranceCode = strtoupper(trim($insuranceCode));
        if ($insuranceCode === 'OXX') {
            if ($publicPriceCents === null || $publicPriceCents < 0) {
                return self::unresolved('missing_public_price');
            }
            return [
                'status' => 'calculated',
                'amount_cents' => 0,
                'amount_due_cents' => $publicPriceCents,
                'source' => 'public_price',
                'details' => [
                    'insurance_code' => $insuranceCode,
                    'public_price_cents' => $publicPriceCents,
                    'reimbursement_basis_cents' => null,
                    'contribution_field' => null,
                    'product_categories' => [],
                    'minimum_applied' => false,
                    'formula' => 'full_public_price',
                ],
            ];
        }
        if (!in_array($insuranceCode, ['110', '111'], true)) {
            return self::unresolved('unsupported_insurance_code');
        }

        $field = $insuranceCode === '111' ? 'increased_copay' : 'active_copay';
        $rates = [];
        $hasConditionalRule = false;
        foreach ($rules as $rule) {
            if (($rule['insurance_type'] ?? '') !== 'A') {
                continue;
            }
            // APB uses a blank, 0, or - in the one-character condition field
            // to mean that the reimbursement row has no special condition.
            $conditionCode = strtoupper(trim((string) ($rule['condition_code'] ?? '')));
            if (!in_array($conditionCode, ['', '0', '-'], true)) {
                $hasConditionalRule = true;
                continue;
            }
            $category = trim((string) ($rule['product_reimbursement_category'] ?? ''));
            if (!in_array($category, ['A', 'B', 'C', 'S', 'X', 'W', 'J'], true)) {
                continue;
            }
            $rawRate = trim((string) ($rule[$field] ?? ''));
            if ($rawRate === '99999') {
                return self::unresolved('tariff_requires_manual_calculation');
            }
            if (preg_match('/^[0-9]{5}$/D', $rawRate) !== 1) {
                continue;
            }
            // APB stores RGA/RGW as a five-digit amount in euro cents.
            $rateCents = (int) $rawRate;
            $minimumApplied = false;
            if ($category === 'A' && $rateCents === 0) {
                $rateCents = $insuranceCode === '111' ? 100 : 200;
                $minimumApplied = true;
            }
            $rates[$rateCents][] = [
                'product_category' => $category,
                'condition_code' => $conditionCode,
                'raw_rate' => $rawRate,
                'effective_date' => (string) ($rule['effective_date'] ?? ''),
                'source_supplement_date' => (string) ($rule['source_supplement_date'] ?? ''),
                'minimum_applied' => $minimumApplied,
                'temporary_future_preview' => in_array(
                    $rule['temporary_future_preview'] ?? false,
                    [true, 't', '1', 1],
                    true
                ),
            ];
        }

        if (count($rates) === 1) {
            $contributionCents = (int) array_key_first($rates);
            if ($publicPriceCents === null || $reimbursementBasisCents === null) {
                return self::unresolved('missing_apb_price_or_reimbursement_basis');
            }
            // The patient always pays at least the remgeld. Any public-price
            // amount above the reimbursement basis is added to that amount.
            return [
                'status' => 'calculated',
                'amount_cents' => $contributionCents,
                'amount_due_cents' => $contributionCents + max(0, $publicPriceCents - $reimbursementBasisCents),
                'source' => $insuranceCode === '111' ? 'apb_wigw_copay' : 'apb_active_copay',
                'details' => [
                    'insurance_code' => $insuranceCode,
                    'public_price_cents' => $publicPriceCents,
                    'reimbursement_basis_cents' => $reimbursementBasisCents,
                    'contribution_field' => $insuranceCode === '111' ? 'RGW' : 'RGA',
                    'product_categories' => array_values(array_unique(array_column($rates[$contributionCents], 'product_category'))),
                    'rules' => $rates[$contributionCents],
                    'temporary_future_rule_used' => count(array_filter(
                        $rates[$contributionCents],
                        static fn (array $candidate): bool => $candidate['temporary_future_preview']
                    )) > 0,
                    'temporary_future_effective_date' => self::temporaryFutureEffectiveDate(
                        $rates[$contributionCents]
                    ),
                    'temporary_future_override_until' => '2026-12-31',
                    'minimum_applied' => count(array_filter($rates[$contributionCents], static fn (array $candidate): bool => $candidate['minimum_applied'])) > 0,
                    'formula' => 'remgeld_plus_price_above_basis',
                ],
            ];
        }
        if (count($rates) > 1) {
            return self::unresolved('ambiguous_apb_tariff');
        }
        return self::unresolved($hasConditionalRule ? 'attestation_or_condition_required' : 'apb_tariff_unavailable');
    }

    public static function decimalToCents(mixed $value): ?int
    {
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || preg_match('/^\d+(?:\.\d{1,2})?$/D', $text) !== 1) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    /** @return array{status: string, amount_cents: null, amount_due_cents: null, source: string} */
    private static function unresolved(string $status): array
    {
        return ['status' => $status, 'amount_cents' => null, 'amount_due_cents' => null, 'source' => 'unresolved'];
    }

    /** @param array<int, array<string, mixed>> $candidates */
    private static function temporaryFutureEffectiveDate(array $candidates): ?string
    {
        $dates = [];
        foreach ($candidates as $candidate) {
            if ($candidate['temporary_future_preview'] && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $candidate['effective_date']) === 1) {
                $dates[] = $candidate['effective_date'];
            }
        }
        return $dates === [] ? null : max($dates);
    }
}

final class TariffCalculationRepository
{
    public function __construct(private readonly TariffCalculationService $calculator = new TariffCalculationService())
    {
    }

    /**
     * @param array<int, array{cnk: string, public_price: mixed, reimbursement_basis?: mixed}> $products
     * @return array<string, array{status: string, amount_cents: ?int, amount_due_cents: ?int, source: string, details?: array<string, mixed>}>
     */
    public function quotesForCustomer(int $companyId, string $customerCode, array $products): array
    {
        if ($companyId < 1 || preg_match('/^[A-Z0-9]{6}$/D', $customerCode) !== 1) {
            throw new InvalidArgumentException('invalid_tariff_quote_input');
        }
        $validProducts = [];
        foreach ($products as $product) {
            $cnk = (string) ($product['cnk'] ?? '');
            if (preg_match('/^[0-9]{7}$/D', $cnk) === 1) {
                $validProducts[$cnk] = [
                    'public_price_cents' => TariffCalculationService::decimalToCents($product['public_price'] ?? null),
                    'reimbursement_basis_cents' => TariffCalculationService::decimalToCents($product['reimbursement_basis'] ?? null),
                ];
            }
        }
        if ($validProducts === []) {
            return [];
        }

        $profileResult = \db_query_params(
            'tarification.active_customer_reimbursement_profile',
            'SELECT reimbursement_category_code
             FROM public.dt_customer_reimbursement_profiles
             WHERE company_id=$1 AND customer_code=$2 AND is_active
               AND valid_from <= CURRENT_DATE
               AND (valid_until IS NULL OR valid_until >= CURRENT_DATE)
             ORDER BY valid_from DESC, id DESC
             LIMIT 2',
            [$companyId, $customerCode]
        );
        if ($profileResult === false) {
            throw new RuntimeException('customer_tariff_profile_unavailable');
        }
        $profiles = [];
        while ($row = \pg_fetch_assoc($profileResult)) {
            $profiles[] = (string) ($row['reimbursement_category_code'] ?? '');
        }
        if (count($profiles) !== 1) {
            $status = count($profiles) > 1 ? 'ambiguous_patient_profile' : 'patient_profile_unavailable';
            $quotes = [];
            foreach ($validProducts as $cnk => $_prices) {
                $quotes[$cnk] = ['status' => $status, 'amount_cents' => null, 'amount_due_cents' => null, 'source' => 'unresolved'];
            }
            return $quotes;
        }

        $categoryCode = $profiles[0];
        if ($categoryCode === 'OXX') {
            $quotes = [];
            foreach ($validProducts as $cnk => $prices) {
                $quotes[$cnk] = $this->calculator->calculate(
                    'OXX', $prices['public_price_cents'], $prices['reimbursement_basis_cents'], []
                );
            }
            return $quotes;
        }

        $cnkArray = '{' . implode(',', array_keys($validProducts)) . '}';
        $ruleResult = \db_query_params(
            'tarification.current_apb_tar30_rules',
            "SELECT cnk, insurance_type, product_reimbursement_category, condition_code,
                    active_copay, increased_copay, effective_date, source_supplement_date,
                    temporary_future_preview
             FROM (
                 SELECT DISTINCT ON (cnk, insurance_type, product_reimbursement_category, condition_code)
                        cnk, insurance_type, product_reimbursement_category, condition_code,
                        active_copay, increased_copay, effective_date, source_supplement_date,
                        temporary_future_preview
                 FROM (
                     SELECT DISTINCT ON (
                                cnk,
                                effective_date,
                                substring(source_record FROM 30 FOR 1),
                                substring(source_record FROM 31 FOR 1),
                                substring(source_record FROM 32 FOR 1)
                            )
                            cnk,
                            substring(source_record FROM 30 FOR 1) AS insurance_type,
                            substring(source_record FROM 31 FOR 1) AS product_reimbursement_category,
                            substring(source_record FROM 32 FOR 1) AS condition_code,
                            substring(source_record FROM 43 FOR 5) AS active_copay,
                            substring(source_record FROM 48 FOR 5) AS increased_copay,
                            change_type, effective_date, source_supplement_date, id,
                            (effective_date > CURRENT_DATE) AS temporary_future_preview
                     FROM public.xt_apb_tar30_rule
                     WHERE cnk = ANY($1::VARCHAR[])
                       -- Temporary tariff-preview window. This uses the 2027-01-01 rules
                       -- through 2026-12-31 for development only, then automatically
                       -- returns to the current-date check on 2027-01-01.
                       AND effective_date <= CASE
                           WHEN CURRENT_DATE <= DATE '2026-12-31' THEN DATE '2027-01-01'
                           ELSE CURRENT_DATE
                       END
                       AND substring(source_record FROM 30 FOR 1) = 'A'
                     ORDER BY cnk, effective_date,
                              substring(source_record FROM 30 FOR 1),
                              substring(source_record FROM 31 FOR 1),
                              substring(source_record FROM 32 FOR 1),
                              source_supplement_date DESC, id DESC
                 ) latest_operations
                 WHERE change_type NOT IN ('5', '8')
                 ORDER BY cnk, insurance_type, product_reimbursement_category, condition_code,
                          effective_date DESC, source_supplement_date DESC, id DESC
             ) current_rules
             ORDER BY cnk, effective_date DESC, source_supplement_date DESC",
            [$cnkArray]
        );
        if ($ruleResult === false) {
            throw new RuntimeException('apb_tariff_rules_unavailable');
        }
        $rulesByCnk = [];
        while ($row = \pg_fetch_assoc($ruleResult)) {
            $rulesByCnk[(string) $row['cnk']][] = $row;
        }
        $quotes = [];
        foreach ($validProducts as $cnk => $prices) {
            $quotes[$cnk] = $this->calculator->calculate(
                $categoryCode,
                $prices['public_price_cents'],
                $prices['reimbursement_basis_cents'],
                $rulesByCnk[$cnk] ?? []
            );
        }
        return $quotes;
    }
}

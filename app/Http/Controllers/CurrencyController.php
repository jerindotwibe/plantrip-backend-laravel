<?php

namespace App\Http\Controllers;

use App\Services\CurrencyService;
use Illuminate\Http\Request;

class CurrencyController extends Controller
{
    protected function matrixResponse(array $matrix, ?string $message = null): array
    {
        $usdRates = $matrix['USD'] ?? CurrencyService::DEFAULT_RATES;
        $payload = [
            'base'            => 'USD',
            'base_currencies' => CurrencyService::BASE_CURRENCIES,
            'base_metadata'   => CurrencyService::BASE_METADATA,
            'rates'           => $usdRates,
            'matrix'          => $matrix,
            'rates_matrix'    => $matrix,
            'currencies'      => CurrencyService::currenciesWithRates($matrix),
        ];

        if ($message !== null) {
            return ['message' => $message] + $payload;
        }

        return $payload;
    }

    /**
     * GET /api/currency-rates
     * Public endpoint returning base currencies, country matrix, USD rates, and currency metadata.
     */
    public function index()
    {
        $matrix = CurrencyService::getMatrix();

        return response()->json($this->matrixResponse($matrix));
    }

    /**
     * GET /api/currency-rates/convert
     * Convert an amount using the active country-based conversion matrix.
     */
    public function convert(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
            'from'   => 'nullable|string|max:10',
            'to'     => 'nullable|string|max:10',
        ]);

        $matrix    = CurrencyService::getMatrix();
        $from      = CurrencyService::normalizeCode($validated['from'] ?? 'USD', 'USD');
        $to        = CurrencyService::normalizeCode($validated['to'] ?? 'USD', 'USD');
        $rate      = CurrencyService::directRate($from, $to, $matrix);
        $converted = CurrencyService::convert((float) $validated['amount'], $from, $to, $matrix);

        return response()->json([
            'amount'           => (float) $validated['amount'],
            'from'             => $from,
            'to'               => $to,
            'rate'             => $rate,
            'converted_amount' => $converted,
            'formatted'        => CurrencyService::format($converted, $to),
        ]);
    }

    // ─── Admin Routes ──────────────────────────────────────────────────────────

    /**
     * PUT /api/admin/currency-rates
     * Update country-based conversion matrix (or legacy flat USD-based rates).
     */
    public function update(Request $request)
    {
        // 1) Matrix payload: { matrix: {...} }, { rates_matrix: {...} }, or { THB: {...}, ... }
        $rawMatrix = null;
        if ($request->has('matrix') && is_array($request->input('matrix'))) {
            $rawMatrix = $request->input('matrix');
        } elseif ($request->has('rates_matrix') && is_array($request->input('rates_matrix'))) {
            $rawMatrix = $request->input('rates_matrix');
        } else {
            $topLevelBases = $request->only(CurrencyService::BASE_CURRENCIES);
            if (!empty($topLevelBases) && collect($topLevelBases)->contains(fn($v) => is_array($v))) {
                $rawMatrix = $topLevelBases;
            }
        }

        if ($rawMatrix !== null) {
            if (empty($rawMatrix)) {
                return response()->json([
                    'message' => 'Please provide conversion rates for at least one base currency.',
                ], 422);
            }

            $normalizedMatrixInput = [];
            foreach ($rawMatrix as $baseKey => $row) {
                $base = strtoupper(trim((string) $baseKey));
                if (!CurrencyService::isBaseCurrency($base)) {
                    return response()->json([
                        'message' => "Unsupported base currency: {$baseKey}. Allowed: " . implode(', ', CurrencyService::BASE_CURRENCIES),
                    ], 422);
                }
                if (!is_array($row)) {
                    return response()->json([
                        'message' => "Rates for base {$base} must be an object mapping target currencies to positive numbers.",
                    ], 422);
                }

                $normalizedMatrixInput[$base] = [];
                foreach ($row as $targetKey => $val) {
                    $target = strtoupper(trim((string) $targetKey));
                    if (!CurrencyService::isSupported($target)) {
                        return response()->json([
                            'message' => "Unsupported target currency code: {$targetKey}",
                        ], 422);
                    }
                    if ($target === $base) {
                        $normalizedMatrixInput[$base][$target] = 1.0;
                        continue;
                    }
                    if (!is_numeric($val) || (float) $val <= 0) {
                        return response()->json([
                            'message' => "Please enter a valid positive rate for 1 {$base} → {$target}.",
                        ], 422);
                    }
                    $normalizedMatrixInput[$base][$target] = (float) $val;
                }
            }

            $matrix = CurrencyService::saveMatrix($normalizedMatrixInput);

            return response()->json(
                $this->matrixResponse($matrix, 'Conversion rates updated successfully.')
            );
        }

        // 2) Legacy flat USD-based payload: { rates: { INR: 84, ... } } or { INR: 84, ... }
        $rawRates = $request->has('rates') && is_array($request->input('rates'))
            ? $request->input('rates')
            : $request->only(CurrencyService::CODES);

        if (empty($rawRates) || !is_array($rawRates)) {
            return response()->json([
                'message' => 'Please provide a matrix or rates object with currency codes and positive numeric rates.',
            ], 422);
        }

        $normalizedInput = [];
        foreach ($rawRates as $code => $val) {
            $upper = strtoupper(trim((string) $code));
            if (!CurrencyService::isSupported($upper)) {
                return response()->json([
                    'message' => "Unsupported currency code: {$code}",
                ], 422);
            }
            if ($upper === 'USD') {
                $normalizedInput['USD'] = 1.0;
                continue;
            }
            if (!is_numeric($val) || (float) $val <= 0) {
                return response()->json([
                    'message' => "Please enter a valid positive rate for {$upper}.",
                ], 422);
            }
            $normalizedInput[$upper] = (float) $val;
        }

        CurrencyService::saveRates($normalizedInput);
        $matrix = CurrencyService::getMatrix();

        return response()->json(
            $this->matrixResponse($matrix, 'Conversion rates updated successfully.')
        );
    }

    /**
     * POST /api/admin/currency-rates/reset
     * Reset conversion matrix and flat rates back to defaults.
     */
    public function reset()
    {
        $matrix = CurrencyService::resetMatrix();

        return response()->json(
            $this->matrixResponse($matrix, 'Conversion rates reset to default values.')
        );
    }
}

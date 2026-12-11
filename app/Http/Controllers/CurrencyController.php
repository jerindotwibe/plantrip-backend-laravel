<?php

namespace App\Http\Controllers;

use App\Services\CurrencyService;
use Illuminate\Http\Request;

class CurrencyController extends Controller
{
    /**
     * GET /api/currency-rates
     * Public endpoint returning base currency, exchange rates, and supported currency metadata.
     */
    public function index()
    {
        $rates = CurrencyService::getRates();

        return response()->json([
            'base'       => 'USD',
            'rates'      => $rates,
            'currencies' => CurrencyService::currenciesWithRates($rates),
        ]);
    }

    /**
     * GET /api/currency-rates/convert
     * Optional utility endpoint to convert an amount using server-side rates.
     */
    public function convert(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
            'from'   => 'nullable|string|max:10',
            'to'     => 'nullable|string|max:10',
        ]);

        $from = CurrencyService::normalizeCode($validated['from'] ?? 'USD', 'USD');
        $to   = CurrencyService::normalizeCode($validated['to'] ?? 'USD', 'USD');
        $converted = CurrencyService::convert((float) $validated['amount'], $from, $to);

        return response()->json([
            'amount'           => (float) $validated['amount'],
            'from'             => $from,
            'to'               => $to,
            'converted_amount' => $converted,
            'formatted'        => CurrencyService::format($converted, $to),
        ]);
    }

    // ─── Admin Routes ──────────────────────────────────────────────────────────

    /**
     * PUT /api/admin/currency-rates
     * Update USD-based conversion rates (persisted in settings table).
     */
    public function update(Request $request)
    {
        $rawRates = $request->has('rates') && is_array($request->input('rates'))
            ? $request->input('rates')
            : $request->only(CurrencyService::CODES);

        if (empty($rawRates) || !is_array($rawRates)) {
            return response()->json([
                'message' => 'Please provide a rates object with currency codes and positive numeric rates.',
            ], 422);
        }

        // Normalize keys to uppercase and strip USD from strict validation (always forced to 1)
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

        $rates = CurrencyService::saveRates($normalizedInput);

        return response()->json([
            'message'    => 'Conversion rates updated successfully.',
            'base'       => 'USD',
            'rates'      => $rates,
            'currencies' => CurrencyService::currenciesWithRates($rates),
        ]);
    }

    /**
     * POST /api/admin/currency-rates/reset
     * Reset conversion rates back to defaults.
     */
    public function reset()
    {
        $rates = CurrencyService::resetRates();

        return response()->json([
            'message'    => 'Conversion rates reset to default values.',
            'base'       => 'USD',
            'rates'      => $rates,
            'currencies' => CurrencyService::currenciesWithRates($rates),
        ]);
    }
}

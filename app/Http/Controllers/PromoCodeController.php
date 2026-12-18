<?php

namespace App\Http\Controllers;

use App\Models\PromoCode;
use App\Services\CurrencyService;
use Illuminate\Http\Request;

class PromoCodeController extends Controller
{
    /**
     * POST /api/promo-codes/validate
     * Validate a promo code and return the discount amount.
     */
    public function validate(Request $request)
    {
        if ($request->filled('promoCode') && !$request->filled('code')) {
            $request->merge(['code' => $request->input('promoCode')]);
        }

        $hasTotal = $request->filled('total_amount')
            || $request->filled('amount')
            || $request->filled('total')
            || $request->filled('subtotal');

        if (!$request->filled('total_amount')) {
            $amt = $request->input('amount', $request->input('total', $request->input('subtotal', 0)));
            $request->merge(['total_amount' => $amt]);
        }

        $request->validate([
            'code'         => 'required|string|max:50',
            'total_amount' => 'required|numeric|min:0',
            'currency'     => 'nullable|string|max:10',
        ]);

        $promo = PromoCode::where('code', strtoupper($request->code))->first();

        if (!$promo || !$promo->isValid()) {
            return response()->json([
                'valid'   => false,
                'message' => 'Invalid or expired promo code.',
            ], 422);
        }

        $currency = CurrencyService::normalizeCode($request->input('currency'), 'USD');
        $matrix = CurrencyService::getMatrix();
        $amountInUsd = CurrencyService::toUsd((float) $request->total_amount, $currency, $matrix);

        // If caller did not pass an order amount, return promo metadata without rejecting min_amount against 0
        if ($hasTotal) {
            $discountUsd = $promo->calculateDiscount($amountInUsd);

            if ($discountUsd === 0.0 && $amountInUsd < $promo->min_amount) {
                $minConverted = CurrencyService::convert((float) $promo->min_amount, 'USD', $currency, $matrix);
                $minLabel = CurrencyService::format($minConverted, $currency);
                return response()->json([
                    'valid'   => false,
                    'message' => "This code requires a minimum order of {$minLabel}.",
                ], 422);
            }
        } else {
            $discountUsd = $promo->discount_type === 'fixed'
                ? (float) $promo->discount_value
                : 0.0;
        }

        $convertedDiscount = CurrencyService::convert($discountUsd, 'USD', $currency, $matrix);

        return response()->json([
            'valid'                     => true,
            'code'                      => $promo->code,
            'discount_type'             => $promo->discount_type,
            'discount_value'            => $promo->discount_value,
            'discount_amount'           => $discountUsd,
            'converted_discount_amount' => $convertedDiscount,
            'currency'                  => $currency,
            'message'                   => 'Promo code applied! You save ' . CurrencyService::format($convertedDiscount, $currency) . '.',
        ]);
    }

    // ─── Admin Routes ──────────────────────────────────────────────────────────

    /** GET /api/admin/promo-codes */
    public function index()
    {
        return response()->json(PromoCode::orderBy('created_at', 'desc')->get());
    }

    /** POST /api/admin/promo-codes */
    public function store(Request $request)
    {
        if ($request->has('type') && !$request->has('discount_type')) {
            $request->merge(['discount_type' => $request->type]);
        }
        if ($request->has('value') && !$request->has('discount_value')) {
            $request->merge(['discount_value' => $request->value]);
        }

        $validated = $request->validate([
            'code'           => 'required|string|max:50|unique:promo_codes',
            'discount_type'  => 'required|in:fixed,percentage',
            'discount_value' => 'required|numeric|min:0',
            'min_amount'     => 'nullable|numeric|min:0',
            'max_uses'       => 'nullable|integer|min:1',
            'expires_at'     => 'nullable|date',
            'is_active'      => 'boolean',
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $promo = PromoCode::create($validated);
        return response()->json($promo, 201);
    }

    /** PUT /api/admin/promo-codes/{id} */
    public function update(Request $request, $id)
    {
        $promo = PromoCode::findOrFail($id);

        if ($request->has('type') && !$request->has('discount_type')) {
            $request->merge(['discount_type' => $request->type]);
        }
        if ($request->has('value') && !$request->has('discount_value')) {
            $request->merge(['discount_value' => $request->value]);
        }

        $validated = $request->validate([
            'code'           => 'sometimes|string|max:50|unique:promo_codes,code,' . $promo->id,
            'discount_type'  => 'sometimes|in:fixed,percentage',
            'discount_value' => 'sometimes|numeric|min:0',
            'min_amount'     => 'nullable|numeric|min:0',
            'max_uses'       => 'nullable|integer|min:1',
            'expires_at'     => 'nullable|date',
            'is_active'      => 'boolean',
        ]);

        if (isset($validated['code'])) {
            $validated['code'] = strtoupper($validated['code']);
        }

        $promo->update($validated);
        return response()->json(['message' => 'Promo code updated.', 'promo' => $promo]);
    }

    /** DELETE /api/admin/promo-codes/{id} */
    public function destroy($id)
    {
        PromoCode::findOrFail($id)->delete();
        return response()->json(['message' => 'Promo code deleted.']);
    }
}

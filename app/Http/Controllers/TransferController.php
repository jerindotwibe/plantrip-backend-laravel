<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\Transfer;
use App\Services\CurrencyService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TransferController extends Controller
{
    /**
     * GET /api/transfers
     * List all transfers across countries with optional filters.
     */
    public function index(Request $request)
    {
        $query = Transfer::where('is_active', true)
            ->with(['country:id,name,slug,currency', 'destination:id,name,slug']);

        if ($request->filled('country')) {
            $query->whereHas('country', function ($q) use ($request) {
                $q->where('slug', $request->country)
                  ->orWhere('name', 'like', "%{$request->country}%");
            });
        }

        if ($request->filled('destination_id')) {
            $query->where('destination_id', $request->destination_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('from_location', 'like', "%{$search}%")
                  ->orWhere('to_location', 'like', "%{$search}%");
            });
        }

        $limit = $request->get('limit', null);
        $transfers = $limit ? $query->limit((int) $limit)->get() : $query->get();

        return response()->json($transfers);
    }

    /**
     * GET /api/countries/{slug}/transfers
     * List all transfers for a country.
     */
    public function byCountry($slug)
    {
        $country = Country::where('slug', $slug)->where('is_active', true)->firstOrFail();

        $transfers = Transfer::where('country_id', $country->id)
            ->where('is_active', true)
            ->orderBy('title')
            ->get();

        return response()->json($transfers);
    }

    /**
     * GET /api/transfers/{slug}
     * Return a single transfer's detail.
     */
    public function show($slug)
    {
        $transfer = Transfer::where('slug', $slug)
            ->where('is_active', true)
            ->with(['country:id,name,slug,currency', 'destination:id,name,slug'])
            ->firstOrFail();

        return response()->json($transfer);
    }

    // ─── Admin Routes ──────────────────────────────────────────────────────────

    /** GET /api/admin/transfers */
    public function adminIndex()
    {
        return response()->json(
            Transfer::with(['country:id,name,slug,currency', 'destination:id,name,slug'])->orderBy('title')->get()
        );
    }

    /** POST /api/admin/transfers */
    public function store(Request $request)
    {
        $countryId = $request->filled('country_id') ? (int) $request->input('country_id') : null;
        $request->merge([
            'currency' => CurrencyService::resolveCurrencyForCountryId($countryId, $request->input('currency')),
        ]);

        $validated = $request->validate([
            'country_id'     => 'required|exists:countries,id',
            'destination_id' => 'nullable|exists:destinations,id',
            'slug'           => 'required|string|max:150|unique:transfers',
            'title'          => 'required|string|max:255',
            'from_location'  => 'required|string|max:255',
            'to_location'    => 'required|string|max:255',
            'duration'       => 'nullable|string|max:50',
            'price'          => 'required|numeric|min:0',
            'child_price'    => 'nullable|numeric|min:0',
            'currency'       => ['required', 'string', 'max:10', Rule::in(CurrencyService::CODES)],
            'image'          => 'nullable|string',
            'vehicles'       => 'nullable|array',
            // vehicle_options: [{name, capacity, extra_price}]
            'vehicle_options'            => 'nullable|array',
            'vehicle_options.*.name'     => 'required|string|max:100',
            'vehicle_options.*.capacity' => 'nullable|string|max:50',
            'vehicle_options.*.extra_price' => 'nullable|numeric|min:0',
            // route features list
            'features'       => 'nullable|array',
            'features.*'     => 'string|max:255',
            // custom pickup points list
            'pickup_points'  => 'nullable|array',
            'pickup_points.*'=> 'string|max:255',
            'description'    => 'nullable|string',
            'is_active'      => 'boolean',
            'is_featured'    => 'boolean',
        ]);

        $transfer = Transfer::create($validated);
        return response()->json($transfer, 201);
    }

    /** PUT /api/admin/transfers/{id} */
    public function update(Request $request, $id)
    {
        $transfer = Transfer::findOrFail($id);

        if ($request->has('currency')) {
            $rawCurrency = trim((string) $request->input('currency'));
            if ($rawCurrency === '') {
                $request->merge(['currency' => $transfer->currency ?: 'USD']);
            } else {
                $request->merge(['currency' => strtoupper($rawCurrency)]);
            }
        }

        $validated = $request->validate([
            'country_id'     => 'sometimes|exists:countries,id',
            'destination_id' => 'nullable|exists:destinations,id',
            'slug'           => 'sometimes|string|max:150|unique:transfers,slug,' . $transfer->id,
            'title'          => 'sometimes|string|max:255',
            'from_location'  => 'sometimes|string|max:255',
            'to_location'    => 'sometimes|string|max:255',
            'duration'       => 'nullable|string|max:50',
            'price'          => 'sometimes|numeric|min:0',
            'child_price'    => 'nullable|numeric|min:0',
            'currency'       => ['sometimes', 'string', 'max:10', Rule::in(CurrencyService::CODES)],
            'image'          => 'nullable|string',
            'vehicles'       => 'nullable|array',
            'vehicle_options'            => 'nullable|array',
            'vehicle_options.*.name'     => 'required|string|max:100',
            'vehicle_options.*.capacity' => 'nullable|string|max:50',
            'vehicle_options.*.extra_price' => 'nullable|numeric|min:0',
            'features'       => 'nullable|array',
            'features.*'     => 'string|max:255',
            'pickup_points'  => 'nullable|array',
            'pickup_points.*'=> 'string|max:255',
            'description'    => 'nullable|string',
            'is_active'      => 'boolean',
            'is_featured'    => 'boolean',
        ]);

        $transfer->update($validated);
        return response()->json(['message' => 'Transfer updated.', 'transfer' => $transfer]);
    }

    /** DELETE /api/admin/transfers/{id} */
    public function destroy($id)
    {
        Transfer::findOrFail($id)->delete();
        return response()->json(['message' => 'Transfer deleted.']);
    }
}

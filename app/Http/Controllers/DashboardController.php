<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Country;
use App\Models\DayTour;
use App\Models\Enquiry;
use App\Models\Hotel;
use App\Models\Review;
use App\Models\TourPackage;
use App\Models\User;
use App\Services\CurrencyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    /**
     * GET /api/admin/dashboard/stats
     * Return overview stats and chart data for the admin dashboard.
     */
    public function stats()
    {
        $matrix = CurrencyService::getMatrix();
        $hasUsdCol = Schema::hasColumn('bookings', 'total_amount_usd');
        $bookingCols = $hasUsdCol
            ? ['total_amount', 'total_amount_usd', 'currency']
            : ['total_amount', 'currency'];

        $bookingToUsd = static function ($b) use ($matrix, $hasUsdCol): float {
            if ($hasUsdCol && $b->total_amount_usd !== null) {
                return (float) $b->total_amount_usd;
            }
            return CurrencyService::toUsd((float) $b->total_amount, $b->currency ?? 'USD', $matrix);
        };

        // ── Counts ────────────────────────────────────────────────────────────
        $totalUsers     = User::count();
        $activeBookings = Booking::whereIn('status', ['pending', 'confirmed'])->count();
        $totalRevenue   = Booking::where('payment_status', 'paid')
            ->get($bookingCols)
            ->sum($bookingToUsd);

        // Count all active packages from the tour_packages table
        $activePackages = \App\Models\TourPackage::where('is_active', true)->count()
                        + \App\Models\DayTour::where('is_active', true)->count();

        // ── Revenue Chart (last 7 days, normalized to USD) ─────────────────
        $labels    = [];
        $chartData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date        = now()->subDays($i);
            $labels[]    = $date->format('D');           // Mon, Tue…
            $dayTotal    = Booking::where('payment_status', 'paid')
                ->whereDate('created_at', $date->toDateString())
                ->get($bookingCols)
                ->sum($bookingToUsd);
            $chartData[] = round((float) $dayTotal, 2);
        }

        // ── Recent Activity ────────────────────────────────────────────────
        $recentBookings = Booking::orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(fn($b) => [
                'type'    => 'booking',
                'message' => "New booking #{$b->booking_reference} by {$b->first_name} {$b->last_name} for {$b->destination}",
                'amount'  => $b->total_amount,
                'time'    => $b->created_at?->diffForHumans() ?? '',
            ]);

        $recentEnquiries = Enquiry::orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(fn($e) => [
                'type'    => 'enquiry',
                'message' => "New enquiry from {$e->full_name} for {$e->destination}",
                'time'    => $e->created_at?->diffForHumans() ?? '',
            ]);

        $recentUsers = User::orderBy('created_at', 'desc')
            ->limit(3)
            ->get()
            ->map(fn($u) => [
                'type'    => 'signup',
                'message' => "{$u->name} joined PlantripOnline",
                'time'    => $u->created_at?->diffForHumans() ?? '',
            ]);

        // Merge and sort all activity by recency
        $recentActivity = collect()
            ->merge($recentBookings)
            ->merge($recentEnquiries)
            ->merge($recentUsers)
            ->sortByDesc('time')
            ->values()
            ->take(10);

        // ── Recent Bookings Table for Dashboard ───────────────────────────
        $recentBookingsTable = Booking::orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($b) use ($bookingToUsd) {
                $currency = $b->currency ?: 'USD';
                return [
                    'id'               => $b->id,
                    'reference'        => $b->booking_reference,
                    'customer'         => "{$b->first_name} {$b->last_name}",
                    'email'            => $b->email,
                    'destination'      => $b->destination,
                    'date'             => $b->travel_date ? $b->travel_date->format('Y-m-d') : $b->created_at->format('Y-m-d'),
                    'amount'           => CurrencyService::format((float) $b->total_amount, $currency),
                    'total_amount'     => $b->total_amount,
                    'total_amount_usd' => $bookingToUsd($b),
                    'currency'         => $currency,
                    'status'           => ucfirst($b->status),
                    'payment_status'   => ucfirst($b->payment_status),
                ];
            });

        // ── Pending Enquiries ──────────────────────────────────────────────
        $pendingEnquiries = Enquiry::where('status', 'pending')->count();

        return response()->json([
            'total_users'      => $totalUsers,
            'total_bookings'   => Booking::count(),
            'active_bookings'  => $activeBookings,
            'total_revenue'    => round($totalRevenue, 2),
            'active_packages'  => $activePackages,
            'active_hotels'    => Hotel::where('is_active', true)->count(),
            'active_tours'     => DayTour::where('is_active', true)->count(),
            'pending_enquiries'=> $pendingEnquiries,
            'pending_reviews'  => Review::where('status', 'pending')->count(),
            'revenue_chart'    => [
                'labels' => $labels,
                'data'   => $chartData,
            ],
            'recent_activity'  => $recentActivity,
            'recent_bookings'  => $recentBookingsTable,
            'countries_count'  => Country::where('is_active', true)->count(),
        ]);
    }

    /**
     * GET /api/admin/notifications/count
     * Return pending counts for dashboard notification badge.
     */
    public function notificationsCount()
    {
        return response()->json([
            'pending_bookings'  => Booking::where('status', 'pending')->count(),
            'pending_enquiries' => Enquiry::where('status', 'pending')->count(),
            'pending_reviews'   => Review::where('status', 'pending')->count(),
        ]);
    }

    /**
     * POST /api/admin/upload
     * Store an uploaded file in public storage and return its public URL.
     */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:jpeg,png,jpg,gif,webp,svg,pdf|max:10240',
        ]);

        $path = $request->file('file')->store('uploads', 'public');
        if (!$path || !Storage::disk('public')->exists($path)) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to persist uploaded file to public storage disk.',
            ], 500);
        }
        $url = asset('storage/' . $path);

        return response()->json([
            'success' => true,
            'url'     => $url,
            'path'    => $path,
        ]);
    }

    /**
     * GET /storage/{path}
     * Fallback handler serving files from storage/app/public when symlinks are missing or blocked.
     */
    public function serveStorage(string $path)
    {
        $cleanPath = ltrim(str_replace('\\', '/', $path), '/');
        if ($cleanPath === '' || str_contains($cleanPath, '..')) {
            abort(404);
        }

        // 1. Check the configured public disk first (matches store('uploads', 'public'))
        if (Storage::disk('public')->exists($cleanPath)) {
            $diskPath = Storage::disk('public')->path($cleanPath);
            if (is_file($diskPath)) {
                return response()->file($diskPath, [
                    'Cache-Control' => 'public, max-age=31536000',
                ]);
            }
        }

        // 2. Fallback to storage_path('app/public')
        $baseDir = realpath(storage_path('app/public'));
        $fullPath = $baseDir ? realpath($baseDir . DIRECTORY_SEPARATOR . $cleanPath) : false;

        if (!$baseDir || !$fullPath || !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
            abort(404);
        }

        return response()->file($fullPath, [
            'Cache-Control' => 'public, max-age=31536000',
        ]);
    }
}

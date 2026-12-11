<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/create-admin', function () {
    $user = \App\Models\User::firstOrCreate(
        ['email' => 'admin@plantriponline.com'],
        [
            'name'     => 'Admin',
            'country'  => 'India',
            'phone'    => '0000000000',
            'password' => \Illuminate\Support\Facades\Hash::make('plantrip@123'),
        ]
    );

    return response()->json([
        'status'  => $user->wasRecentlyCreated ? 'created' : 'already_exists',
        'message' => $user->wasRecentlyCreated ? 'Admin user created!' : 'Admin already exists.',
        'email'   => $user->email,
    ]);
});


// Fallback file serving for public storage uploads (works even without symlink on shared hosting)
Route::get('/storage/{path}', [DashboardController::class, 'serveStorage'])
    ->where('path', '.*');

Route::get('/storage-link', function () {
    $targetFolder = storage_path('app/public');
    $linkFolder = public_path('storage');

    if (file_exists($linkFolder) || is_link($linkFolder)) {
        return response()->json([
            'status'  => 'already_exists',
            'message' => 'Storage link already exists.',
            'target'  => $targetFolder,
            'link'    => $linkFolder,
        ]);
    }

    try {
        \Illuminate\Support\Facades\Artisan::call('storage:link');
        return response()->json([
            'status'  => 'success',
            'message' => 'Storage link created successfully.',
            'target'  => $targetFolder,
            'link'    => $linkFolder,
            'output'  => \Illuminate\Support\Facades\Artisan::output(),
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status'  => 'error',
            'message' => 'Failed to create storage link (fallback /storage/{path} route remains active).',
            'error'   => $e->getMessage(),
        ], 500);
    }
});

Route::get('/migrate', function () {
    try {
        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        return response()->json([
            'status' => 'success',
            'message' => 'Migration ran successfully',
            'output' => \Illuminate\Support\Facades\Artisan::output()
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Migration failed',
            'error' => $e->getMessage()
        ]);
    }
});

Route::get('/db-seed', function () {
    try {
        \Illuminate\Support\Facades\Artisan::call('db:seed', ['--force' => true]);
        return response()->json([
            'status' => 'success',
            'message' => 'All database seeds ran successfully',
            'output' => \Illuminate\Support\Facades\Artisan::output()
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Seeding failed',
            'error' => $e->getMessage()
        ]);
    }
});

// ─────────────────────────────────────────────
// Auto-deploy webhook — called by GitHub on push
// POST /deploy?token=YOUR_SECRET_TOKEN
// ─────────────────────────────────────────────
Route::post('/deploy', function (\Illuminate\Http\Request $request) {

    // 1. Simple token auth (set DEPLOY_SECRET in your .env)
    $secret = env('DEPLOY_SECRET', 'change-me-please');
    if ($request->query('token') !== $secret) {
        return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
    }

    $basePath = base_path();
    $output = [];

    // 2. Pull latest code
    $output['git_pull'] = shell_exec("cd \"{$basePath}\" && git pull origin HEAD 2>&1");

    // 3. Install / update composer dependencies (no dev on production)
    $output['composer'] = shell_exec("cd \"{$basePath}\" && composer install --no-dev --optimize-autoloader 2>&1");

    // 4. Run migrations & ensure storage symlink exists
    \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
    $output['migrate'] = \Illuminate\Support\Facades\Artisan::output();

    if (!file_exists(public_path('storage')) && !is_link(public_path('storage'))) {
        try {
            \Illuminate\Support\Facades\Artisan::call('storage:link');
            $output['storage_link'] = \Illuminate\Support\Facades\Artisan::output();
        } catch (\Throwable $e) {
            $output['storage_link'] = 'skipped: ' . $e->getMessage();
        }
    }

    // 5. Clear & re-cache config/routes/views
    \Illuminate\Support\Facades\Artisan::call('optimize:clear');
    $output['cache_clear'] = \Illuminate\Support\Facades\Artisan::output();

    \Illuminate\Support\Facades\Artisan::call('config:cache');
    \Illuminate\Support\Facades\Artisan::call('route:cache');
    \Illuminate\Support\Facades\Artisan::call('view:cache');
    $output['cache'] = 'config + route + view cached';

    return response()->json([
        'status' => 'success',
        'message' => 'Deployment completed!',
        'timestamp' => now()->toDateTimeString(),
        'output' => $output,
    ]);
});

Route::get('/git', function () {
    try {
        $basePath = base_path();

        $status = shell_exec("cd \"{$basePath}\" && git status 2>&1");
        $branch = shell_exec("cd \"{$basePath}\" && git rev-parse --abbrev-ref HEAD 2>&1");
        $log = shell_exec("cd \"{$basePath}\" && git log --oneline -10 2>&1");
        $remote = shell_exec("cd \"{$basePath}\" && git remote -v 2>&1");

        return response()->json([
            'status' => 'success',
            'branch' => trim($branch ?? 'unknown'),
            'git_status' => $status,
            'recent_commits' => $log,
            'remotes' => $remote,
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Failed to get git info',
            'error' => $e->getMessage()
        ]);
    }
});

Route::get('/clear-cache', function () {
    try {
        \Illuminate\Support\Facades\Artisan::call('optimize:clear');
        return response()->json([
            'status' => 'success',
            'message' => 'Cache cleared successfully!',
            'output' => \Illuminate\Support\Facades\Artisan::output()
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Cache clearing failed',
            'error' => $e->getMessage()
        ]);
    }
});

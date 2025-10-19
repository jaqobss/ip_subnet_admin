<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\IpAddressController;
use App\Http\Controllers\SubnetController;
use App\Http\Controllers\DashboardController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Apply rate limiting to all API routes
Route::middleware(['api', 'throttle:api'])->group(function () {
    
    // IP Address API endpoints
    Route::prefix('ip-addresses')->group(function () {
        Route::get('/', [IpAddressController::class, 'index'])->name('api.ip-addresses.index');
        Route::get('/search', [IpAddressController::class, 'search'])->name('api.ip-addresses.search');
        Route::get('/{ipAddress}', [IpAddressController::class, 'show'])->name('api.ip-addresses.show');
        Route::get('/{ipAddress}/json', [IpAddressController::class, 'json'])->name('api.ip-addresses.json');
        Route::get('/{ipAddress}/history', [IpAddressController::class, 'history'])->name('api.ip-addresses.history');
        Route::patch('/{ipAddress}/monitoring', [IpAddressController::class, 'updateMonitoring'])->name('api.ip-addresses.update-monitoring');
        Route::patch('/bulk-monitoring', [IpAddressController::class, 'bulkUpdateMonitoring'])->name('api.ip-addresses.bulk-update-monitoring');
    });

    // Subnet API endpoints
    Route::prefix('subnets')->group(function () {
        Route::get('/', [SubnetController::class, 'index'])->name('api.subnets.index');
        Route::get('/{subnet}', [SubnetController::class, 'show'])->name('api.subnets.show');
        Route::post('/', [SubnetController::class, 'store'])->name('api.subnets.store');
        Route::put('/{subnet}', [SubnetController::class, 'update'])->name('api.subnets.update');
        Route::delete('/{subnet}', [SubnetController::class, 'destroy'])->name('api.subnets.destroy');
        Route::post('/{subnet}/regenerate-ips', [SubnetController::class, 'regenerateIps'])->name('api.subnets.regenerate-ips');
    });

    // Dashboard API endpoints
    Route::prefix('dashboard')->group(function () {
        Route::get('/stats', [DashboardController::class, 'stats'])->name('api.dashboard.stats');
        Route::get('/chart-data', [DashboardController::class, 'chartData'])->name('api.dashboard.chart-data');
        Route::get('/performance-metrics', [DashboardController::class, 'performanceMetrics'])->name('api.dashboard.performance-metrics');
        Route::post('/clear-cache', [DashboardController::class, 'clearCache'])->name('api.dashboard.clear-cache');
    });

    // System health endpoint
    Route::get('/health', function () {
        return response()->json([
            'status' => 'healthy',
            'timestamp' => now()->toISOString(),
            'version' => config('app.version', '1.0.0'),
        ]);
    })->name('api.health');
});

// Public endpoints (no authentication required)
Route::middleware(['throttle:60,1'])->group(function () {
    // Basic system status
    Route::get('/status', function () {
        return response()->json([
            'status' => 'online',
            'timestamp' => now()->toISOString(),
        ]);
    })->name('api.status');
});
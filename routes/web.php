<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SubnetController;
use App\Http\Controllers\IpAddressController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Dashboard
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('dashboard.stats');
Route::get('/dashboard/chart-data', [DashboardController::class, 'chartData'])->name('dashboard.chart-data');
Route::get('/dashboard/performance-metrics', [DashboardController::class, 'performanceMetrics'])->name('dashboard.performance-metrics');
Route::post('/dashboard/clear-cache', [DashboardController::class, 'clearCache'])->name('dashboard.clear-cache');

// Subnets
Route::resource('subnets', SubnetController::class);
Route::post('/subnets/{subnet}/regenerate-ips', [SubnetController::class, 'regenerateIps'])->name('subnets.regenerate-ips');

// IP Addresses
Route::resource('ip-addresses', IpAddressController::class)->only(['index', 'show']);
Route::get('/ip-addresses/{ipAddress}/history', [IpAddressController::class, 'history'])->name('ip-addresses.history');
Route::get('/ip-addresses/{ipAddress}/json', [IpAddressController::class, 'json'])->name('ip-addresses.json');
Route::patch('/ip-addresses/{ipAddress}/monitoring', [IpAddressController::class, 'updateMonitoring'])->name('ip-addresses.update-monitoring');
Route::patch('/ip-addresses/bulk-monitoring', [IpAddressController::class, 'bulkUpdateMonitoring'])->name('ip-addresses.bulk-update-monitoring');
Route::get('/api/ip-addresses/search', [IpAddressController::class, 'search'])->name('ip-addresses.search');

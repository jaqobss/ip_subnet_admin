<?php

namespace App\Console\Commands;

use App\Services\CacheService;
use App\Services\IpAddressService;
use App\Services\SubnetService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CacheWarmupCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'cache:warmup 
                            {--force : Force cache refresh even if cache exists}
                            {--stats-only : Only warm up statistics caches}';

    /**
     * The console command description.
     */
    protected $description = 'Warm up application caches for better performance';

    /**
     * Execute the console command.
     */
    public function handle(
        CacheService $cacheService,
        IpAddressService $ipAddressService,
        SubnetService $subnetService
    ): int {
        $this->info('Starting cache warmup...');
        
        $force = $this->option('force');
        $statsOnly = $this->option('stats-only');
        
        try {
            // Clear existing caches if force option is used
            if ($force) {
                $this->info('Clearing existing caches...');
                $cacheService->clearSearchCaches();
                $cacheService->clearDashboardCaches();
            }

            // Warm up dashboard statistics
            $this->info('Warming up dashboard statistics...');
            $dashboardStats = $ipAddressService->getDashboardStats();
            $cacheService->cacheDashboardStats($dashboardStats);
            $this->line('✓ Dashboard stats cached');

            // Warm up country list
            $this->info('Warming up country list...');
            $countries = $subnetService->getAvailableCountries()->toArray();
            $cacheService->cacheCountryList($countries);
            $this->line('✓ Country list cached');

            if (!$statsOnly) {
                // Warm up subnet statistics for active subnets
                $this->info('Warming up subnet statistics...');
                $activeSubnets = \App\Models\Subnet::active()->limit(50)->get();
                
                $bar = $this->output->createProgressBar($activeSubnets->count());
                $bar->start();

                foreach ($activeSubnets as $subnet) {
                    $stats = $subnetService->getSubnetStatistics($subnet);
                    $cacheService->cacheSubnetStats($subnet->id, $stats);
                    
                    $performanceMetrics = $subnetService->getPerformanceMetrics($subnet);
                    $cacheService->cachePerformanceMetrics($subnet->id, $performanceMetrics);
                    
                    $bar->advance();
                }
                
                $bar->finish();
                $this->newLine();
                $this->line('✓ Subnet statistics cached');

                // Warm up IP details for recently active IPs
                $this->info('Warming up IP address details...');
                $recentIps = \App\Models\IpAddress::monitored()
                    ->whereNotNull('last_updated')
                    ->orderBy('last_updated', 'desc')
                    ->limit(100)
                    ->get();

                $bar = $this->output->createProgressBar($recentIps->count());
                $bar->start();

                foreach ($recentIps as $ip) {
                    $details = $ipAddressService->getIpDetails($ip);
                    $cacheService->cacheIpDetails($ip->id, $details);
                    $bar->advance();
                }

                $bar->finish();
                $this->newLine();
                $this->line('✓ IP address details cached');
            }

            $this->info('Cache warmup completed successfully!');
            
            // Display cache statistics
            $this->displayCacheStats($cacheService);
            
            return Command::SUCCESS;
            
        } catch (\Exception $e) {
            $this->error('Cache warmup failed: ' . $e->getMessage());
            Log::error('Cache warmup failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return Command::FAILURE;
        }
    }

    /**
     * Display cache statistics
     */
    private function displayCacheStats(CacheService $cacheService): void
    {
        $this->newLine();
        $this->info('Cache Statistics:');
        
        $stats = $cacheService->getCacheStats();
        
        $this->table(
            ['Setting', 'Value'],
            [
                ['Cache Driver', $stats['driver']],
                ['Cache Enabled', $stats['enabled'] ? 'Yes' : 'No'],
                ['Default TTL', $stats['default_ttl'] . ' seconds'],
                ['Stats TTL', $stats['stats_ttl'] . ' seconds'],
                ['Search TTL', $stats['search_ttl'] . ' seconds'],
            ]
        );
    }
}

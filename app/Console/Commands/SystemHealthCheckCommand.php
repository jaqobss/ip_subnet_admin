<?php

namespace App\Console\Commands;

use App\Models\Subnet;
use App\Models\IpAddress;
use App\Models\Geolocation;
use App\Models\IpData;
use App\Models\Blacklist;
use App\Services\CacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class SystemHealthCheckCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'system:health-check 
                            {--detailed : Show detailed health information}
                            {--json : Output results in JSON format}';

    /**
     * The console command description.
     */
    protected $description = 'Check system health and performance metrics';

    /**
     * Execute the console command.
     */
    public function handle(CacheService $cacheService): int
    {
        $detailed = $this->option('detailed');
        $json = $this->option('json');
        
        $healthData = $this->performHealthCheck($cacheService);
        
        if ($json) {
            $this->line(json_encode($healthData, JSON_PRETTY_PRINT));
            return Command::SUCCESS;
        }
        
        $this->displayHealthReport($healthData, $detailed);
        
        // Return appropriate exit code based on health status
        return $healthData['overall_health']['status'] === 'healthy' ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Perform comprehensive health check
     */
    private function performHealthCheck(CacheService $cacheService): array
    {
        $startTime = microtime(true);
        
        $health = [
            'timestamp' => now()->toISOString(),
            'overall_health' => ['status' => 'healthy', 'score' => 100, 'issues' => []],
            'database' => $this->checkDatabaseHealth(),
            'cache' => $this->checkCacheHealth($cacheService),
            'data_quality' => $this->checkDataQuality(),
            'performance' => $this->checkPerformance(),
            'storage' => $this->checkStorageHealth(),
            'execution_time' => 0,
        ];
        
        // Calculate overall health score
        $scores = [
            $health['database']['score'],
            $health['cache']['score'],
            $health['data_quality']['score'],
            $health['performance']['score'],
            $health['storage']['score'],
        ];
        
        $overallScore = array_sum($scores) / count($scores);
        $health['overall_health']['score'] = round($overallScore, 1);
        
        // Determine overall status
        if ($overallScore >= 90) {
            $health['overall_health']['status'] = 'healthy';
        } elseif ($overallScore >= 70) {
            $health['overall_health']['status'] = 'warning';
        } else {
            $health['overall_health']['status'] = 'critical';
        }
        
        // Collect all issues
        foreach (['database', 'cache', 'data_quality', 'performance', 'storage'] as $component) {
            if (!empty($health[$component]['issues'])) {
                $health['overall_health']['issues'] = array_merge(
                    $health['overall_health']['issues'],
                    $health[$component]['issues']
                );
            }
        }
        
        $health['execution_time'] = round((microtime(true) - $startTime) * 1000, 2);
        
        return $health;
    }

    /**
     * Check database health
     */
    private function checkDatabaseHealth(): array
    {
        $health = ['status' => 'healthy', 'score' => 100, 'issues' => [], 'metrics' => []];
        
        try {
            // Test database connection
            $connectionTime = microtime(true);
            DB::connection()->getPdo();
            $health['metrics']['connection_time'] = round((microtime(true) - $connectionTime) * 1000, 2);
            
            // Check table counts
            $health['metrics']['subnets'] = Subnet::count();
            $health['metrics']['ip_addresses'] = IpAddress::count();
            $health['metrics']['geolocation_records'] = Geolocation::count();
            $health['metrics']['ip_data_records'] = IpData::count();
            $health['metrics']['blacklist_records'] = Blacklist::count();
            
            // Check for orphaned records
            $orphanedIps = IpAddress::whereDoesntHave('subnet')->count();
            if ($orphanedIps > 0) {
                $health['issues'][] = "Found {$orphanedIps} orphaned IP addresses";
                $health['score'] -= 10;
            }
            
            // Check database size
            $dbSize = DB::select("SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb FROM information_schema.tables WHERE table_schema = DATABASE()")[0]->size_mb ?? 0;
            $health['metrics']['database_size_mb'] = $dbSize;
            
            if ($dbSize > 10000) { // 10GB
                $health['issues'][] = "Database size is large ({$dbSize}MB) - consider archiving old data";
                $health['score'] -= 5;
            }
            
        } catch (\Exception $e) {
            $health['status'] = 'critical';
            $health['score'] = 0;
            $health['issues'][] = 'Database connection failed: ' . $e->getMessage();
        }
        
        return $health;
    }

    /**
     * Check cache health
     */
    private function checkCacheHealth(CacheService $cacheService): array
    {
        $health = ['status' => 'healthy', 'score' => 100, 'issues' => [], 'metrics' => []];
        
        try {
            // Test cache write/read
            $testKey = 'health_check_' . time();
            $testValue = 'test_value';
            
            $writeTime = microtime(true);
            Cache::put($testKey, $testValue, 60);
            $health['metrics']['cache_write_time'] = round((microtime(true) - $writeTime) * 1000, 2);
            
            $readTime = microtime(true);
            $cachedValue = Cache::get($testKey);
            $health['metrics']['cache_read_time'] = round((microtime(true) - $readTime) * 1000, 2);
            
            Cache::forget($testKey);
            
            if ($cachedValue !== $testValue) {
                $health['issues'][] = 'Cache read/write test failed';
                $health['score'] -= 20;
            }
            
            // Get cache statistics
            $cacheStats = $cacheService->getCacheStats();
            $health['metrics']['cache_driver'] = $cacheStats['driver'];
            $health['metrics']['cache_enabled'] = $cacheStats['enabled'];
            
            if (!$cacheStats['enabled']) {
                $health['issues'][] = 'Cache is disabled - performance may be impacted';
                $health['score'] -= 15;
            }
            
        } catch (\Exception $e) {
            $health['status'] = 'warning';
            $health['score'] = 50;
            $health['issues'][] = 'Cache test failed: ' . $e->getMessage();
        }
        
        return $health;
    }

    /**
     * Check data quality
     */
    private function checkDataQuality(): array
    {
        $health = ['status' => 'healthy', 'score' => 100, 'issues' => [], 'metrics' => []];
        
        $totalIps = IpAddress::monitored()->count();
        
        if ($totalIps === 0) {
            $health['issues'][] = 'No monitored IP addresses found';
            $health['score'] = 50;
            return $health;
        }
        
        // Check data completeness
        $withGeolocation = IpAddress::monitored()->whereHas('geolocation')->count();
        $withIpData = IpAddress::monitored()->whereHas('ipData')->count();
        $withBlacklistCheck = IpAddress::monitored()->whereHas('blacklist')->count();
        
        $health['metrics']['geolocation_coverage'] = round(($withGeolocation / $totalIps) * 100, 1);
        $health['metrics']['ip_data_coverage'] = round(($withIpData / $totalIps) * 100, 1);
        $health['metrics']['blacklist_coverage'] = round(($withBlacklistCheck / $totalIps) * 100, 1);
        
        // Check for stale data
        $staleIps = IpAddress::staleData(7)->count();
        $health['metrics']['stale_data_percentage'] = round(($staleIps / $totalIps) * 100, 1);
        
        if ($health['metrics']['stale_data_percentage'] > 30) {
            $health['issues'][] = "High percentage of stale data ({$health['metrics']['stale_data_percentage']}%)";
            $health['score'] -= 20;
        }
        
        // Check coverage thresholds
        if ($health['metrics']['geolocation_coverage'] < 80) {
            $health['issues'][] = "Low geolocation coverage ({$health['metrics']['geolocation_coverage']}%)";
            $health['score'] -= 10;
        }
        
        if ($health['metrics']['ip_data_coverage'] < 70) {
            $health['issues'][] = "Low IP data coverage ({$health['metrics']['ip_data_coverage']}%)";
            $health['score'] -= 10;
        }
        
        return $health;
    }

    /**
     * Check performance metrics
     */
    private function checkPerformance(): array
    {
        $health = ['status' => 'healthy', 'score' => 100, 'issues' => [], 'metrics' => []];
        
        // Test query performance
        $queryTime = microtime(true);
        IpAddress::with('subnet')->limit(100)->get();
        $health['metrics']['query_time_ms'] = round((microtime(true) - $queryTime) * 1000, 2);
        
        if ($health['metrics']['query_time_ms'] > 1000) {
            $health['issues'][] = "Slow query performance ({$health['metrics']['query_time_ms']}ms)";
            $health['score'] -= 15;
        }
        
        // Check recent processing activity
        $recentGeolocation = Geolocation::where('created_at', '>=', Carbon::now()->subDay())->count();
        $recentIpData = IpData::where('created_at', '>=', Carbon::now()->subDay())->count();
        $recentBlacklist = Blacklist::where('last_checked_at', '>=', Carbon::now()->subDay())->count();
        
        $health['metrics']['recent_geolocation_updates'] = $recentGeolocation;
        $health['metrics']['recent_ip_data_updates'] = $recentIpData;
        $health['metrics']['recent_blacklist_checks'] = $recentBlacklist;
        
        $totalRecentActivity = $recentGeolocation + $recentIpData + $recentBlacklist;
        if ($totalRecentActivity === 0) {
            $health['issues'][] = 'No recent data processing activity detected';
            $health['score'] -= 25;
        }
        
        return $health;
    }

    /**
     * Check storage health
     */
    private function checkStorageHealth(): array
    {
        $health = ['status' => 'healthy', 'score' => 100, 'issues' => [], 'metrics' => []];
        
        try {
            // Check disk space
            $storagePath = storage_path();
            $freeBytes = disk_free_space($storagePath);
            $totalBytes = disk_total_space($storagePath);
            
            $freeGB = round($freeBytes / 1024 / 1024 / 1024, 2);
            $totalGB = round($totalBytes / 1024 / 1024 / 1024, 2);
            $usedPercentage = round((($totalBytes - $freeBytes) / $totalBytes) * 100, 1);
            
            $health['metrics']['free_space_gb'] = $freeGB;
            $health['metrics']['total_space_gb'] = $totalGB;
            $health['metrics']['used_percentage'] = $usedPercentage;
            
            if ($usedPercentage > 90) {
                $health['issues'][] = "Low disk space ({$usedPercentage}% used)";
                $health['score'] -= 20;
            } elseif ($usedPercentage > 80) {
                $health['issues'][] = "Disk space getting low ({$usedPercentage}% used)";
                $health['score'] -= 10;
            }
            
            // Check log file sizes
            $logPath = storage_path('logs/laravel.log');
            if (file_exists($logPath)) {
                $logSize = round(filesize($logPath) / 1024 / 1024, 2);
                $health['metrics']['log_file_size_mb'] = $logSize;
                
                if ($logSize > 100) {
                    $health['issues'][] = "Large log file ({$logSize}MB) - consider log rotation";
                    $health['score'] -= 5;
                }
            }
            
        } catch (\Exception $e) {
            $health['issues'][] = 'Storage check failed: ' . $e->getMessage();
            $health['score'] -= 10;
        }
        
        return $health;
    }

    /**
     * Display health report
     */
    private function displayHealthReport(array $health, bool $detailed): void
    {
        // Overall health status
        $statusColor = match($health['overall_health']['status']) {
            'healthy' => 'info',
            'warning' => 'comment',
            'critical' => 'error',
            default => 'line'
        };
        
        $this->newLine();
        $this->{$statusColor}('=== SYSTEM HEALTH REPORT ===');
        $this->newLine();
        
        $this->line("Overall Status: <{$statusColor}>{$health['overall_health']['status']}</{$statusColor}>");
        $this->line("Health Score: {$health['overall_health']['score']}/100");
        $this->line("Check completed in: {$health['execution_time']}ms");
        $this->newLine();
        
        // Component status summary
        $this->info('Component Status:');
        foreach (['database', 'cache', 'data_quality', 'performance', 'storage'] as $component) {
            $score = $health[$component]['score'];
            $status = $score >= 90 ? '✓' : ($score >= 70 ? '⚠' : '✗');
            $this->line("  {$status} " . ucfirst(str_replace('_', ' ', $component)) . ": {$score}/100");
        }
        
        // Issues
        if (!empty($health['overall_health']['issues'])) {
            $this->newLine();
            $this->error('Issues Found:');
            foreach ($health['overall_health']['issues'] as $issue) {
                $this->line("  • {$issue}");
            }
        }
        
        // Detailed metrics
        if ($detailed) {
            $this->newLine();
            $this->info('Detailed Metrics:');
            
            foreach (['database', 'cache', 'data_quality', 'performance', 'storage'] as $component) {
                if (!empty($health[$component]['metrics'])) {
                    $this->line("\n" . ucfirst(str_replace('_', ' ', $component)) . ":");
                    foreach ($health[$component]['metrics'] as $key => $value) {
                        $this->line("  " . str_replace('_', ' ', $key) . ": {$value}");
                    }
                }
            }
        }
        
        $this->newLine();
    }
}

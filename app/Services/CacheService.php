<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class CacheService
{
    private const DEFAULT_TTL = 3600; // 1 hour
    private const STATS_TTL = 300; // 5 minutes
    private const SEARCH_TTL = 600; // 10 minutes
    
    /**
     * Cache subnet statistics
     */
    public function cacheSubnetStats(int $subnetId, array $stats): void
    {
        $key = "subnet_stats_{$subnetId}";
        Cache::put($key, $stats, self::STATS_TTL);
    }

    /**
     * Get cached subnet statistics
     */
    public function getSubnetStats(int $subnetId): ?array
    {
        $key = "subnet_stats_{$subnetId}";
        return Cache::get($key);
    }

    /**
     * Cache IP address details
     */
    public function cacheIpDetails(int $ipId, array $details): void
    {
        $key = "ip_details_{$ipId}";
        Cache::put($key, $details, self::DEFAULT_TTL);
    }

    /**
     * Get cached IP address details
     */
    public function getIpDetails(int $ipId): ?array
    {
        $key = "ip_details_{$ipId}";
        return Cache::get($key);
    }

    /**
     * Cache dashboard statistics
     */
    public function cacheDashboardStats(array $stats): void
    {
        Cache::put('dashboard_stats', $stats, self::STATS_TTL);
    }

    /**
     * Get cached dashboard statistics
     */
    public function getDashboardStats(): ?array
    {
        return Cache::get('dashboard_stats');
    }

    /**
     * Cache search results
     */
    public function cacheSearchResults(string $searchKey, array $results): void
    {
        $key = "search_" . md5($searchKey);
        Cache::put($key, $results, self::SEARCH_TTL);
    }

    /**
     * Get cached search results
     */
    public function getSearchResults(string $searchKey): ?array
    {
        $key = "search_" . md5($searchKey);
        return Cache::get($key);
    }

    /**
     * Cache subnet list with filters
     */
    public function cacheSubnetList(string $filterKey, $subnets): void
    {
        $key = "subnet_list_" . md5($filterKey);
        Cache::put($key, $subnets, self::SEARCH_TTL);
    }

    /**
     * Get cached subnet list
     */
    public function getSubnetList(string $filterKey)
    {
        $key = "subnet_list_" . md5($filterKey);
        return Cache::get($key);
    }

    /**
     * Cache IP address list with filters
     */
    public function cacheIpList(string $filterKey, $ips): void
    {
        $key = "ip_list_" . md5($filterKey);
        Cache::put($key, $ips, self::SEARCH_TTL);
    }

    /**
     * Get cached IP address list
     */
    public function getIpList(string $filterKey)
    {
        $key = "ip_list_" . md5($filterKey);
        return Cache::get($key);
    }

    /**
     * Cache provider data for IP
     */
    public function cacheProviderData(int $ipId, string $provider, string $type, array $data): void
    {
        $key = "provider_data_{$ipId}_{$provider}_{$type}";
        Cache::put($key, $data, self::DEFAULT_TTL);
    }

    /**
     * Get cached provider data
     */
    public function getProviderData(int $ipId, string $provider, string $type): ?array
    {
        $key = "provider_data_{$ipId}_{$provider}_{$type}";
        return Cache::get($key);
    }

    /**
     * Cache risk assessment for IP
     */
    public function cacheRiskAssessment(int $ipId, array $assessment): void
    {
        $key = "risk_assessment_{$ipId}";
        Cache::put($key, $assessment, self::DEFAULT_TTL);
    }

    /**
     * Get cached risk assessment
     */
    public function getRiskAssessment(int $ipId): ?array
    {
        $key = "risk_assessment_{$ipId}";
        return Cache::get($key);
    }

    /**
     * Cache blacklist status for IP
     */
    public function cacheBlacklistStatus(int $ipId, array $status): void
    {
        $key = "blacklist_status_{$ipId}";
        Cache::put($key, $status, self::STATS_TTL);
    }

    /**
     * Get cached blacklist status
     */
    public function getBlacklistStatus(int $ipId): ?array
    {
        $key = "blacklist_status_{$ipId}";
        return Cache::get($key);
    }

    /**
     * Cache geolocation data for IP
     */
    public function cacheGeolocation(int $ipId, array $geolocation): void
    {
        $key = "geolocation_{$ipId}";
        Cache::put($key, $geolocation, self::DEFAULT_TTL);
    }

    /**
     * Get cached geolocation data
     */
    public function getGeolocation(int $ipId): ?array
    {
        $key = "geolocation_{$ipId}";
        return Cache::get($key);
    }

    /**
     * Cache country list for filters
     */
    public function cacheCountryList(array $countries): void
    {
        Cache::put('country_list', $countries, self::DEFAULT_TTL * 24); // 24 hours
    }

    /**
     * Get cached country list
     */
    public function getCountryList(): ?array
    {
        return Cache::get('country_list');
    }

    /**
     * Cache subnet performance metrics
     */
    public function cachePerformanceMetrics(int $subnetId, array $metrics): void
    {
        $key = "performance_metrics_{$subnetId}";
        Cache::put($key, $metrics, self::STATS_TTL);
    }

    /**
     * Get cached performance metrics
     */
    public function getPerformanceMetrics(int $subnetId): ?array
    {
        $key = "performance_metrics_{$subnetId}";
        return Cache::get($key);
    }

    /**
     * Invalidate all caches for a specific subnet
     */
    public function invalidateSubnetCaches(int $subnetId): void
    {
        $patterns = [
            "subnet_stats_{$subnetId}",
            "performance_metrics_{$subnetId}",
        ];

        foreach ($patterns as $pattern) {
            Cache::forget($pattern);
        }

        // Also clear related search caches
        $this->clearSearchCaches();
        
        Log::info("Invalidated caches for subnet {$subnetId}");
    }

    /**
     * Invalidate all caches for a specific IP address
     */
    public function invalidateIpCaches(int $ipId): void
    {
        $patterns = [
            "ip_details_{$ipId}",
            "risk_assessment_{$ipId}",
            "blacklist_status_{$ipId}",
            "geolocation_{$ipId}",
        ];

        foreach ($patterns as $pattern) {
            Cache::forget($pattern);
        }

        // Clear provider data caches
        $providers = ['db-ip', 'ip-api', 'maxmind'];
        $types = ['geolocation', 'data'];
        
        foreach ($providers as $provider) {
            foreach ($types as $type) {
                Cache::forget("provider_data_{$ipId}_{$provider}_{$type}");
            }
        }

        // Also clear related search caches
        $this->clearSearchCaches();
        
        Log::info("Invalidated caches for IP {$ipId}");
    }

    /**
     * Clear all search and list caches
     */
    public function clearSearchCaches(): void
    {
        // Get all cache keys and clear search/list related ones
        Cache::flush(); // For simplicity, flush all caches
        
        Log::info("Cleared search and list caches");
    }

    /**
     * Clear dashboard caches
     */
    public function clearDashboardCaches(): void
    {
        Cache::forget('dashboard_stats');
        
        Log::info("Cleared dashboard caches");
    }

    /**
     * Warm up cache for frequently accessed data
     */
    public function warmupCache(): void
    {
        try {
            // Cache country list
            $subnetService = app(SubnetService::class);
            $countries = $subnetService->getAvailableCountries()->toArray();
            $this->cacheCountryList($countries);

            // Cache dashboard stats
            $ipService = app(IpAddressService::class);
            $dashboardStats = $ipService->getDashboardStats();
            $this->cacheDashboardStats($dashboardStats);

            Log::info("Cache warmup completed successfully");
        } catch (\Exception $e) {
            Log::error("Cache warmup failed: " . $e->getMessage());
        }
    }

    /**
     * Get cache statistics
     */
    public function getCacheStats(): array
    {
        // Note: This is a simplified version. In production, you might want to use
        // more sophisticated cache analytics depending on your cache driver
        return [
            'enabled' => config('cache.default') !== 'array',
            'driver' => config('cache.default'),
            'default_ttl' => self::DEFAULT_TTL,
            'stats_ttl' => self::STATS_TTL,
            'search_ttl' => self::SEARCH_TTL,
        ];
    }

    /**
     * Generate cache key for complex queries
     */
    public function generateCacheKey(string $prefix, array $params): string
    {
        ksort($params); // Ensure consistent ordering
        $paramString = http_build_query($params);
        return $prefix . '_' . md5($paramString);
    }

    /**
     * Cache with tags (if supported by cache driver)
     */
    public function cacheWithTags(array $tags, string $key, $value, int $ttl = null): void
    {
        $ttl = $ttl ?? self::DEFAULT_TTL;
        
        try {
            Cache::tags($tags)->put($key, $value, $ttl);
        } catch (\Exception $e) {
            // Fallback to regular cache if tags not supported
            Cache::put($key, $value, $ttl);
        }
    }

    /**
     * Clear cache by tags (if supported)
     */
    public function clearCacheByTags(array $tags): void
    {
        try {
            Cache::tags($tags)->flush();
            Log::info("Cleared cache for tags: " . implode(', ', $tags));
        } catch (\Exception $e) {
            Log::warning("Tag-based cache clearing not supported, falling back to full flush");
            $this->clearSearchCaches();
        }
    }

    /**
     * Remember callback result with caching
     */
    public function remember(string $key, callable $callback, int $ttl = null)
    {
        $ttl = $ttl ?? self::DEFAULT_TTL;
        
        return Cache::remember($key, $ttl, $callback);
    }

    /**
     * Remember forever (until manually cleared)
     */
    public function rememberForever(string $key, callable $callback)
    {
        return Cache::rememberForever($key, $callback);
    }
}

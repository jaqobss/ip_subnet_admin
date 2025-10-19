<?php

namespace App\Http\Controllers;

use App\Models\Subnet;
use App\Models\IpAddress;
use App\Models\Geolocation;
use App\Models\IpData;
use App\Models\Blacklist;
use App\Services\IpAddressService;
use App\Services\SubnetService;
use App\Services\CacheService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function __construct(
        private IpAddressService $ipAddressService,
        private SubnetService $subnetService,
        private CacheService $cacheService
    ) {}

    /**
     * Display the admin dashboard with overview statistics
     */
    public function index(): View
    {
        try {
            // Try to get cached dashboard stats
            $dashboardStats = $this->cacheService->getDashboardStats();
            
            if (!$dashboardStats) {
                $dashboardStats = $this->generateDashboardStats();
                $this->cacheService->cacheDashboardStats($dashboardStats);
            }

            return view('dashboard', $dashboardStats);
            
        } catch (\Exception $e) {
            Log::error('Error loading dashboard: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            
            // Return basic dashboard with error message
            return view('dashboard')
                ->with('error', 'Unable to load dashboard statistics. Please try again later.')
                ->with($this->getBasicStats());
        }
    }

    /**
     * Generate comprehensive dashboard statistics
     */
    private function generateDashboardStats(): array
    {
        // Basic counts with improved queries
        $totalSubnets = Subnet::active()->count();
        $totalIps = IpAddress::monitored()->count();
        $totalBlacklisted = IpAddress::blacklisted()->distinct()->count();

        // Get IP address dashboard stats from service
        $ipStats = $this->ipAddressService->getDashboardStats();
        
        // Recent activity with optimized query
        $recentlyUpdated = IpAddress::monitored()
            ->whereNotNull('last_updated')
            ->with('subnet:id,cidr')
            ->orderBy('last_updated', 'desc')
            ->limit(10)
            ->get();

        // Top problematic subnets
        $problematicSubnets = Subnet::where('is_active', true)
            ->withCount([
                'ipAddresses as total_ips' => function ($query) {
                    $query->where('is_monitored', true);
                },
                'ipAddresses as blacklisted_ips' => function ($query) {
                    $query->where('is_monitored', true)
                          ->whereHas('blacklist', function ($q) {
                              $q->where('is_listed', true);
                          });
                },
                'ipAddresses as vpn_proxy_ips' => function ($query) {
                    $query->where('is_monitored', true)
                          ->whereHas('ipData', function ($q) {
                              $q->where('is_vpn', true)->orWhere('is_proxy', true);
                          });
                },
            ])
            ->having('total_ips', '>', 0)
            ->orderByRaw('(blacklisted_ips + vpn_proxy_ips) DESC')
            ->limit(5)
            ->get();

        // Calculate percentages for problematic subnets
        foreach ($problematicSubnets as $subnet) {
            $subnet->blacklisted_percentage = $subnet->total_ips > 0 
                ? ($subnet->blacklisted_ips / $subnet->total_ips) * 100 
                : 0;
            $subnet->vpn_proxy_percentage = $subnet->total_ips > 0 
                ? ($subnet->vpn_proxy_ips / $subnet->total_ips) * 100 
                : 0;
        }

        // Geographic distribution
        $geographicDistribution = Geolocation::select('country', DB::raw('COUNT(DISTINCT ip_address_id) as ip_count'))
            ->whereIn('id', function ($query) {
                $query->selectRaw('MAX(id)')
                    ->from('geolocation')
                    ->groupBy('ip_address_id');
            })
            ->whereNotNull('country')
            ->groupBy('country')
            ->orderBy('ip_count', 'desc')
            ->limit(10)
            ->get();

        // Provider statistics
        $providerStats = [
            'geolocation' => Geolocation::select('provider', DB::raw('COUNT(*) as count'))
                ->groupBy('provider')
                ->orderBy('count', 'desc')
                ->get(),
            'data' => IpData::select('provider', DB::raw('COUNT(*) as count'))
                ->groupBy('provider')
                ->orderBy('count', 'desc')
                ->get(),
        ];

        // Threat statistics
        $threatStats = IpData::whereNotNull('threat_score')
            ->selectRaw('
                COUNT(*) as total,
                AVG(threat_score) as avg_score,
                SUM(CASE WHEN threat_score >= 80 THEN 1 ELSE 0 END) as critical,
                SUM(CASE WHEN threat_score >= 60 AND threat_score < 80 THEN 1 ELSE 0 END) as high,
                SUM(CASE WHEN threat_score >= 40 AND threat_score < 60 THEN 1 ELSE 0 END) as medium,
                SUM(CASE WHEN threat_score < 40 THEN 1 ELSE 0 END) as low
            ')
            ->first();

        // Security flags statistics
        $securityFlags = IpData::selectRaw('
            SUM(CASE WHEN is_bot = 1 THEN 1 ELSE 0 END) as bot_count,
            SUM(CASE WHEN is_tor = 1 THEN 1 ELSE 0 END) as tor_count,
            SUM(CASE WHEN is_vpn = 1 THEN 1 ELSE 0 END) as vpn_count,
            SUM(CASE WHEN is_proxy = 1 THEN 1 ELSE 0 END) as proxy_count,
            SUM(CASE WHEN is_datacenter = 1 THEN 1 ELSE 0 END) as datacenter_count,
            SUM(CASE WHEN is_threat = 1 THEN 1 ELSE 0 END) as threat_count
        ')->first();

        // DNSBL statistics
        $dnsblStats = Blacklist::select('dnsbl_service', DB::raw('COUNT(*) as total_checks'))
            ->selectRaw('SUM(CASE WHEN is_listed = 1 THEN 1 ELSE 0 END) as listed_count')
            ->groupBy('dnsbl_service')
            ->orderBy('listed_count', 'desc')
            ->limit(10)
            ->get();

        // Data freshness
        $dataFreshness = [
            'geolocation' => [
                'last_24h' => Geolocation::where('created_at', '>=', now()->subDay())->count(),
                'last_week' => Geolocation::where('created_at', '>=', now()->subWeek())->count(),
                'last_month' => Geolocation::where('created_at', '>=', now()->subMonth())->count(),
            ],
            'ip_data' => [
                'last_24h' => IpData::where('created_at', '>=', now()->subDay())->count(),
                'last_week' => IpData::where('created_at', '>=', now()->subWeek())->count(),
                'last_month' => IpData::where('created_at', '>=', now()->subMonth())->count(),
            ],
            'blacklist' => [
                'last_24h' => Blacklist::where('last_checked_at', '>=', now()->subDay())->count(),
                'last_week' => Blacklist::where('last_checked_at', '>=', now()->subWeek())->count(),
                'last_month' => Blacklist::where('last_checked_at', '>=', now()->subMonth())->count(),
            ],
        ];

        return view('dashboard', compact(
            'totalSubnets',
            'totalIps',
            'totalBlacklisted',
            'recentlyUpdated',
            'problematicSubnets',
            'geographicDistribution',
            'providerStats',
            'threatStats',
            'securityFlags',
            'dnsblStats',
            'dataFreshness'
        ));
    }

    /**
     * Get dashboard statistics as JSON for AJAX updates
     */
    public function stats(): \Illuminate\Http\JsonResponse
    {
        $stats = [
            'totals' => [
                'subnets' => Subnet::where('is_active', true)->count(),
                'ips' => IpAddress::where('is_monitored', true)->count(),
                'blacklisted' => IpAddress::whereHas('blacklist', function ($query) {
                    $query->where('is_listed', true);
                })->distinct()->count(),
            ],
            'recent_updates' => IpAddress::where('is_monitored', true)
                ->whereNotNull('last_updated')
                ->where('last_updated', '>=', now()->subHour())
                ->count(),
            'data_freshness' => [
                'stale_ips' => IpAddress::where('is_monitored', true)
                    ->where(function ($query) {
                        $query->whereNull('last_updated')
                              ->orWhere('last_updated', '<', now()->subDays(7));
                    })
                    ->count(),
            ],
        ];

        return response()->json($stats);
    }

    /**
     * Get chart data for dashboard visualizations
     */
    public function chartData(Request $request): \Illuminate\Http\JsonResponse
    {
        $type = $request->get('type', 'geographic');
        $data = [];

        switch ($type) {
            case 'geographic':
                $data = Geolocation::select('country', DB::raw('COUNT(DISTINCT ip_address_id) as count'))
                    ->whereIn('id', function ($query) {
                        $query->selectRaw('MAX(id)')
                            ->from('geolocation')
                            ->groupBy('ip_address_id');
                    })
                    ->whereNotNull('country')
                    ->groupBy('country')
                    ->orderBy('count', 'desc')
                    ->limit(15)
                    ->get();
                break;

            case 'threat_levels':
                $data = IpData::whereNotNull('threat_score')
                    ->selectRaw('
                        CASE 
                            WHEN threat_score >= 80 THEN "Critical"
                            WHEN threat_score >= 60 THEN "High"
                            WHEN threat_score >= 40 THEN "Medium"
                            ELSE "Low"
                        END as level,
                        COUNT(*) as count
                    ')
                    ->groupBy('level')
                    ->get();
                break;

            case 'security_flags':
                $flags = IpData::selectRaw('
                    "Bot" as flag, SUM(CASE WHEN is_bot = 1 THEN 1 ELSE 0 END) as count
                    UNION ALL
                    SELECT "Tor" as flag, SUM(CASE WHEN is_tor = 1 THEN 1 ELSE 0 END) as count
                    UNION ALL
                    SELECT "VPN" as flag, SUM(CASE WHEN is_vpn = 1 THEN 1 ELSE 0 END) as count
                    UNION ALL
                    SELECT "Proxy" as flag, SUM(CASE WHEN is_proxy = 1 THEN 1 ELSE 0 END) as count
                    UNION ALL
                    SELECT "Datacenter" as flag, SUM(CASE WHEN is_datacenter = 1 THEN 1 ELSE 0 END) as count
                    UNION ALL
                    SELECT "Threat" as flag, SUM(CASE WHEN is_threat = 1 THEN 1 ELSE 0 END) as count
                ')->get();
                
                $data = $flags->where('count', '>', 0)->values();
                break;

            case 'timeline':
                $days = $request->get('days', 30);
                $data = IpAddress::selectRaw('DATE(last_updated) as date, COUNT(*) as count')
                    ->where('last_updated', '>=', now()->subDays($days))
                    ->whereNotNull('last_updated')
                    ->groupBy('date')
                    ->orderBy('date')
                    ->get();
                break;
        }

        return response()->json($data);
    }

    /**
     * Get basic stats for fallback
     */
    private function getBasicStats(): array
    {
        try {
            return [
                'totalSubnets' => Subnet::active()->count(),
                'totalIps' => IpAddress::monitored()->count(),
                'totalBlacklisted' => 0,
                'recentlyUpdated' => collect(),
                'problematicSubnets' => collect(),
                'geographicDistribution' => collect(),
                'providerStats' => ['geolocation' => collect(), 'data' => collect()],
                'threatStats' => (object) ['total' => 0, 'avg_score' => 0, 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0],
                'securityFlags' => (object) ['bot_count' => 0, 'tor_count' => 0, 'vpn_count' => 0, 'proxy_count' => 0, 'datacenter_count' => 0, 'threat_count' => 0],
                'dnsblStats' => collect(),
                'dataFreshness' => [
                    'geolocation' => ['last_24h' => 0, 'last_week' => 0, 'last_month' => 0],
                    'ip_data' => ['last_24h' => 0, 'last_week' => 0, 'last_month' => 0],
                    'blacklist' => ['last_24h' => 0, 'last_week' => 0, 'last_month' => 0],
                ],
            ];
        } catch (\Exception $e) {
            Log::error('Error generating basic stats: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Get performance metrics for dashboard
     */
    public function performanceMetrics(): JsonResponse
    {
        try {
            $metrics = [
                'system_health' => $this->getSystemHealthMetrics(),
                'data_quality' => $this->getDataQualityMetrics(),
                'processing_stats' => $this->getProcessingStats(),
            ];

            return response()->json($metrics);
            
        } catch (\Exception $e) {
            Log::error('Error getting performance metrics: ' . $e->getMessage());
            return response()->json(['error' => 'Unable to load performance metrics'], 500);
        }
    }

    /**
     * Get system health metrics
     */
    private function getSystemHealthMetrics(): array
    {
        $totalIps = IpAddress::monitored()->count();
        $staleIps = IpAddress::staleData(7)->count();
        $activeSubnets = Subnet::active()->count();
        $recentActivity = IpAddress::where('last_updated', '>=', Carbon::now()->subHours(24))->count();

        return [
            'health_score' => $totalIps > 0 ? max(0, 100 - (($staleIps / $totalIps) * 100)) : 100,
            'data_freshness' => $totalIps > 0 ? (($totalIps - $staleIps) / $totalIps) * 100 : 100,
            'activity_level' => $totalIps > 0 ? ($recentActivity / $totalIps) * 100 : 0,
            'subnet_coverage' => $activeSubnets,
            'monitoring_ratio' => $totalIps > 0 ? (IpAddress::monitored()->count() / IpAddress::count()) * 100 : 0,
        ];
    }

    /**
     * Get data quality metrics
     */
    private function getDataQualityMetrics(): array
    {
        $totalIps = IpAddress::monitored()->count();
        
        if ($totalIps === 0) {
            return [
                'completeness' => 0,
                'accuracy' => 0,
                'consistency' => 0,
                'coverage' => 0,
            ];
        }

        $withGeolocation = IpAddress::monitored()->whereHas('geolocation')->count();
        $withIpData = IpAddress::monitored()->whereHas('ipData')->count();
        $withBlacklistCheck = IpAddress::monitored()->whereHas('blacklist')->count();
        $locationMatches = IpAddress::monitored()->whereDoesntHave('geolocation', function ($q) {
            $q->whereHas('ipAddress.subnet', function ($sq) {
                $sq->whereRaw('geolocation.country != subnets.expected_country');
            });
        })->count();

        return [
            'completeness' => (($withGeolocation + $withIpData + $withBlacklistCheck) / ($totalIps * 3)) * 100,
            'accuracy' => $totalIps > 0 ? ($locationMatches / $totalIps) * 100 : 100,
            'consistency' => $withGeolocation > 0 ? ($locationMatches / $withGeolocation) * 100 : 100,
            'coverage' => [
                'geolocation' => ($withGeolocation / $totalIps) * 100,
                'ip_data' => ($withIpData / $totalIps) * 100,
                'blacklist' => ($withBlacklistCheck / $totalIps) * 100,
            ],
        ];
    }

    /**
     * Get processing statistics
     */
    private function getProcessingStats(): array
    {
        $last24h = Carbon::now()->subDay();
        $lastWeek = Carbon::now()->subWeek();

        return [
            'recent_processing' => [
                'geolocation_updates' => Geolocation::where('created_at', '>=', $last24h)->count(),
                'ip_data_updates' => IpData::where('created_at', '>=', $last24h)->count(),
                'blacklist_checks' => Blacklist::where('last_checked_at', '>=', $last24h)->count(),
            ],
            'weekly_trends' => [
                'geolocation_growth' => Geolocation::where('created_at', '>=', $lastWeek)->count(),
                'ip_data_growth' => IpData::where('created_at', '>=', $lastWeek)->count(),
                'blacklist_growth' => Blacklist::where('created_at', '>=', $lastWeek)->count(),
            ],
            'error_rates' => [
                'failed_lookups' => 0, // This would need to be tracked in a separate table
                'timeout_rate' => 0,   // This would need to be tracked in a separate table
            ],
        ];
    }

    /**
     * Clear dashboard cache
     */
    public function clearCache(): JsonResponse
    {
        try {
            $this->cacheService->clearDashboardCaches();
            
            return response()->json([
                'success' => true,
                'message' => 'Dashboard cache cleared successfully.',
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error clearing dashboard cache: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to clear dashboard cache.',
            ], 500);
        }
    }
}

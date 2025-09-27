<?php

namespace App\Http\Controllers;

use App\Models\Subnet;
use App\Models\IpAddress;
use App\Models\Geolocation;
use App\Models\IpData;
use App\Models\Blacklist;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Display the admin dashboard with overview statistics
     */
    public function index(): View
    {
        // Basic counts
        $totalSubnets = Subnet::where('is_active', true)->count();
        $totalIps = IpAddress::where('is_monitored', true)->count();
        $totalBlacklisted = IpAddress::whereHas('blacklist', function ($query) {
            $query->where('is_listed', true);
        })->distinct()->count();

        // Recent activity
        $recentlyUpdated = IpAddress::where('is_monitored', true)
            ->whereNotNull('last_updated')
            ->orderBy('last_updated', 'desc')
            ->limit(10)
            ->with('subnet')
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
}

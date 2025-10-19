<?php

namespace App\Services;

use App\Models\IpAddress;
use App\Models\Subnet;
use App\Models\Geolocation;
use App\Models\IpData;
use App\Models\Blacklist;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class IpAddressService
{
    /**
     * Search and filter IP addresses
     */
    public function searchIpAddresses(array $filters = [], int $perPage = 50): LengthAwarePaginator
    {
        $query = IpAddress::with(['subnet', 'geolocation', 'ipData', 'blacklist']);

        // Apply search filter
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where('ip_address', 'like', "%{$search}%");
        }

        // Apply subnet filter
        if (!empty($filters['subnet_id'])) {
            $query->where('subnet_id', $filters['subnet_id']);
        }

        // Apply monitoring status filter
        if (isset($filters['monitored'])) {
            $query->where('is_monitored', (bool) $filters['monitored']);
        }

        // Apply blacklist filter
        if (isset($filters['blacklisted'])) {
            if ($filters['blacklisted']) {
                $query->whereHas('blacklist', function ($q) {
                    $q->where('is_listed', true);
                });
            } else {
                $query->whereDoesntHave('blacklist', function ($q) {
                    $q->where('is_listed', true);
                });
            }
        }

        // Apply VPN/Proxy filter
        if (isset($filters['vpn_proxy']) && $filters['vpn_proxy']) {
            $query->whereHas('ipData', function ($q) {
                $q->where('is_vpn', true)->orWhere('is_proxy', true);
            });
        }

        // Apply datacenter filter
        if (isset($filters['datacenter']) && $filters['datacenter']) {
            $query->whereHas('ipData', function ($q) {
                $q->where('is_datacenter', true);
            });
        }

        // Apply threat filter
        if (isset($filters['threat']) && $filters['threat']) {
            $query->whereHas('ipData', function ($q) {
                $q->where('is_threat', true)
                  ->orWhere('threat_score', '>=', 40);
            });
        }

        // Apply location mismatch filter
        if (isset($filters['location_mismatch']) && $filters['location_mismatch']) {
            $query->whereHas('geolocation', function ($geoQuery) {
                $geoQuery->whereHas('ipAddress.subnet', function ($subnetQuery) {
                    $subnetQuery->whereRaw('geolocation.country != subnets.expected_country')
                               ->orWhereRaw('geolocation.region != subnets.expected_region');
                });
            });
        }

        // Apply sorting
        $sortBy = $filters['sort'] ?? 'ip_address';
        $sortDirection = $filters['direction'] ?? 'asc';
        
        $allowedSorts = ['ip_address', 'last_updated', 'created_at'];
        if (in_array($sortBy, $allowedSorts)) {
            if ($sortBy === 'ip_address') {
                // Sort by IP address numerically
                $query->orderByRaw('INET_ATON(ip_address) ' . $sortDirection);
            } else {
                $query->orderBy($sortBy, $sortDirection);
            }
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Get detailed IP address information
     */
    public function getIpDetails(IpAddress $ipAddress): array
    {
        $ipAddress->load([
            'subnet',
            'geolocation' => function ($query) {
                $query->orderBy('created_at', 'desc');
            },
            'ipData' => function ($query) {
                $query->orderBy('created_at', 'desc');
            },
            'blacklist' => function ($query) {
                $query->orderBy('created_at', 'desc');
            }
        ]);

        return [
            'ip_address' => $ipAddress,
            'latest_geolocation' => $ipAddress->getLatestGeolocationByProvider(),
            'latest_ip_data' => $ipAddress->getLatestIpDataByProvider(),
            'current_blacklist' => $ipAddress->currentBlacklist()->where('is_listed', true)->get(),
            'statistics' => $this->calculateIpStatistics($ipAddress),
            'risk_assessment' => $this->assessIpRisk($ipAddress),
        ];
    }

    /**
     * Calculate IP address statistics
     */
    public function calculateIpStatistics(IpAddress $ipAddress): array
    {
        $latestGeolocation = $ipAddress->getLatestGeolocationByProvider();
        $latestIpData = $ipAddress->getLatestIpDataByProvider();
        $currentBlacklist = $ipAddress->currentBlacklist()->where('is_listed', true)->get();

        // Get threat information
        $threatLevel = 'Unknown';
        $threatScore = null;
        foreach ($latestIpData as $data) {
            if ($data->threat_score) {
                $threatScore = $data->threat_score;
                $threatLevel = $data->threat_level;
                break;
            }
        }

        return [
            'has_location_mismatch' => $ipAddress->hasLocationMismatch(),
            'is_blacklisted' => $ipAddress->isBlacklisted(),
            'is_vpn_or_proxy' => $ipAddress->isVpnOrProxy(),
            'is_datacenter' => $ipAddress->isDatacenter(),
            'total_providers' => count(array_unique(array_merge(
                array_keys($latestGeolocation),
                array_keys($latestIpData)
            ))),
            'blacklist_count' => $currentBlacklist->count(),
            'threat_level' => $threatLevel,
            'threat_score' => $threatScore,
            'data_freshness' => $this->calculateDataFreshness($ipAddress),
        ];
    }

    /**
     * Assess IP risk level
     */
    public function assessIpRisk(IpAddress $ipAddress): array
    {
        $riskScore = 0;
        $riskFactors = [];

        // Check location mismatch
        if ($ipAddress->hasLocationMismatch()) {
            $riskScore += 15;
            $riskFactors[] = 'Location mismatch with expected subnet location';
        }

        // Check blacklist status
        if ($ipAddress->isBlacklisted()) {
            $riskScore += 30;
            $blacklistCount = $ipAddress->currentBlacklist()->where('is_listed', true)->count();
            $riskFactors[] = "Listed on {$blacklistCount} blacklist(s)";
        }

        // Check VPN/Proxy
        if ($ipAddress->isVpnOrProxy()) {
            $riskScore += 20;
            $riskFactors[] = 'Identified as VPN or Proxy';
        }

        // Check datacenter
        if ($ipAddress->isDatacenter()) {
            $riskScore += 10;
            $riskFactors[] = 'Datacenter IP address';
        }

        // Check threat score
        $latestIpData = $ipAddress->getLatestIpDataByProvider();
        foreach ($latestIpData as $data) {
            if ($data->threat_score) {
                $riskScore += min(25, $data->threat_score * 0.3);
                if ($data->threat_score >= 40) {
                    $riskFactors[] = "High threat score: {$data->threat_score}";
                }
                break;
            }
        }

        // Check security flags
        foreach ($latestIpData as $data) {
            if ($data->hasSecurityFlags()) {
                $flags = $data->getActiveSecurityFlags();
                $riskScore += count($flags) * 5;
                $riskFactors[] = 'Security flags: ' . implode(', ', $flags);
                break;
            }
        }

        // Determine risk level
        $riskLevel = 'Low';
        if ($riskScore >= 80) $riskLevel = 'Critical';
        elseif ($riskScore >= 60) $riskLevel = 'High';
        elseif ($riskScore >= 40) $riskLevel = 'Medium';
        elseif ($riskScore >= 20) $riskLevel = 'Moderate';

        return [
            'score' => min(100, $riskScore),
            'level' => $riskLevel,
            'factors' => $riskFactors,
            'recommendations' => $this->generateRecommendations($riskLevel, $riskFactors),
        ];
    }

    /**
     * Calculate data freshness score
     */
    private function calculateDataFreshness(IpAddress $ipAddress): array
    {
        $scores = [
            'geolocation' => 0,
            'ip_data' => 0,
            'blacklist' => 0,
            'overall' => 0,
        ];

        // Check geolocation data freshness
        $latestGeo = $ipAddress->latestGeolocation()->first();
        if ($latestGeo) {
            $ageInDays = $latestGeo->created_at->diffInDays(now());
            $scores['geolocation'] = max(0, 100 - ($ageInDays * 5)); // 5 points per day
        }

        // Check IP data freshness
        $latestData = $ipAddress->latestIpData()->first();
        if ($latestData) {
            $ageInDays = $latestData->created_at->diffInDays(now());
            $scores['ip_data'] = max(0, 100 - ($ageInDays * 5));
        }

        // Check blacklist data freshness
        $latestBlacklist = $ipAddress->blacklist()->latest()->first();
        if ($latestBlacklist && $latestBlacklist->last_checked_at) {
            $ageInHours = $latestBlacklist->last_checked_at->diffInHours(now());
            $scores['blacklist'] = max(0, 100 - ($ageInHours * 2)); // 2 points per hour
        }

        // Calculate overall score
        $validScores = array_filter($scores, function($score) { return $score > 0; });
        $scores['overall'] = count($validScores) > 0 ? array_sum($validScores) / count($validScores) : 0;

        return $scores;
    }

    /**
     * Generate recommendations based on risk assessment
     */
    private function generateRecommendations(string $riskLevel, array $riskFactors): array
    {
        $recommendations = [];

        if ($riskLevel === 'Critical' || $riskLevel === 'High') {
            $recommendations[] = 'Consider blocking this IP address';
            $recommendations[] = 'Investigate traffic patterns from this IP';
            $recommendations[] = 'Enable enhanced monitoring';
        }

        if (in_array($riskLevel, ['Medium', 'Moderate'])) {
            $recommendations[] = 'Monitor traffic from this IP closely';
            $recommendations[] = 'Consider rate limiting';
        }

        // Specific recommendations based on risk factors
        foreach ($riskFactors as $factor) {
            if (str_contains($factor, 'blacklist')) {
                $recommendations[] = 'Verify blacklist status with multiple sources';
            }
            if (str_contains($factor, 'VPN') || str_contains($factor, 'Proxy')) {
                $recommendations[] = 'Consider VPN/Proxy detection policies';
            }
            if (str_contains($factor, 'Location mismatch')) {
                $recommendations[] = 'Verify expected subnet location configuration';
            }
        }

        return array_unique($recommendations);
    }

    /**
     * Update IP monitoring status
     */
    public function updateMonitoringStatus(IpAddress $ipAddress, bool $isMonitored): IpAddress
    {
        $ipAddress->update(['is_monitored' => $isMonitored]);
        
        return $ipAddress->fresh();
    }

    /**
     * Bulk update monitoring status
     */
    public function bulkUpdateMonitoringStatus(array $ipIds, bool $isMonitored): int
    {
        return IpAddress::whereIn('id', $ipIds)
            ->update(['is_monitored' => $isMonitored]);
    }

    /**
     * Get IP addresses that need data updates
     */
    public function getIpsNeedingUpdate(int $hoursThreshold = 24): Collection
    {
        return IpAddress::where('is_monitored', true)
            ->where(function ($query) use ($hoursThreshold) {
                $query->whereNull('last_updated')
                      ->orWhere('last_updated', '<', now()->subHours($hoursThreshold));
            })
            ->get();
    }

    /**
     * Get historical data for an IP address
     */
    public function getHistoricalData(IpAddress $ipAddress, string $type, array $filters = []): LengthAwarePaginator
    {
        $query = null;
        
        switch ($type) {
            case 'geolocation':
                $query = $ipAddress->geolocation()->orderBy('created_at', 'desc');
                if (!empty($filters['provider'])) {
                    $query->where('provider', $filters['provider']);
                }
                break;
                
            case 'data':
                $query = $ipAddress->ipData()->orderBy('created_at', 'desc');
                if (!empty($filters['provider'])) {
                    $query->where('provider', $filters['provider']);
                }
                break;
                
            case 'blacklist':
                $query = $ipAddress->blacklist()->orderBy('created_at', 'desc');
                if (!empty($filters['service'])) {
                    $query->where('dnsbl_service', $filters['service']);
                }
                break;
                
            default:
                throw new \InvalidArgumentException("Invalid history type: {$type}");
        }
        
        return $query->paginate(20)->withQueryString();
    }

    /**
     * Search IP addresses with autocomplete
     */
    public function searchForAutocomplete(string $query, int $limit = 10): Collection
    {
        if (strlen($query) < 3) {
            return collect();
        }

        return IpAddress::where('ip_address', 'like', "%{$query}%")
            ->with('subnet:id,cidr')
            ->limit($limit)
            ->get()
            ->map(function ($ip) {
                return [
                    'id' => $ip->id,
                    'ip_address' => $ip->ip_address,
                    'subnet' => $ip->subnet->cidr,
                    'is_monitored' => $ip->is_monitored,
                ];
            });
    }

    /**
     * Get IP address export data
     */
    public function getExportData(IpAddress $ipAddress): array
    {
        $details = $this->getIpDetails($ipAddress);
        
        return [
            'ip_address' => $ipAddress->ip_address,
            'subnet' => [
                'cidr' => $ipAddress->subnet->cidr,
                'expected_location' => $ipAddress->subnet->expected_location,
            ],
            'geolocation' => $details['latest_geolocation'],
            'ip_data' => $details['latest_ip_data'],
            'blacklist' => $details['current_blacklist']->map(function ($bl) {
                return [
                    'service' => $bl->dnsbl_service,
                    'reason' => $bl->listing_reason,
                    'first_listed' => $bl->first_listed_at,
                    'last_checked' => $bl->last_checked_at,
                ];
            }),
            'statistics' => $details['statistics'],
            'risk_assessment' => $details['risk_assessment'],
            'last_updated' => $ipAddress->last_updated,
        ];
    }

    /**
     * Get dashboard statistics for IP addresses
     */
    public function getDashboardStats(): array
    {
        $totalIps = IpAddress::count();
        $monitoredIps = IpAddress::where('is_monitored', true)->count();
        $blacklistedIps = IpAddress::whereHas('blacklist', function ($q) {
            $q->where('is_listed', true);
        })->distinct()->count();
        
        $vpnProxyIps = IpAddress::whereHas('ipData', function ($q) {
            $q->where('is_vpn', true)->orWhere('is_proxy', true);
        })->distinct()->count();
        
        $datacenterIps = IpAddress::whereHas('ipData', function ($q) {
            $q->where('is_datacenter', true);
        })->distinct()->count();
        
        $threatIps = IpAddress::whereHas('ipData', function ($q) {
            $q->where('is_threat', true)->orWhere('threat_score', '>=', 40);
        })->distinct()->count();

        return [
            'total_ips' => $totalIps,
            'monitored_ips' => $monitoredIps,
            'blacklisted_ips' => $blacklistedIps,
            'vpn_proxy_ips' => $vpnProxyIps,
            'datacenter_ips' => $datacenterIps,
            'threat_ips' => $threatIps,
            'monitoring_percentage' => $totalIps > 0 ? ($monitoredIps / $totalIps) * 100 : 0,
            'risk_percentage' => $monitoredIps > 0 ? (($blacklistedIps + $threatIps) / $monitoredIps) * 100 : 0,
        ];
    }
}

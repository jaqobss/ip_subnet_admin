<?php

namespace App\Services;

use App\Models\Subnet;
use App\Models\IpAddress;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

class SubnetService
{
    /**
     * Create a new subnet with validation and IP generation
     */
    public function createSubnet(array $data): Subnet
    {
        $this->validateCidr($data['cidr']);
        
        $subnet = Subnet::create($data);
        $this->generateIpAddresses($subnet);
        
        return $subnet;
    }

    /**
     * Update subnet and regenerate IPs if CIDR changed
     */
    public function updateSubnet(Subnet $subnet, array $data): Subnet
    {
        $cidrChanged = isset($data['cidr']) && $data['cidr'] !== $subnet->cidr;
        
        if ($cidrChanged) {
            $this->validateCidr($data['cidr']);
        }
        
        $subnet->update($data);
        
        if ($cidrChanged) {
            $this->regenerateIpAddresses($subnet);
        }
        
        return $subnet;
    }

    /**
     * Generate IP addresses for a subnet based on CIDR
     */
    public function generateIpAddresses(Subnet $subnet, int $maxIps = 1000): int
    {
        [$network, $prefixLength] = explode('/', $subnet->cidr);
        $prefixLength = (int) $prefixLength;
        
        // Calculate total possible hosts
        $hostBits = 32 - $prefixLength;
        $totalHosts = pow(2, $hostBits) - 2; // Exclude network and broadcast
        
        // Limit the number of IPs to generate for very large subnets
        $ipCount = min($totalHosts, $maxIps);
        
        if ($prefixLength >= 24) {
            // For /24 and smaller, generate all IPs
            $ipCount = $totalHosts;
        } elseif ($prefixLength >= 16) {
            // For /16 to /23, generate sample of 500 IPs
            $ipCount = min(500, $totalHosts);
        } else {
            // For larger subnets, generate sample of 100 IPs
            $ipCount = min(100, $totalHosts);
        }
        
        $networkLong = ip2long($network);
        $generated = 0;
        
        // Generate IPs with even distribution for large subnets
        if ($ipCount < $totalHosts) {
            $step = max(1, intval($totalHosts / $ipCount));
            for ($i = 1; $i <= $totalHosts && $generated < $ipCount; $i += $step) {
                $ipLong = $networkLong + $i;
                $ipAddress = long2ip($ipLong);
                
                if ($this->isValidIp($ipAddress)) {
                    IpAddress::create([
                        'subnet_id' => $subnet->id,
                        'ip_address' => $ipAddress,
                        'is_monitored' => true,
                    ]);
                    $generated++;
                }
            }
        } else {
            // Generate all IPs for smaller subnets
            for ($i = 1; $i <= $totalHosts; $i++) {
                $ipLong = $networkLong + $i;
                $ipAddress = long2ip($ipLong);
                
                if ($this->isValidIp($ipAddress)) {
                    IpAddress::create([
                        'subnet_id' => $subnet->id,
                        'ip_address' => $ipAddress,
                        'is_monitored' => true,
                    ]);
                    $generated++;
                }
            }
        }
        
        return $generated;
    }

    /**
     * Regenerate IP addresses for a subnet
     */
    public function regenerateIpAddresses(Subnet $subnet): int
    {
        // Delete existing IP addresses and related data
        $subnet->ipAddresses()->delete();
        
        return $this->generateIpAddresses($subnet);
    }

    /**
     * Get subnet statistics
     */
    public function getSubnetStatistics(Subnet $subnet): array
    {
        $totalIps = $subnet->monitoredIpAddresses()->count();
        
        if ($totalIps === 0) {
            return [
                'total_ips' => 0,
                'location_mismatch_count' => 0,
                'location_mismatch_percentage' => 0,
                'blacklisted_count' => 0,
                'blacklisted_percentage' => 0,
                'vpn_proxy_count' => 0,
                'vpn_proxy_percentage' => 0,
                'datacenter_count' => 0,
                'datacenter_percentage' => 0,
                'threat_count' => 0,
                'threat_percentage' => 0,
                'last_updated' => null,
            ];
        }

        $locationMismatchCount = $subnet->monitoredIpAddresses()
            ->whereHas('geolocation', function ($query) use ($subnet) {
                $query->where('country', '!=', $subnet->expected_country)
                      ->orWhere('region', '!=', $subnet->expected_region);
            })
            ->distinct()
            ->count();

        $blacklistedCount = $subnet->monitoredIpAddresses()
            ->whereHas('blacklist', function ($query) {
                $query->where('is_listed', true);
            })
            ->distinct()
            ->count();

        $vpnProxyCount = $subnet->monitoredIpAddresses()
            ->whereHas('ipData', function ($query) {
                $query->where('is_vpn', true)
                      ->orWhere('is_proxy', true);
            })
            ->distinct()
            ->count();

        $datacenterCount = $subnet->monitoredIpAddresses()
            ->whereHas('ipData', function ($query) {
                $query->where('is_datacenter', true);
            })
            ->distinct()
            ->count();

        $threatCount = $subnet->monitoredIpAddresses()
            ->whereHas('ipData', function ($query) {
                $query->where('is_threat', true)
                      ->orWhere('threat_score', '>=', 40);
            })
            ->distinct()
            ->count();

        $lastUpdated = $subnet->ipAddresses()
            ->whereNotNull('last_updated')
            ->max('last_updated');

        return [
            'total_ips' => $totalIps,
            'location_mismatch_count' => $locationMismatchCount,
            'location_mismatch_percentage' => ($locationMismatchCount / $totalIps) * 100,
            'blacklisted_count' => $blacklistedCount,
            'blacklisted_percentage' => ($blacklistedCount / $totalIps) * 100,
            'vpn_proxy_count' => $vpnProxyCount,
            'vpn_proxy_percentage' => ($vpnProxyCount / $totalIps) * 100,
            'datacenter_count' => $datacenterCount,
            'datacenter_percentage' => ($datacenterCount / $totalIps) * 100,
            'threat_count' => $threatCount,
            'threat_percentage' => ($threatCount / $totalIps) * 100,
            'last_updated' => $lastUpdated,
        ];
    }

    /**
     * Search and filter subnets
     */
    public function searchSubnets(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Subnet::with(['ipAddresses' => function ($query) {
            $query->where('is_monitored', true);
        }]);

        // Apply search filter
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('cidr', 'like', "%{$search}%")
                  ->orWhere('expected_country', 'like', "%{$search}%")
                  ->orWhere('expected_region', 'like', "%{$search}%")
                  ->orWhere('expected_city', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Apply country filter
        if (!empty($filters['country'])) {
            $query->where('expected_country', $filters['country']);
        }

        // Apply active status filter
        if (isset($filters['active'])) {
            $query->where('is_active', (bool) $filters['active']);
        }

        // Apply sorting
        $sortBy = $filters['sort'] ?? 'cidr';
        $sortDirection = $filters['direction'] ?? 'asc';
        
        $allowedSorts = ['cidr', 'expected_country', 'expected_region', 'created_at', 'updated_at'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortDirection);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Get unique countries from subnets for filtering
     */
    public function getAvailableCountries(): Collection
    {
        return Subnet::select('expected_country')
            ->distinct()
            ->whereNotNull('expected_country')
            ->orderBy('expected_country')
            ->pluck('expected_country');
    }

    /**
     * Validate CIDR notation
     */
    private function validateCidr(string $cidr): void
    {
        if (!preg_match('/^(\d{1,3}\.){3}\d{1,3}\/\d{1,2}$/', $cidr)) {
            throw new InvalidArgumentException('Invalid CIDR notation format');
        }

        [$network, $prefixLength] = explode('/', $cidr);
        $prefixLength = (int) $prefixLength;

        if (!filter_var($network, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new InvalidArgumentException('Invalid network address');
        }

        if ($prefixLength < 8 || $prefixLength > 30) {
            throw new InvalidArgumentException('Prefix length must be between 8 and 30');
        }

        // Validate that the network address is properly aligned
        $networkLong = ip2long($network);
        $mask = -1 << (32 - $prefixLength);
        
        if (($networkLong & $mask) !== $networkLong) {
            throw new InvalidArgumentException('Network address is not properly aligned with the subnet mask');
        }
    }

    /**
     * Check if IP address is valid and not reserved
     */
    private function isValidIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        // Additional checks for broadcast and network addresses
        $parts = explode('.', $ip);
        $lastOctet = (int) end($parts);
        
        // Skip network (0) and broadcast (255) addresses for /24 networks
        return $lastOctet !== 0 && $lastOctet !== 255;
    }

    /**
     * Get subnet performance metrics
     */
    public function getPerformanceMetrics(Subnet $subnet): array
    {
        $stats = $this->getSubnetStatistics($subnet);
        
        // Calculate performance score (0-100, higher is better)
        $score = 100;
        
        // Deduct points for issues
        $score -= $stats['location_mismatch_percentage'] * 0.5;
        $score -= $stats['blacklisted_percentage'] * 2;
        $score -= $stats['vpn_proxy_percentage'] * 1;
        $score -= $stats['datacenter_percentage'] * 0.5;
        $score -= $stats['threat_percentage'] * 2;
        
        $score = max(0, $score);
        
        // Determine status
        $status = 'excellent';
        if ($score < 95) $status = 'good';
        if ($score < 85) $status = 'fair';
        if ($score < 70) $status = 'poor';
        if ($score < 50) $status = 'critical';
        
        return [
            'score' => round($score, 1),
            'status' => $status,
            'issues' => [
                'location_mismatches' => $stats['location_mismatch_count'],
                'blacklisted_ips' => $stats['blacklisted_count'],
                'vpn_proxy_ips' => $stats['vpn_proxy_count'],
                'datacenter_ips' => $stats['datacenter_count'],
                'threat_ips' => $stats['threat_count'],
            ],
            'total_ips' => $stats['total_ips'],
        ];
    }

    /**
     * Delete subnet and all related data
     */
    public function deleteSubnet(Subnet $subnet): bool
    {
        // This will cascade delete all related IP addresses and their data
        // due to foreign key constraints
        return $subnet->delete();
    }
}

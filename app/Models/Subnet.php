<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use Carbon\Carbon;

class Subnet extends Model
{
    use HasFactory;

    protected $fillable = [
        'cidr',
        'expected_country',
        'expected_region',
        'expected_city',
        'expected_postal_code',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [];

    /**
     * The accessors to append to the model's array form.
     */
    protected $appends = [
        'expected_location',
        'ip_count',
        'performance_score',
    ];

    /**
     * Get all IP addresses in this subnet
     */
    public function ipAddresses(): HasMany
    {
        return $this->hasMany(IpAddress::class);
    }

    /**
     * Get monitored IP addresses only
     */
    public function monitoredIpAddresses(): HasMany
    {
        return $this->hasMany(IpAddress::class)->where('is_monitored', true);
    }

    /**
     * Get the expected location as a formatted string
     */
    public function getExpectedLocationAttribute(): string
    {
        $location = $this->expected_country . ', ' . $this->expected_region;
        
        if ($this->expected_city) {
            $location .= ', ' . $this->expected_city;
        }
        
        if ($this->expected_postal_code) {
            $location .= ' ' . $this->expected_postal_code;
        }
        
        return $location;
    }

    /**
     * Parse expected location string and set individual fields
     */
    public function setExpectedLocationFromString(string $locationString): void
    {
        $parts = array_map('trim', explode(',', $locationString));
        
        if (count($parts) >= 2) {
            $this->expected_country = $parts[1] ?? '';
            $this->expected_region = $parts[2] ?? '';
            $this->expected_city = $parts[3] ?? null;
            $this->expected_postal_code = $parts[4] ?? null;
        }
    }

    /**
     * Calculate location mismatch percentage for this subnet
     */
    public function getLocationMismatchPercentage(): float
    {
        $totalIps = $this->monitoredIpAddresses()->count();
        
        if ($totalIps === 0) {
            return 0.0;
        }

        $mismatchedIps = $this->monitoredIpAddresses()
            ->whereHas('geolocation', function ($query) {
                $query->where(function ($subQuery) {
                    $subQuery->where('country', '!=', $this->expected_country)
                           ->orWhere('region', '!=', $this->expected_region);
                });
            })
            ->count();

        return ($mismatchedIps / $totalIps) * 100;
    }

    /**
     * Calculate blacklisted IPs percentage for this subnet
     */
    public function getBlacklistedPercentage(): float
    {
        $totalIps = $this->monitoredIpAddresses()->count();
        
        if ($totalIps === 0) {
            return 0.0;
        }

        $blacklistedIps = $this->monitoredIpAddresses()
            ->whereHas('blacklist', function ($query) {
                $query->where('is_listed', true);
            })
            ->distinct()
            ->count();

        return ($blacklistedIps / $totalIps) * 100;
    }

    /**
     * Calculate VPN/Proxy IPs percentage for this subnet
     */
    public function getVpnProxyPercentage(): float
    {
        $totalIps = $this->monitoredIpAddresses()->count();
        
        if ($totalIps === 0) {
            return 0.0;
        }

        $vpnProxyIps = $this->monitoredIpAddresses()
            ->whereHas('ipData', function ($query) {
                $query->where('is_vpn', true)
                      ->orWhere('is_proxy', true);
            })
            ->distinct()
            ->count();

        return ($vpnProxyIps / $totalIps) * 100;
    }

    /**
     * Calculate datacenter IPs percentage for this subnet
     */
    public function getDatacenterPercentage(): float
    {
        $totalIps = $this->monitoredIpAddresses()->count();
        
        if ($totalIps === 0) {
            return 0.0;
        }

        $datacenterIps = $this->monitoredIpAddresses()
            ->whereHas('ipData', function ($query) {
                $query->where('is_datacenter', true);
            })
            ->distinct()
            ->count();

        return ($datacenterIps / $totalIps) * 100;
    }

    /**
     * Get IP count attribute
     */
    public function getIpCountAttribute(): int
    {
        return $this->ipAddresses()->count();
    }

    /**
     * Get performance score attribute (0-100)
     */
    public function getPerformanceScoreAttribute(): float
    {
        $score = 100;
        
        // Deduct points for issues
        $score -= $this->getLocationMismatchPercentage() * 0.5;
        $score -= $this->getBlacklistedPercentage() * 2;
        $score -= $this->getVpnProxyPercentage() * 1;
        $score -= $this->getDatacenterPercentage() * 0.5;
        
        return max(0, round($score, 1));
    }

    /**
     * Get subnet size (number of possible IPs)
     */
    public function getSubnetSize(): int
    {
        if (!$this->cidr) {
            return 0;
        }

        [$network, $prefixLength] = explode('/', $this->cidr);
        $hostBits = 32 - (int) $prefixLength;
        
        return pow(2, $hostBits) - 2; // Exclude network and broadcast
    }

    /**
     * Get network address from CIDR
     */
    public function getNetworkAddress(): ?string
    {
        if (!$this->cidr) {
            return null;
        }

        [$network, $prefixLength] = explode('/', $this->cidr);
        return $network;
    }

    /**
     * Get prefix length from CIDR
     */
    public function getPrefixLength(): ?int
    {
        if (!$this->cidr) {
            return null;
        }

        [$network, $prefixLength] = explode('/', $this->cidr);
        return (int) $prefixLength;
    }

    /**
     * Check if this is a private subnet
     */
    public function isPrivateSubnet(): bool
    {
        $network = $this->getNetworkAddress();
        if (!$network) {
            return false;
        }

        $privateRanges = [
            ['10.0.0.0', '10.255.255.255'],
            ['172.16.0.0', '172.31.255.255'],
            ['192.168.0.0', '192.168.255.255'],
        ];

        $networkLong = ip2long($network);
        
        foreach ($privateRanges as $range) {
            $startLong = ip2long($range[0]);
            $endLong = ip2long($range[1]);
            
            if ($networkLong >= $startLong && $networkLong <= $endLong) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get subnet class (A, B, C, etc.)
     */
    public function getSubnetClass(): string
    {
        $prefixLength = $this->getPrefixLength();
        
        if (!$prefixLength) {
            return 'Unknown';
        }

        if ($prefixLength <= 8) return 'Class A';
        if ($prefixLength <= 16) return 'Class B';
        if ($prefixLength <= 24) return 'Class C';
        if ($prefixLength <= 30) return 'Subnet';
        
        return 'Host Route';
    }

    /**
     * Get all unique countries from geolocation data
     */
    public function getDetectedCountries(): array
    {
        return $this->ipAddresses()
            ->join('geolocation', 'ip_addresses.id', '=', 'geolocation.ip_address_id')
            ->distinct()
            ->pluck('geolocation.country')
            ->filter()
            ->values()
            ->toArray();
    }

    /**
     * Get subnet status based on performance score
     */
    public function getStatusAttribute(): string
    {
        $score = $this->performance_score;
        
        if ($score >= 95) return 'excellent';
        if ($score >= 85) return 'good';
        if ($score >= 70) return 'fair';
        if ($score >= 50) return 'poor';
        
        return 'critical';
    }

    /**
     * Check if subnet has recent activity
     */
    public function hasRecentActivity(int $hours = 24): bool
    {
        return $this->ipAddresses()
            ->where('last_updated', '>=', Carbon::now()->subHours($hours))
            ->exists();
    }

    /**
     * Scope query to active subnets only
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope query to subnets by country
     */
    public function scopeByCountry(Builder $query, string $country): Builder
    {
        return $query->where('expected_country', strtoupper($country));
    }

    /**
     * Scope query to subnets with recent activity
     */
    public function scopeWithRecentActivity(Builder $query, int $hours = 24): Builder
    {
        return $query->whereHas('ipAddresses', function ($q) use ($hours) {
            $q->where('last_updated', '>=', Carbon::now()->subHours($hours));
        });
    }

    /**
     * Scope query to subnets with issues
     */
    public function scopeWithIssues(Builder $query): Builder
    {
        return $query->whereHas('ipAddresses', function ($q) {
            $q->where(function ($subQuery) {
                $subQuery->whereHas('blacklist', function ($bl) {
                    $bl->where('is_listed', true);
                })->orWhereHas('ipData', function ($ip) {
                    $ip->where('is_threat', true)
                       ->orWhere('threat_score', '>=', 40);
                });
            });
        });
    }

    /**
     * Get human readable subnet size
     */
    public function getHumanReadableSize(): string
    {
        $size = $this->getSubnetSize();
        
        if ($size >= 1000000) {
            return number_format($size / 1000000, 1) . 'M IPs';
        } elseif ($size >= 1000) {
            return number_format($size / 1000, 1) . 'K IPs';
        }
        
        return number_format($size) . ' IPs';
    }

    /**
     * Calculate coverage percentage (monitored vs total possible IPs)
     */
    public function getCoveragePercentage(): float
    {
        $totalPossible = $this->getSubnetSize();
        $monitored = $this->monitoredIpAddresses()->count();
        
        if ($totalPossible === 0) {
            return 0;
        }
        
        return min(100, ($monitored / $totalPossible) * 100);
    }

    /**
     * Get last update time across all IPs
     */
    public function getLastUpdateTime(): ?Carbon
    {
        $lastUpdated = $this->ipAddresses()
            ->whereNotNull('last_updated')
            ->max('last_updated');
            
        return $lastUpdated ? Carbon::parse($lastUpdated) : null;
    }
}

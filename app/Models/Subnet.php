<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
}

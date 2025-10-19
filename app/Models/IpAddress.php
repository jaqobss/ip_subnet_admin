<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;
use Carbon\Carbon;

class IpAddress extends Model
{
    use HasFactory;

    protected $fillable = [
        'subnet_id',
        'ip_address',
        'ip_binary',
        'is_monitored',
        'last_updated',
    ];

    protected $casts = [
        'is_monitored' => 'boolean',
        'last_updated' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'ip_binary',
    ];

    /**
     * The accessors to append to the model's array form.
     */
    protected $appends = [
        'risk_level',
        'status',
        'data_age_days',
    ];

    /**
     * Get the subnet that owns this IP address
     */
    public function subnet(): BelongsTo
    {
        return $this->belongsTo(Subnet::class);
    }

    /**
     * Get all geolocation records for this IP
     */
    public function geolocation(): HasMany
    {
        return $this->hasMany(Geolocation::class);
    }

    /**
     * Get the latest geolocation record for this IP
     */
    public function latestGeolocation(): HasMany
    {
        return $this->hasMany(Geolocation::class)->latest();
    }

    /**
     * Get all IP data records for this IP
     */
    public function ipData(): HasMany
    {
        return $this->hasMany(IpData::class);
    }

    /**
     * Get the latest IP data record for this IP
     */
    public function latestIpData(): HasMany
    {
        return $this->hasMany(IpData::class)->latest();
    }

    /**
     * Get all blacklist records for this IP
     */
    public function blacklist(): HasMany
    {
        return $this->hasMany(Blacklist::class);
    }

    /**
     * Get current blacklist records (latest for each DNSBL service)
     */
    public function currentBlacklist(): HasMany
    {
        return $this->hasMany(Blacklist::class)
            ->whereIn('id', function ($query) {
                $query->selectRaw('MAX(id)')
                    ->from('blacklist')
                    ->where('ip_address_id', $this->id)
                    ->groupBy('dnsbl_service');
            });
    }

    /**
     * Set IP binary representation when IP address is set
     */
    public function setIpAddressAttribute($value): void
    {
        $this->attributes['ip_address'] = $value;
        $this->attributes['ip_binary'] = inet_pton($value);
    }

    /**
     * Check if IP has location mismatch with expected subnet location
     */
    public function hasLocationMismatch(): bool
    {
        $latestGeo = $this->latestGeolocation()->first();
        
        if (!$latestGeo || !$this->subnet) {
            return false;
        }

        return $latestGeo->country !== $this->subnet->expected_country ||
               $latestGeo->region !== $this->subnet->expected_region;
    }

    /**
     * Check if IP is currently blacklisted on any DNSBL
     */
    public function isBlacklisted(): bool
    {
        return $this->currentBlacklist()->where('is_listed', true)->exists();
    }

    /**
     * Check if IP is flagged as VPN or Proxy
     */
    public function isVpnOrProxy(): bool
    {
        return $this->latestIpData()
            ->where(function ($query) {
                $query->where('is_vpn', true)
                      ->orWhere('is_proxy', true);
            })
            ->exists();
    }

    /**
     * Check if IP is flagged as datacenter
     */
    public function isDatacenter(): bool
    {
        return $this->latestIpData()->where('is_datacenter', true)->exists();
    }

    /**
     * Get the latest geolocation data grouped by provider
     */
    public function getLatestGeolocationByProvider(): array
    {
        $geoData = [];
        
        $providers = $this->geolocation()
            ->select('provider')
            ->distinct()
            ->pluck('provider');

        foreach ($providers as $provider) {
            $geoData[$provider] = $this->geolocation()
                ->where('provider', $provider)
                ->latest()
                ->first();
        }

        return $geoData;
    }

    /**
     * Get the latest IP data grouped by provider
     */
    public function getLatestIpDataByProvider(): array
    {
        $ipData = [];
        
        $providers = $this->ipData()
            ->select('provider')
            ->distinct()
            ->pluck('provider');

        foreach ($providers as $provider) {
            $ipData[$provider] = $this->ipData()
                ->where('provider', $provider)
                ->latest()
                ->first();
        }

        return $ipData;
    }

    /**
     * Get latest geolocation record
     */
    public function latestGeolocationRecord(): HasOne
    {
        return $this->hasOne(Geolocation::class)->latest();
    }

    /**
     * Get latest IP data record
     */
    public function latestIpDataRecord(): HasOne
    {
        return $this->hasOne(IpData::class)->latest();
    }

    /**
     * Get risk level attribute
     */
    public function getRiskLevelAttribute(): string
    {
        $riskScore = 0;

        // Check location mismatch
        if ($this->hasLocationMismatch()) {
            $riskScore += 15;
        }

        // Check blacklist status
        if ($this->isBlacklisted()) {
            $riskScore += 30;
        }

        // Check VPN/Proxy
        if ($this->isVpnOrProxy()) {
            $riskScore += 20;
        }

        // Check datacenter
        if ($this->isDatacenter()) {
            $riskScore += 10;
        }

        // Check threat score
        $latestData = $this->latestIpDataRecord;
        if ($latestData && $latestData->threat_score) {
            $riskScore += min(25, $latestData->threat_score * 0.3);
        }

        // Determine risk level
        if ($riskScore >= 80) return 'Critical';
        if ($riskScore >= 60) return 'High';
        if ($riskScore >= 40) return 'Medium';
        if ($riskScore >= 20) return 'Moderate';
        
        return 'Low';
    }

    /**
     * Get status attribute based on various factors
     */
    public function getStatusAttribute(): string
    {
        if (!$this->is_monitored) {
            return 'unmonitored';
        }

        if ($this->isBlacklisted()) {
            return 'blacklisted';
        }

        if ($this->risk_level === 'Critical' || $this->risk_level === 'High') {
            return 'high_risk';
        }

        if ($this->hasLocationMismatch()) {
            return 'location_mismatch';
        }

        if ($this->isVpnOrProxy()) {
            return 'vpn_proxy';
        }

        return 'normal';
    }

    /**
     * Get data age in days
     */
    public function getDataAgeDaysAttribute(): ?int
    {
        if (!$this->last_updated) {
            return null;
        }

        return $this->last_updated->diffInDays(now());
    }

    /**
     * Check if IP data is stale
     */
    public function isDataStale(int $days = 7): bool
    {
        if (!$this->last_updated) {
            return true;
        }

        return $this->last_updated->addDays($days)->isPast();
    }

    /**
     * Get IP address as long integer
     */
    public function getIpLong(): int
    {
        return ip2long($this->ip_address);
    }

    /**
     * Check if IP is in private range
     */
    public function isPrivateIp(): bool
    {
        $privateRanges = [
            ['10.0.0.0', '10.255.255.255'],
            ['172.16.0.0', '172.31.255.255'],
            ['192.168.0.0', '192.168.255.255'],
        ];

        $ipLong = $this->getIpLong();
        
        foreach ($privateRanges as $range) {
            $startLong = ip2long($range[0]);
            $endLong = ip2long($range[1]);
            
            if ($ipLong >= $startLong && $ipLong <= $endLong) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get all security flags from latest data
     */
    public function getSecurityFlags(): array
    {
        $flags = [];
        $latestData = $this->latestIpDataRecord;
        
        if ($latestData) {
            $flags = $latestData->getActiveSecurityFlags();
        }

        // Add additional flags based on relationships
        if ($this->isBlacklisted()) {
            $flags[] = 'Blacklisted';
        }

        if ($this->hasLocationMismatch()) {
            $flags[] = 'Location Mismatch';
        }

        return array_unique($flags);
    }

    /**
     * Get threat score from latest data
     */
    public function getThreatScore(): ?float
    {
        $latestData = $this->latestIpDataRecord;
        return $latestData ? $latestData->threat_score : null;
    }

    /**
     * Get organization from latest data
     */
    public function getOrganization(): ?string
    {
        $latestData = $this->latestIpDataRecord;
        return $latestData ? $latestData->organization : null;
    }

    /**
     * Get current location from latest geolocation
     */
    public function getCurrentLocation(): ?string
    {
        $latestGeo = $this->latestGeolocationRecord;
        return $latestGeo ? $latestGeo->formatted_location : null;
    }

    /**
     * Scope query to monitored IPs only
     */
    public function scopeMonitored(Builder $query): Builder
    {
        return $query->where('is_monitored', true);
    }

    /**
     * Scope query to blacklisted IPs
     */
    public function scopeBlacklisted(Builder $query): Builder
    {
        return $query->whereHas('blacklist', function ($q) {
            $q->where('is_listed', true);
        });
    }

    /**
     * Scope query to VPN/Proxy IPs
     */
    public function scopeVpnProxy(Builder $query): Builder
    {
        return $query->whereHas('ipData', function ($q) {
            $q->where('is_vpn', true)->orWhere('is_proxy', true);
        });
    }

    /**
     * Scope query to datacenter IPs
     */
    public function scopeDatacenter(Builder $query): Builder
    {
        return $query->whereHas('ipData', function ($q) {
            $q->where('is_datacenter', true);
        });
    }

    /**
     * Scope query to threat IPs
     */
    public function scopeThreat(Builder $query): Builder
    {
        return $query->whereHas('ipData', function ($q) {
            $q->where('is_threat', true)->orWhere('threat_score', '>=', 40);
        });
    }

    /**
     * Scope query to IPs with location mismatch
     */
    public function scopeLocationMismatch(Builder $query): Builder
    {
        return $query->whereHas('geolocation', function ($geoQuery) {
            $geoQuery->whereHas('ipAddress.subnet', function ($subnetQuery) {
                $subnetQuery->whereRaw('geolocation.country != subnets.expected_country')
                           ->orWhereRaw('geolocation.region != subnets.expected_region');
            });
        });
    }

    /**
     * Scope query to IPs with stale data
     */
    public function scopeStaleData(Builder $query, int $days = 7): Builder
    {
        return $query->where(function ($q) use ($days) {
            $q->whereNull('last_updated')
              ->orWhere('last_updated', '<', now()->subDays($days));
        });
    }

    /**
     * Scope query to IPs by risk level
     */
    public function scopeByRiskLevel(Builder $query, string $riskLevel): Builder
    {
        // This is a simplified version - in practice you'd need to calculate risk scores
        switch (strtolower($riskLevel)) {
            case 'critical':
            case 'high':
                return $query->where(function ($q) {
                    $q->whereHas('blacklist', function ($bl) {
                        $bl->where('is_listed', true);
                    })->orWhereHas('ipData', function ($ip) {
                        $ip->where('is_threat', true)->orWhere('threat_score', '>=', 60);
                    });
                });
            case 'medium':
                return $query->whereHas('ipData', function ($q) {
                    $q->where('threat_score', '>=', 40)->where('threat_score', '<', 60);
                });
            case 'low':
            default:
                return $query->whereDoesntHave('blacklist', function ($bl) {
                    $bl->where('is_listed', true);
                })->whereDoesntHave('ipData', function ($ip) {
                    $ip->where('is_threat', true)->orWhere('threat_score', '>=', 40);
                });
        }
    }

    /**
     * Get IP address summary for display
     */
    public function getSummary(): array
    {
        return [
            'ip_address' => $this->ip_address,
            'subnet_cidr' => $this->subnet->cidr ?? 'Unknown',
            'is_monitored' => $this->is_monitored,
            'risk_level' => $this->risk_level,
            'status' => $this->status,
            'location' => $this->getCurrentLocation(),
            'organization' => $this->getOrganization(),
            'threat_score' => $this->getThreatScore(),
            'security_flags' => $this->getSecurityFlags(),
            'last_updated' => $this->last_updated,
            'data_age_days' => $this->data_age_days,
        ];
    }

    /**
     * Mark IP as updated
     */
    public function markAsUpdated(): void
    {
        $this->update(['last_updated' => now()]);
    }

    /**
     * Get IP version (4 or 6)
     */
    public function getIpVersion(): int
    {
        return filter_var($this->ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 4 : 6;
    }

    /**
     * Check if IP needs data refresh
     */
    public function needsDataRefresh(int $hours = 24): bool
    {
        if (!$this->is_monitored) {
            return false;
        }

        return $this->isDataStale($hours / 24);
    }
}

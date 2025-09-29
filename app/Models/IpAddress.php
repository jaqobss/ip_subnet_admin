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
}

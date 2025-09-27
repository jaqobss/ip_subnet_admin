<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Blacklist extends Model
{
    use HasFactory;

    protected $table = 'blacklist';

    protected $fillable = [
        'ip_address_id',
        'dnsbl_service',
        'is_listed',
        'listing_reason',
        'first_listed_at',
        'last_checked_at',
    ];

    protected $casts = [
        'is_listed' => 'boolean',
        'first_listed_at' => 'datetime',
        'last_checked_at' => 'datetime',
    ];

    /**
     * Get the IP address that owns this blacklist record
     */
    public function ipAddress(): BelongsTo
    {
        return $this->belongsTo(IpAddress::class);
    }

    /**
     * Get formatted DNSBL service name
     */
    public function getFormattedServiceNameAttribute(): string
    {
        return ucwords(str_replace(['.', '_', '-'], ' ', $this->dnsbl_service));
    }

    /**
     * Get status badge color for UI
     */
    public function getStatusColorAttribute(): string
    {
        return $this->is_listed ? 'red' : 'green';
    }

    /**
     * Get status text
     */
    public function getStatusTextAttribute(): string
    {
        return $this->is_listed ? 'Listed' : 'Clean';
    }

    /**
     * Get how long the IP has been listed (if currently listed)
     */
    public function getListedDurationAttribute(): ?string
    {
        if (!$this->is_listed || !$this->first_listed_at) {
            return null;
        }

        $duration = $this->first_listed_at->diffForHumans(null, true);
        return "Listed for {$duration}";
    }

    /**
     * Get time since last check
     */
    public function getLastCheckedHumanAttribute(): ?string
    {
        if (!$this->last_checked_at) {
            return 'Never checked';
        }

        return $this->last_checked_at->diffForHumans();
    }

    /**
     * Check if this record needs to be updated (older than specified hours)
     */
    public function needsUpdate(int $hours = 24): bool
    {
        if (!$this->last_checked_at) {
            return true;
        }

        return $this->last_checked_at->addHours($hours)->isPast();
    }

    /**
     * Get severity level based on DNSBL service reputation
     */
    public function getSeverityLevelAttribute(): string
    {
        // Map common DNSBL services to severity levels
        $severityMap = [
            'spamhaus.org' => 'High',
            'surbl.org' => 'High',
            'barracudacentral.org' => 'Medium',
            'spamcop.net' => 'Medium',
            'bl.spamcop.net' => 'Medium',
            'zen.spamhaus.org' => 'High',
            'sbl.spamhaus.org' => 'High',
            'css.spamhaus.org' => 'High',
            'pbl.spamhaus.org' => 'Low',
        ];

        foreach ($severityMap as $service => $severity) {
            if (str_contains($this->dnsbl_service, $service)) {
                return $severity;
            }
        }

        return 'Medium'; // Default severity
    }

    /**
     * Get severity color for UI
     */
    public function getSeverityColorAttribute(): string
    {
        switch ($this->severity_level) {
            case 'High':
                return 'red';
            case 'Medium':
                return 'yellow';
            case 'Low':
                return 'blue';
            default:
                return 'gray';
        }
    }

    /**
     * Scope to get only currently listed IPs
     */
    public function scopeListed($query)
    {
        return $query->where('is_listed', true);
    }

    /**
     * Scope to get records that need checking
     */
    public function scopeNeedsCheck($query, int $hours = 24)
    {
        return $query->where(function ($q) use ($hours) {
            $q->whereNull('last_checked_at')
              ->orWhere('last_checked_at', '<', now()->subHours($hours));
        });
    }
}

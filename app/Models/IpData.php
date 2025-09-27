<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpData extends Model
{
    use HasFactory;

    protected $table = 'ip_data';

    protected $fillable = [
        'ip_address_id',
        'provider',
        'company',
        'isp',
        'asn',
        'hostname',
        'abuse_contact',
        'company_type',
        'usage_type',
        'threat_score',
        'is_bot',
        'is_tor',
        'is_vpn',
        'is_proxy',
        'is_datacenter',
        'is_abuser',
        'is_robot',
        'is_threat',
    ];

    protected $casts = [
        'threat_score' => 'decimal:2',
        'is_bot' => 'boolean',
        'is_tor' => 'boolean',
        'is_vpn' => 'boolean',
        'is_proxy' => 'boolean',
        'is_datacenter' => 'boolean',
        'is_abuser' => 'boolean',
        'is_robot' => 'boolean',
        'is_threat' => 'boolean',
    ];

    /**
     * Get the IP address that owns this data record
     */
    public function ipAddress(): BelongsTo
    {
        return $this->belongsTo(IpAddress::class);
    }

    /**
     * Get threat level based on threat score
     */
    public function getThreatLevelAttribute(): string
    {
        if (!$this->threat_score) {
            return 'Unknown';
        }

        if ($this->threat_score >= 80) {
            return 'Critical';
        } elseif ($this->threat_score >= 60) {
            return 'High';
        } elseif ($this->threat_score >= 40) {
            return 'Medium';
        } elseif ($this->threat_score >= 20) {
            return 'Low';
        } else {
            return 'Minimal';
        }
    }

    /**
     * Get threat level color for UI
     */
    public function getThreatColorAttribute(): string
    {
        switch ($this->threat_level) {
            case 'Critical':
                return 'red';
            case 'High':
                return 'orange';
            case 'Medium':
                return 'yellow';
            case 'Low':
                return 'blue';
            case 'Minimal':
                return 'green';
            default:
                return 'gray';
        }
    }

    /**
     * Check if IP has any security flags set
     */
    public function hasSecurityFlags(): bool
    {
        return $this->is_bot ||
               $this->is_tor ||
               $this->is_vpn ||
               $this->is_proxy ||
               $this->is_abuser ||
               $this->is_threat;
    }

    /**
     * Get all active security flags as array
     */
    public function getActiveSecurityFlags(): array
    {
        $flags = [];
        
        if ($this->is_bot) $flags[] = 'Bot';
        if ($this->is_tor) $flags[] = 'Tor';
        if ($this->is_vpn) $flags[] = 'VPN';
        if ($this->is_proxy) $flags[] = 'Proxy';
        if ($this->is_datacenter) $flags[] = 'Datacenter';
        if ($this->is_abuser) $flags[] = 'Abuser';
        if ($this->is_robot) $flags[] = 'Robot';
        if ($this->is_threat) $flags[] = 'Threat';
        
        return $flags;
    }

    /**
     * Get organization info (company or ISP)
     */
    public function getOrganizationAttribute(): ?string
    {
        return $this->company ?: $this->isp;
    }

    /**
     * Check if this is a suspicious IP based on flags and threat score
     */
    public function isSuspicious(): bool
    {
        return $this->hasSecurityFlags() || 
               ($this->threat_score && $this->threat_score >= 40);
    }

    /**
     * Get data completeness score (0-100)
     * Based on how many fields are populated
     */
    public function getCompletenessScore(): int
    {
        $fields = [
            'company', 'isp', 'asn', 'hostname', 'abuse_contact',
            'company_type', 'usage_type', 'threat_score'
        ];
        
        $populatedFields = 0;
        foreach ($fields as $field) {
            if (!is_null($this->$field) && $this->$field !== '') {
                $populatedFields++;
            }
        }
        
        return (int) (($populatedFields / count($fields)) * 100);
    }
}

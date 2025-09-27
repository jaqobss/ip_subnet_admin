<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Geolocation extends Model
{
    use HasFactory;

    protected $table = 'geolocation';

    protected $fillable = [
        'ip_address_id',
        'provider',
        'country',
        'region',
        'city',
        'postal_code',
        'latitude',
        'longitude',
        'timezone',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
    ];

    /**
     * Get the IP address that owns this geolocation record
     */
    public function ipAddress(): BelongsTo
    {
        return $this->belongsTo(IpAddress::class);
    }

    /**
     * Get formatted location string
     */
    public function getFormattedLocationAttribute(): string
    {
        $location = '';
        
        if ($this->city) {
            $location .= $this->city;
        }
        
        if ($this->region) {
            $location .= ($location ? ', ' : '') . $this->region;
        }
        
        if ($this->country) {
            $location .= ($location ? ', ' : '') . $this->country;
        }
        
        if ($this->postal_code) {
            $location .= ' ' . $this->postal_code;
        }
        
        return $location ?: 'Unknown';
    }

    /**
     * Get coordinates as array
     */
    public function getCoordinatesAttribute(): ?array
    {
        if ($this->latitude && $this->longitude) {
            return [
                'lat' => (float) $this->latitude,
                'lng' => (float) $this->longitude,
            ];
        }
        
        return null;
    }

    /**
     * Check if this geolocation matches the expected subnet location
     */
    public function matchesExpectedLocation(): bool
    {
        $subnet = $this->ipAddress->subnet;
        
        if (!$subnet) {
            return false;
        }

        return $this->country === $subnet->expected_country &&
               $this->region === $subnet->expected_region;
    }

    /**
     * Get location accuracy score (0-100)
     * Based on how many fields are populated
     */
    public function getAccuracyScore(): int
    {
        $score = 0;
        $maxScore = 6; // country, region, city, postal_code, latitude, longitude
        
        if ($this->country) $score++;
        if ($this->region) $score++;
        if ($this->city) $score++;
        if ($this->postal_code) $score++;
        if ($this->latitude) $score++;
        if ($this->longitude) $score++;
        
        return (int) (($score / $maxScore) * 100);
    }
}

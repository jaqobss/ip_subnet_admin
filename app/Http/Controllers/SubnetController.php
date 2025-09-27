<?php

namespace App\Http\Controllers;

use App\Models\Subnet;
use App\Models\IpAddress;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class SubnetController extends Controller
{
    /**
     * Display a listing of subnets with statistics
     */
    public function index(Request $request): View
    {
        $query = Subnet::with(['ipAddresses' => function ($query) {
            $query->where('is_monitored', true);
        }]);

        // Apply filters
        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('cidr', 'like', "%{$search}%")
                  ->orWhere('expected_country', 'like', "%{$search}%")
                  ->orWhere('expected_region', 'like', "%{$search}%")
                  ->orWhere('expected_city', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('country')) {
            $query->where('expected_country', $request->get('country'));
        }

        if ($request->filled('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        // Apply sorting
        $sortBy = $request->get('sort', 'cidr');
        $sortDirection = $request->get('direction', 'asc');
        
        $allowedSorts = ['cidr', 'expected_country', 'expected_region', 'created_at', 'updated_at'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortDirection);
        }

        $subnets = $query->paginate(20)->withQueryString();

        // Calculate statistics for each subnet
        foreach ($subnets as $subnet) {
            $subnet->stats = [
                'total_ips' => $subnet->monitoredIpAddresses()->count(),
                'location_mismatch_percentage' => $subnet->getLocationMismatchPercentage(),
                'blacklisted_percentage' => $subnet->getBlacklistedPercentage(),
                'vpn_proxy_percentage' => $subnet->getVpnProxyPercentage(),
                'datacenter_percentage' => $subnet->getDatacenterPercentage(),
                'last_updated' => $subnet->ipAddresses()
                    ->whereNotNull('last_updated')
                    ->max('last_updated'),
            ];
        }

        // Get filter options
        $countries = Subnet::select('expected_country')
            ->distinct()
            ->orderBy('expected_country')
            ->pluck('expected_country');

        return view('subnets.index', compact('subnets', 'countries'));
    }

    /**
     * Show the form for creating a new subnet
     */
    public function create(): View
    {
        return view('subnets.create');
    }

    /**
     * Store a newly created subnet in storage
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cidr' => 'required|string|unique:subnets,cidr',
            'expected_country' => 'required|string|size:2',
            'expected_region' => 'required|string|max:10',
            'expected_city' => 'nullable|string|max:100',
            'expected_postal_code' => 'nullable|string|max:20',
            'description' => 'nullable|string|max:1000',
            'is_active' => 'boolean',
        ]);

        $subnet = Subnet::create($validated);

        // Generate IP addresses for the subnet
        $this->generateIpAddresses($subnet);

        return redirect()->route('subnets.index')
            ->with('success', 'Subnet created successfully and IP addresses generated.');
    }

    /**
     * Display the specified subnet with detailed statistics
     */
    public function show(Subnet $subnet): View
    {
        $subnet->load([
            'ipAddresses' => function ($query) {
                $query->where('is_monitored', true)
                      ->with(['geolocation', 'ipData', 'blacklist']);
            }
        ]);

        // Calculate detailed statistics
        $stats = [
            'total_ips' => $subnet->monitoredIpAddresses()->count(),
            'location_mismatch_count' => 0,
            'blacklisted_count' => 0,
            'vpn_proxy_count' => 0,
            'datacenter_count' => 0,
            'threat_count' => 0,
            'last_updated' => null,
        ];

        foreach ($subnet->ipAddresses as $ip) {
            if ($ip->hasLocationMismatch()) {
                $stats['location_mismatch_count']++;
            }
            if ($ip->isBlacklisted()) {
                $stats['blacklisted_count']++;
            }
            if ($ip->isVpnOrProxy()) {
                $stats['vpn_proxy_count']++;
            }
            if ($ip->isDatacenter()) {
                $stats['datacenter_count']++;
            }
            
            // Check for threat indicators
            $latestData = $ip->latestIpData()->first();
            if ($latestData && ($latestData->is_threat || ($latestData->threat_score && $latestData->threat_score >= 40))) {
                $stats['threat_count']++;
            }

            if ($ip->last_updated && (!$stats['last_updated'] || $ip->last_updated > $stats['last_updated'])) {
                $stats['last_updated'] = $ip->last_updated;
            }
        }

        // Calculate percentages
        if ($stats['total_ips'] > 0) {
            $stats['location_mismatch_percentage'] = ($stats['location_mismatch_count'] / $stats['total_ips']) * 100;
            $stats['blacklisted_percentage'] = ($stats['blacklisted_count'] / $stats['total_ips']) * 100;
            $stats['vpn_proxy_percentage'] = ($stats['vpn_proxy_count'] / $stats['total_ips']) * 100;
            $stats['datacenter_percentage'] = ($stats['datacenter_count'] / $stats['total_ips']) * 100;
            $stats['threat_percentage'] = ($stats['threat_count'] / $stats['total_ips']) * 100;
        } else {
            $stats['location_mismatch_percentage'] = 0;
            $stats['blacklisted_percentage'] = 0;
            $stats['vpn_proxy_percentage'] = 0;
            $stats['datacenter_percentage'] = 0;
            $stats['threat_percentage'] = 0;
        }

        return view('subnets.show', compact('subnet', 'stats'));
    }

    /**
     * Show the form for editing the specified subnet
     */
    public function edit(Subnet $subnet): View
    {
        return view('subnets.edit', compact('subnet'));
    }

    /**
     * Update the specified subnet in storage
     */
    public function update(Request $request, Subnet $subnet): RedirectResponse
    {
        $validated = $request->validate([
            'cidr' => ['required', 'string', Rule::unique('subnets')->ignore($subnet->id)],
            'expected_country' => 'required|string|size:2',
            'expected_region' => 'required|string|max:10',
            'expected_city' => 'nullable|string|max:100',
            'expected_postal_code' => 'nullable|string|max:20',
            'description' => 'nullable|string|max:1000',
            'is_active' => 'boolean',
        ]);

        $subnet->update($validated);

        return redirect()->route('subnets.show', $subnet)
            ->with('success', 'Subnet updated successfully.');
    }

    /**
     * Remove the specified subnet from storage
     */
    public function destroy(Subnet $subnet): RedirectResponse
    {
        $subnet->delete();

        return redirect()->route('subnets.index')
            ->with('success', 'Subnet deleted successfully.');
    }

    /**
     * Generate IP addresses for a subnet
     */
    private function generateIpAddresses(Subnet $subnet): void
    {
        // Parse CIDR notation
        [$network, $prefixLength] = explode('/', $subnet->cidr);
        
        // For now, we'll generate a sample of IPs rather than all possible IPs
        // This is more practical for large subnets
        $sampleSize = min(254, pow(2, 32 - (int)$prefixLength) - 2); // Exclude network and broadcast
        
        if ($sampleSize > 1000) {
            $sampleSize = 100; // Limit to 100 IPs for very large subnets
        }

        $networkLong = ip2long($network);
        $hostBits = 32 - (int)$prefixLength;
        
        for ($i = 1; $i <= $sampleSize; $i++) {
            $ipLong = $networkLong + $i;
            $ipAddress = long2ip($ipLong);
            
            if ($ipAddress && filter_var($ipAddress, FILTER_VALIDATE_IP)) {
                IpAddress::create([
                    'subnet_id' => $subnet->id,
                    'ip_address' => $ipAddress,
                    'is_monitored' => true,
                ]);
            }
        }
    }

    /**
     * Regenerate IP addresses for a subnet
     */
    public function regenerateIps(Subnet $subnet): RedirectResponse
    {
        // Delete existing IP addresses
        $subnet->ipAddresses()->delete();
        
        // Generate new ones
        $this->generateIpAddresses($subnet);

        return redirect()->route('subnets.show', $subnet)
            ->with('success', 'IP addresses regenerated successfully.');
    }
}

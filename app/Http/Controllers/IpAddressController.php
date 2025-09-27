<?php

namespace App\Http\Controllers;

use App\Models\IpAddress;
use App\Models\Subnet;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;

class IpAddressController extends Controller
{
    /**
     * Display a listing of IP addresses
     */
    public function index(Request $request): View
    {
        $query = IpAddress::with(['subnet', 'geolocation', 'ipData', 'blacklist']);

        // Apply filters
        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where('ip_address', 'like', "%{$search}%");
        }

        if ($request->filled('subnet_id')) {
            $query->where('subnet_id', $request->get('subnet_id'));
        }

        if ($request->filled('monitored')) {
            $query->where('is_monitored', $request->boolean('monitored'));
        }

        if ($request->filled('blacklisted')) {
            if ($request->boolean('blacklisted')) {
                $query->whereHas('blacklist', function ($q) {
                    $q->where('is_listed', true);
                });
            } else {
                $query->whereDoesntHave('blacklist', function ($q) {
                    $q->where('is_listed', true);
                });
            }
        }

        if ($request->filled('vpn_proxy')) {
            if ($request->boolean('vpn_proxy')) {
                $query->whereHas('ipData', function ($q) {
                    $q->where('is_vpn', true)->orWhere('is_proxy', true);
                });
            }
        }

        if ($request->filled('datacenter')) {
            if ($request->boolean('datacenter')) {
                $query->whereHas('ipData', function ($q) {
                    $q->where('is_datacenter', true);
                });
            }
        }

        // Apply sorting
        $sortBy = $request->get('sort', 'ip_address');
        $sortDirection = $request->get('direction', 'asc');
        
        $allowedSorts = ['ip_address', 'last_updated', 'created_at'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortDirection);
        }

        $ipAddresses = $query->paginate(50)->withQueryString();

        // Get filter options
        $subnets = Subnet::select('id', 'cidr')->orderBy('cidr')->get();

        return view('ip-addresses.index', compact('ipAddresses', 'subnets'));
    }

    /**
     * Display the specified IP address with detailed information
     */
    public function show(IpAddress $ipAddress): View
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

        // Get latest data by provider
        $latestGeolocation = $ipAddress->getLatestGeolocationByProvider();
        $latestIpData = $ipAddress->getLatestIpDataByProvider();

        // Get current blacklist status
        $currentBlacklist = $ipAddress->currentBlacklist()
            ->where('is_listed', true)
            ->get();

        // Calculate statistics
        $stats = [
            'has_location_mismatch' => $ipAddress->hasLocationMismatch(),
            'is_blacklisted' => $ipAddress->isBlacklisted(),
            'is_vpn_or_proxy' => $ipAddress->isVpnOrProxy(),
            'is_datacenter' => $ipAddress->isDatacenter(),
            'total_providers' => count(array_unique(array_merge(
                array_keys($latestGeolocation),
                array_keys($latestIpData)
            ))),
            'blacklist_count' => $currentBlacklist->count(),
        ];

        // Get threat level from latest data
        $threatLevel = 'Unknown';
        $threatScore = null;
        foreach ($latestIpData as $data) {
            if ($data->threat_score) {
                $threatScore = $data->threat_score;
                $threatLevel = $data->threat_level;
                break;
            }
        }
        $stats['threat_level'] = $threatLevel;
        $stats['threat_score'] = $threatScore;

        return view('ip-addresses.show', compact(
            'ipAddress',
            'latestGeolocation',
            'latestIpData',
            'currentBlacklist',
            'stats'
        ));
    }

    /**
     * Show historical data for an IP address
     */
    public function history(IpAddress $ipAddress, Request $request): View
    {
        $type = $request->get('type', 'geolocation');
        $provider = $request->get('provider');

        $query = null;
        $data = collect();

        switch ($type) {
            case 'geolocation':
                $query = $ipAddress->geolocation()->orderBy('created_at', 'desc');
                if ($provider) {
                    $query->where('provider', $provider);
                }
                $data = $query->paginate(20)->withQueryString();
                break;

            case 'data':
                $query = $ipAddress->ipData()->orderBy('created_at', 'desc');
                if ($provider) {
                    $query->where('provider', $provider);
                }
                $data = $query->paginate(20)->withQueryString();
                break;

            case 'blacklist':
                $service = $request->get('service');
                $query = $ipAddress->blacklist()->orderBy('created_at', 'desc');
                if ($service) {
                    $query->where('dnsbl_service', $service);
                }
                $data = $query->paginate(20)->withQueryString();
                break;
        }

        // Get available providers/services for filtering
        $providers = [];
        $services = [];
        
        if ($type === 'geolocation') {
            $providers = $ipAddress->geolocation()
                ->select('provider')
                ->distinct()
                ->orderBy('provider')
                ->pluck('provider');
        } elseif ($type === 'data') {
            $providers = $ipAddress->ipData()
                ->select('provider')
                ->distinct()
                ->orderBy('provider')
                ->pluck('provider');
        } elseif ($type === 'blacklist') {
            $services = $ipAddress->blacklist()
                ->select('dnsbl_service')
                ->distinct()
                ->orderBy('dnsbl_service')
                ->pluck('dnsbl_service');
        }

        return view('ip-addresses.history', compact(
            'ipAddress',
            'type',
            'data',
            'providers',
            'services'
        ));
    }

    /**
     * Get IP address data as JSON for API calls
     */
    public function json(IpAddress $ipAddress): JsonResponse
    {
        $ipAddress->load(['subnet', 'geolocation', 'ipData', 'blacklist']);

        $data = [
            'ip_address' => $ipAddress->ip_address,
            'subnet' => [
                'cidr' => $ipAddress->subnet->cidr,
                'expected_location' => $ipAddress->subnet->expected_location,
            ],
            'geolocation' => $ipAddress->getLatestGeolocationByProvider(),
            'data' => $ipAddress->getLatestIpDataByProvider(),
            'blacklist' => $ipAddress->currentBlacklist()
                ->where('is_listed', true)
                ->get()
                ->map(function ($bl) {
                    return [
                        'service' => $bl->dnsbl_service,
                        'reason' => $bl->listing_reason,
                        'first_listed' => $bl->first_listed_at,
                        'last_checked' => $bl->last_checked_at,
                    ];
                }),
            'statistics' => [
                'has_location_mismatch' => $ipAddress->hasLocationMismatch(),
                'is_blacklisted' => $ipAddress->isBlacklisted(),
                'is_vpn_or_proxy' => $ipAddress->isVpnOrProxy(),
                'is_datacenter' => $ipAddress->isDatacenter(),
            ],
            'last_updated' => $ipAddress->last_updated,
        ];

        return response()->json($data);
    }

    /**
     * Update IP address monitoring status
     */
    public function updateMonitoring(Request $request, IpAddress $ipAddress): JsonResponse
    {
        $validated = $request->validate([
            'is_monitored' => 'required|boolean',
        ]);

        $ipAddress->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Monitoring status updated successfully.',
            'is_monitored' => $ipAddress->is_monitored,
        ]);
    }

    /**
     * Bulk update monitoring status for multiple IPs
     */
    public function bulkUpdateMonitoring(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ip_ids' => 'required|array',
            'ip_ids.*' => 'exists:ip_addresses,id',
            'is_monitored' => 'required|boolean',
        ]);

        $updated = IpAddress::whereIn('id', $validated['ip_ids'])
            ->update(['is_monitored' => $validated['is_monitored']]);

        return response()->json([
            'success' => true,
            'message' => "Updated monitoring status for {$updated} IP addresses.",
            'updated_count' => $updated,
        ]);
    }

    /**
     * Search IP addresses with autocomplete
     */
    public function search(Request $request): JsonResponse
    {
        $query = $request->get('q', '');
        
        if (strlen($query) < 3) {
            return response()->json([]);
        }

        $results = IpAddress::where('ip_address', 'like', "%{$query}%")
            ->with('subnet:id,cidr')
            ->limit(10)
            ->get()
            ->map(function ($ip) {
                return [
                    'id' => $ip->id,
                    'ip_address' => $ip->ip_address,
                    'subnet' => $ip->subnet->cidr,
                    'is_monitored' => $ip->is_monitored,
                ];
            });

        return response()->json($results);
    }
}

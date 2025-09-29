<?php

namespace App\Http\Controllers;

use App\Models\IpAddress;
use App\Models\Subnet;
use App\Services\IpAddressService;
use App\Services\CacheService;
use App\Http\Requests\IpAddressFilterRequest;
use App\Http\Requests\BulkUpdateMonitoringRequest;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class IpAddressController extends Controller
{
    public function __construct(
        private IpAddressService $ipAddressService,
        private CacheService $cacheService
    ) {}

    /**
     * Display a listing of IP addresses
     */
    public function index(IpAddressFilterRequest $request): View
    {
        try {
            $filters = $request->getFilters();
            $perPage = $request->get('per_page', 50);

            // Try to get from cache first
            $cacheKey = $request->getFilterCacheKey();
            $ipAddresses = $this->cacheService->getIpList($cacheKey);

            if (!$ipAddresses) {
                $ipAddresses = $this->ipAddressService->searchIpAddresses($filters, $perPage);
                $this->cacheService->cacheIpList($cacheKey, $ipAddresses);
            }

            // Get subnets for filter dropdown
            $subnets = Subnet::select('id', 'cidr')->orderBy('cidr')->get();

            return view('ip-addresses.index', compact('ipAddresses', 'subnets'));
            
        } catch (\Exception $e) {
            Log::error('Error in IP address index: ' . $e->getMessage(), [
                'filters' => $request->getFilters(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return view('ip-addresses.index')
                ->with('error', 'Unable to load IP addresses. Please try again later.')
                ->with('ipAddresses', collect())
                ->with('subnets', collect());
        }
    }

    /**
     * Display the specified IP address with detailed information
     */
    public function show(IpAddress $ipAddress): View
    {
        try {
            // Try to get cached details first
            $details = $this->cacheService->getIpDetails($ipAddress->id);
            if (!$details) {
                $details = $this->ipAddressService->getIpDetails($ipAddress);
                $this->cacheService->cacheIpDetails($ipAddress->id, $details);
            }

            return view('ip-addresses.show', $details);
            
        } catch (ModelNotFoundException $e) {
            Log::warning('IP address not found', ['ip_id' => $ipAddress->id ?? 'unknown']);
            
            return redirect()->route('ip-addresses.index')
                ->withErrors(['error' => 'IP address not found.']);
                
        } catch (\Exception $e) {
            Log::error('Error showing IP address: ' . $e->getMessage(), [
                'ip_id' => $ipAddress->id ?? 'unknown',
                'trace' => $e->getTraceAsString()
            ]);
            
            return redirect()->route('ip-addresses.index')
                ->withErrors(['error' => 'Unable to load IP address details. Please try again later.']);
        }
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
    public function bulkUpdateMonitoring(BulkUpdateMonitoringRequest $request): JsonResponse
    {
        try {
            $ipIds = $request->getIpIds();
            $isMonitored = $request->getMonitoringStatus();
            
            $updated = $this->ipAddressService->bulkUpdateMonitoringStatus($ipIds, $isMonitored);
            
            // Clear related caches
            foreach ($ipIds as $ipId) {
                $this->cacheService->invalidateIpCaches($ipId);
            }
            $this->cacheService->clearSearchCaches();
            $this->cacheService->clearDashboardCaches();
            
            Log::info('Bulk monitoring status update completed', [
                'ip_count' => count($ipIds),
                'is_monitored' => $isMonitored,
                'updated_count' => $updated
            ]);

            return response()->json([
                'success' => true,
                'message' => "Updated monitoring status for {$updated} IP addresses.",
                'updated_count' => $updated,
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error in bulk monitoring update: ' . $e->getMessage(), [
                'request_data' => $request->validated(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update monitoring status. Please try again.',
            ], 500);
        }
    }

    /**
     * Search IP addresses with autocomplete
     */
    public function search(Request $request): JsonResponse
    {
        try {
            $query = $request->get('q', '');
            
            if (strlen($query) < 3) {
                return response()->json([]);
            }

            $results = $this->ipAddressService->searchForAutocomplete($query, 10);

            return response()->json($results);
            
        } catch (\Exception $e) {
            Log::error('Error in IP address search: ' . $e->getMessage(), [
                'query' => $request->get('q'),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([], 500);
        }
    }
}

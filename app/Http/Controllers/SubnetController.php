<?php

namespace App\Http\Controllers;

use App\Models\Subnet;
use App\Models\IpAddress;
use App\Services\SubnetService;
use App\Services\CacheService;
use App\Http\Requests\StoreSubnetRequest;
use App\Http\Requests\UpdateSubnetRequest;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class SubnetController extends Controller
{
    public function __construct(
        private SubnetService $subnetService,
        private CacheService $cacheService
    ) {}

    /**
     * Display a listing of subnets with statistics
     */
    public function index(Request $request): View
    {
        try {
            $filters = [
                'search' => $request->get('search'),
                'country' => $request->get('country'),
                'active' => $request->filled('active') ? $request->boolean('active') : null,
                'sort' => $request->get('sort', 'cidr'),
                'direction' => $request->get('direction', 'asc'),
            ];

            // Try to get from cache first
            $cacheKey = $this->cacheService->generateCacheKey('subnet_list', $filters);
            $subnets = $this->cacheService->getSubnetList($cacheKey);

            if (!$subnets) {
                $subnets = $this->subnetService->searchSubnets($filters, 20);
                
                // Add statistics for each subnet
                foreach ($subnets as $subnet) {
                    $cachedStats = $this->cacheService->getSubnetStats($subnet->id);
                    if ($cachedStats) {
                        $subnet->stats = $cachedStats;
                    } else {
                        $subnet->stats = $this->subnetService->getSubnetStatistics($subnet);
                        $this->cacheService->cacheSubnetStats($subnet->id, $subnet->stats);
                    }
                }

                $this->cacheService->cacheSubnetList($cacheKey, $subnets);
            }

            // Get countries for filter dropdown
            $countries = $this->cacheService->getCountryList();
            if (!$countries) {
                $countries = $this->subnetService->getAvailableCountries()->toArray();
                $this->cacheService->cacheCountryList($countries);
            }

            return view('subnets.index', compact('subnets', 'countries'));
            
        } catch (\Exception $e) {
            Log::error('Error in subnet index: ' . $e->getMessage(), [
                'request' => $request->all(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return view('subnets.index')
                ->with('error', 'Unable to load subnets. Please try again later.')
                ->with('subnets', collect())
                ->with('countries', collect());
        }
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
    public function store(StoreSubnetRequest $request): RedirectResponse
    {
        try {
            $subnet = $this->subnetService->createSubnet($request->validated());
            
            // Clear related caches
            $this->cacheService->clearSearchCaches();
            $this->cacheService->clearDashboardCaches();
            
            Log::info('Subnet created successfully', ['subnet_id' => $subnet->id, 'cidr' => $subnet->cidr]);
            
            return redirect()->route('subnets.index')
                ->with('success', 'Subnet created successfully and IP addresses generated.');
                
        } catch (\InvalidArgumentException $e) {
            Log::warning('Invalid subnet creation attempt', [
                'data' => $request->validated(),
                'error' => $e->getMessage()
            ]);
            
            return back()
                ->withInput()
                ->withErrors(['cidr' => $e->getMessage()]);
                
        } catch (\Exception $e) {
            Log::error('Error creating subnet: ' . $e->getMessage(), [
                'data' => $request->validated(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return back()
                ->withInput()
                ->withErrors(['error' => 'Failed to create subnet. Please try again.']);
        }
    }

    /**
     * Display the specified subnet with detailed statistics
     */
    public function show(Subnet $subnet): View
    {
        try {
            // Try to get cached statistics first
            $stats = $this->cacheService->getSubnetStats($subnet->id);
            if (!$stats) {
                $stats = $this->subnetService->getSubnetStatistics($subnet);
                $this->cacheService->cacheSubnetStats($subnet->id, $stats);
            }

            // Get performance metrics
            $performanceMetrics = $this->cacheService->getPerformanceMetrics($subnet->id);
            if (!$performanceMetrics) {
                $performanceMetrics = $this->subnetService->getPerformanceMetrics($subnet);
                $this->cacheService->cachePerformanceMetrics($subnet->id, $performanceMetrics);
            }

            // Load subnet with relationships for display
            $subnet->load([
                'ipAddresses' => function ($query) {
                    $query->where('is_monitored', true)
                          ->with(['geolocation', 'ipData', 'blacklist'])
                          ->limit(50); // Limit for performance
                }
            ]);

            return view('subnets.show', compact('subnet', 'stats', 'performanceMetrics'));
            
        } catch (ModelNotFoundException $e) {
            Log::warning('Subnet not found', ['subnet_id' => $subnet->id ?? 'unknown']);
            
            return redirect()->route('subnets.index')
                ->withErrors(['error' => 'Subnet not found.']);
                
        } catch (\Exception $e) {
            Log::error('Error showing subnet: ' . $e->getMessage(), [
                'subnet_id' => $subnet->id ?? 'unknown',
                'trace' => $e->getTraceAsString()
            ]);
            
            return redirect()->route('subnets.index')
                ->withErrors(['error' => 'Unable to load subnet details. Please try again later.']);
        }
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
    public function update(UpdateSubnetRequest $request, Subnet $subnet): RedirectResponse
    {
        try {
            $updatedSubnet = $this->subnetService->updateSubnet($subnet, $request->validated());
            
            // Clear related caches
            $this->cacheService->invalidateSubnetCaches($subnet->id);
            $this->cacheService->clearSearchCaches();
            $this->cacheService->clearDashboardCaches();
            
            $message = 'Subnet updated successfully.';
            if ($request->hasCidrChanged()) {
                $message .= ' IP addresses have been regenerated due to CIDR change.';
            }
            
            Log::info('Subnet updated successfully', [
                'subnet_id' => $subnet->id,
                'cidr_changed' => $request->hasCidrChanged()
            ]);
            
            return redirect()->route('subnets.show', $updatedSubnet)
                ->with('success', $message);
                
        } catch (\InvalidArgumentException $e) {
            Log::warning('Invalid subnet update attempt', [
                'subnet_id' => $subnet->id,
                'data' => $request->validated(),
                'error' => $e->getMessage()
            ]);
            
            return back()
                ->withInput()
                ->withErrors(['cidr' => $e->getMessage()]);
                
        } catch (\Exception $e) {
            Log::error('Error updating subnet: ' . $e->getMessage(), [
                'subnet_id' => $subnet->id,
                'data' => $request->validated(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return back()
                ->withInput()
                ->withErrors(['error' => 'Failed to update subnet. Please try again.']);
        }
    }

    /**
     * Remove the specified subnet from storage
     */
    public function destroy(Subnet $subnet): RedirectResponse
    {
        try {
            $subnetCidr = $subnet->cidr;
            $this->subnetService->deleteSubnet($subnet);
            
            // Clear related caches
            $this->cacheService->invalidateSubnetCaches($subnet->id);
            $this->cacheService->clearSearchCaches();
            $this->cacheService->clearDashboardCaches();
            
            Log::info('Subnet deleted successfully', ['subnet_cidr' => $subnetCidr]);
            
            return redirect()->route('subnets.index')
                ->with('success', 'Subnet deleted successfully.');
                
        } catch (\Exception $e) {
            Log::error('Error deleting subnet: ' . $e->getMessage(), [
                'subnet_id' => $subnet->id,
                'trace' => $e->getTraceAsString()
            ]);
            
            return back()
                ->withErrors(['error' => 'Failed to delete subnet. Please try again.']);
        }
    }

    /**
     * Regenerate IP addresses for a subnet
     */
    public function regenerateIps(Subnet $subnet): RedirectResponse
    {
        try {
            $generatedCount = $this->subnetService->regenerateIpAddresses($subnet);
            
            // Clear related caches
            $this->cacheService->invalidateSubnetCaches($subnet->id);
            $this->cacheService->clearSearchCaches();
            $this->cacheService->clearDashboardCaches();
            
            Log::info('IP addresses regenerated successfully', [
                'subnet_id' => $subnet->id,
                'generated_count' => $generatedCount
            ]);
            
            return redirect()->route('subnets.show', $subnet)
                ->with('success', "IP addresses regenerated successfully. Generated {$generatedCount} IP addresses.");
                
        } catch (\Exception $e) {
            Log::error('Error regenerating IP addresses: ' . $e->getMessage(), [
                'subnet_id' => $subnet->id,
                'trace' => $e->getTraceAsString()
            ]);
            
            return back()
                ->withErrors(['error' => 'Failed to regenerate IP addresses. Please try again.']);
        }
    }
}

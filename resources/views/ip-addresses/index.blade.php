@extends('layouts.app')

@section('title', '- IP Addresses')

@section('header')
<div class="flex items-center justify-between">
    <div>
        <h1 class="text-3xl font-bold leading-tight text-gray-900">IP Addresses</h1>
        <p class="mt-2 text-sm text-gray-600">Monitor and analyze individual IP addresses</p>
    </div>
</div>
@endsection

@section('content')
<div x-data="bulkActions()">
    <!-- Filters -->
    <div class="card mb-6">
        <div class="card-body">
            <form method="GET" class="grid grid-cols-1 gap-4 sm:grid-cols-6">
                <div>
                    <label for="search" class="block text-sm font-medium text-gray-700">Search IP</label>
                    <input type="text" name="search" id="search" value="{{ request('search') }}" 
                           placeholder="192.168.1.1" 
                           class="form-input mt-1">
                </div>
                <div>
                    <label for="subnet_id" class="block text-sm font-medium text-gray-700">Subnet</label>
                    <select name="subnet_id" id="subnet_id" class="form-select mt-1">
                        <option value="">All Subnets</option>
                        @foreach($subnets as $subnet)
                        <option value="{{ $subnet->id }}" {{ request('subnet_id') == $subnet->id ? 'selected' : '' }}>
                            {{ $subnet->cidr }}
                        </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="monitored" class="block text-sm font-medium text-gray-700">Monitoring</label>
                    <select name="monitored" id="monitored" class="form-select mt-1">
                        <option value="">All</option>
                        <option value="1" {{ request('monitored') === '1' ? 'selected' : '' }}>Monitored</option>
                        <option value="0" {{ request('monitored') === '0' ? 'selected' : '' }}>Not Monitored</option>
                    </select>
                </div>
                <div>
                    <label for="blacklisted" class="block text-sm font-medium text-gray-700">Blacklisted</label>
                    <select name="blacklisted" id="blacklisted" class="form-select mt-1">
                        <option value="">All</option>
                        <option value="1" {{ request('blacklisted') === '1' ? 'selected' : '' }}>Blacklisted</option>
                        <option value="0" {{ request('blacklisted') === '0' ? 'selected' : '' }}>Clean</option>
                    </select>
                </div>
                <div>
                    <label for="vpn_proxy" class="block text-sm font-medium text-gray-700">VPN/Proxy</label>
                    <select name="vpn_proxy" id="vpn_proxy" class="form-select mt-1">
                        <option value="">All</option>
                        <option value="1" {{ request('vpn_proxy') === '1' ? 'selected' : '' }}>VPN/Proxy</option>
                    </select>
                </div>
                <div class="flex items-end space-x-2">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="{{ route('ip-addresses.index') }}" class="btn btn-outline">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Bulk Actions -->
    <div x-show="selectedItems.length > 0" x-transition class="card mb-6 bg-primary-50 border-primary-200">
        <div class="card-body">
            <div class="flex items-center justify-between">
                <div class="flex items-center">
                    <span class="text-sm font-medium text-primary-900">
                        <span x-text="selectedItems.length"></span> IP(s) selected
                    </span>
                </div>
                <div class="flex space-x-2">
                    <button @click="bulkUpdateMonitoring(true)" class="btn btn-success btn-sm">
                        Enable Monitoring
                    </button>
                    <button @click="bulkUpdateMonitoring(false)" class="btn btn-secondary btn-sm">
                        Disable Monitoring
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- IP Addresses Table -->
    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-medium text-gray-900">
                IP Addresses ({{ $ipAddresses->total() }})
            </h3>
        </div>
        <div class="overflow-hidden">
            @if($ipAddresses->count() > 0)
            <table class="table">
                <thead class="table-header">
                    <tr>
                        <th class="table-header-cell w-4">
                            <input type="checkbox" x-model="selectAll" @change="toggleAll()" 
                                   class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-gray-300 rounded">
                        </th>
                        <th class="table-header-cell">
                            <a href="{{ request()->fullUrlWithQuery(['sort' => 'ip_address', 'direction' => request('sort') === 'ip_address' && request('direction') === 'asc' ? 'desc' : 'asc']) }}" 
                               class="group inline-flex">
                                IP Address
                                <span class="ml-2 flex-none rounded text-gray-400 group-hover:text-gray-500">
                                    <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </span>
                            </a>
                        </th>
                        <th class="table-header-cell">Subnet</th>
                        <th class="table-header-cell">Location</th>
                        <th class="table-header-cell">Status</th>
                        <th class="table-header-cell">Security Flags</th>
                        <th class="table-header-cell">
                            <a href="{{ request()->fullUrlWithQuery(['sort' => 'last_updated', 'direction' => request('sort') === 'last_updated' && request('direction') === 'asc' ? 'desc' : 'asc']) }}" 
                               class="group inline-flex">
                                Last Updated
                                <span class="ml-2 flex-none rounded text-gray-400 group-hover:text-gray-500">
                                    <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </span>
                            </a>
                        </th>
                        <th class="table-header-cell">Actions</th>
                    </tr>
                </thead>
                <tbody class="table-body">
                    @foreach($ipAddresses as $ip)
                    <tr>
                        <td class="table-cell">
                            <input type="checkbox" name="bulk_ids[]" value="{{ $ip->id }}" 
                                   x-model="selectedItems" @change="updateSelectAll()"
                                   class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-gray-300 rounded">
                        </td>
                        <td class="table-cell">
                            <div class="flex items-center">
                                <a href="{{ route('ip-addresses.show', $ip) }}" class="text-sm font-medium text-primary-600 hover:text-primary-500">
                                    {{ $ip->ip_address }}
                                </a>
                                @if(!$ip->is_monitored)
                                <span class="ml-2 badge badge-gray">Not Monitored</span>
                                @endif
                            </div>
                        </td>
                        <td class="table-cell">
                            <a href="{{ route('subnets.show', $ip->subnet) }}" class="text-sm text-gray-600 hover:text-gray-900">
                                {{ $ip->subnet->cidr }}
                            </a>
                        </td>
                        <td class="table-cell">
                            @php
                                $latestGeo = $ip->geolocation()->latest()->first();
                            @endphp
                            @if($latestGeo)
                            <div class="text-sm text-gray-900">
                                {{ $latestGeo->city ? $latestGeo->city . ', ' : '' }}{{ $latestGeo->country }}
                            </div>
                            <div class="text-xs text-gray-500">{{ $latestGeo->provider }}</div>
                            @else
                            <span class="text-sm text-gray-500">No data</span>
                            @endif
                        </td>
                        <td class="table-cell">
                            <div class="flex flex-col space-y-1">
                                @php
                                    $isBlacklisted = $ip->blacklist()->where('is_listed', true)->exists();
                                    $hasLocationMismatch = $latestGeo && $ip->subnet && 
                                        ($latestGeo->country !== $ip->subnet->expected_country || 
                                         $latestGeo->region !== $ip->subnet->expected_region);
                                @endphp
                                
                                @if($isBlacklisted)
                                <span class="badge badge-danger">Blacklisted</span>
                                @endif
                                
                                @if($hasLocationMismatch)
                                <span class="badge badge-warning">Location Mismatch</span>
                                @endif
                                
                                @if(!$isBlacklisted && !$hasLocationMismatch)
                                <span class="badge badge-success">Clean</span>
                                @endif
                            </div>
                        </td>
                        <td class="table-cell">
                            @php
                                $latestData = $ip->ipData()->latest()->first();
                                $flags = [];
                                if ($latestData) {
                                    if ($latestData->is_vpn) $flags[] = 'VPN';
                                    if ($latestData->is_proxy) $flags[] = 'Proxy';
                                    if ($latestData->is_datacenter) $flags[] = 'Datacenter';
                                    if ($latestData->is_bot) $flags[] = 'Bot';
                                    if ($latestData->is_tor) $flags[] = 'Tor';
                                    if ($latestData->is_threat) $flags[] = 'Threat';
                                }
                            @endphp
                            
                            @if(count($flags) > 0)
                            <div class="flex flex-wrap gap-1">
                                @foreach(array_slice($flags, 0, 2) as $flag)
                                <span class="badge badge-warning">{{ $flag }}</span>
                                @endforeach
                                @if(count($flags) > 2)
                                <span class="badge badge-gray">+{{ count($flags) - 2 }}</span>
                                @endif
                            </div>
                            @else
                            <span class="text-sm text-gray-500">None</span>
                            @endif
                        </td>
                        <td class="table-cell">
                            @if($ip->last_updated)
                            <span class="text-sm text-gray-900">{{ $ip->last_updated->format('M j, H:i') }}</span>
                            @else
                            <span class="text-sm text-gray-500">Never</span>
                            @endif
                        </td>
                        <td class="table-cell">
                            <div class="flex space-x-2">
                                <a href="{{ route('ip-addresses.show', $ip) }}" class="text-primary-600 hover:text-primary-500">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                    </svg>
                                </a>
                                <a href="{{ route('ip-addresses.history', $ip) }}" class="text-gray-600 hover:text-gray-500">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @else
            <div class="text-center py-12">
                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                </svg>
                <h3 class="mt-2 text-sm font-medium text-gray-900">No IP addresses found</h3>
                <p class="mt-1 text-sm text-gray-500">Try adjusting your search criteria or add some subnets first.</p>
            </div>
            @endif
        </div>
    </div>

    <!-- Pagination -->
    @if($ipAddresses->hasPages())
    <div class="mt-6">
        {{ $ipAddresses->links() }}
    </div>
    @endif
</div>
@endsection

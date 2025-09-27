@extends('layouts.app')

@section('title', '- Subnets')

@section('header')
<div class="flex items-center justify-between">
    <div>
        <h1 class="text-3xl font-bold leading-tight text-gray-900">Subnets</h1>
        <p class="mt-2 text-sm text-gray-600">Manage and monitor your network subnets</p>
    </div>
    <div class="flex space-x-3">
        <a href="{{ route('subnets.create') }}" class="btn btn-primary">
            <svg class="-ml-1 mr-2 h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
            </svg>
            Add Subnet
        </a>
    </div>
</div>
@endsection

@section('content')
<!-- Filters -->
<div class="card mb-6">
    <div class="card-body">
        <form method="GET" class="grid grid-cols-1 gap-4 sm:grid-cols-4">
            <div>
                <label for="search" class="block text-sm font-medium text-gray-700">Search</label>
                <input type="text" name="search" id="search" value="{{ request('search') }}" 
                       placeholder="CIDR, country, region, city..." 
                       class="form-input mt-1">
            </div>
            <div>
                <label for="country" class="block text-sm font-medium text-gray-700">Country</label>
                <select name="country" id="country" class="form-select mt-1">
                    <option value="">All Countries</option>
                    @foreach($countries as $country)
                    <option value="{{ $country }}" {{ request('country') === $country ? 'selected' : '' }}>
                        {{ $country }}
                    </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="active" class="block text-sm font-medium text-gray-700">Status</label>
                <select name="active" id="active" class="form-select mt-1">
                    <option value="">All</option>
                    <option value="1" {{ request('active') === '1' ? 'selected' : '' }}>Active</option>
                    <option value="0" {{ request('active') === '0' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>
            <div class="flex items-end space-x-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('subnets.index') }}" class="btn btn-outline">Clear</a>
            </div>
        </form>
    </div>
</div>

<!-- Subnets Table -->
<div class="card">
    <div class="card-header">
        <h3 class="text-lg font-medium text-gray-900">
            Subnets ({{ $subnets->total() }})
        </h3>
    </div>
    <div class="overflow-hidden">
        @if($subnets->count() > 0)
        <table class="table">
            <thead class="table-header">
                <tr>
                    <th class="table-header-cell">
                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'cidr', 'direction' => request('sort') === 'cidr' && request('direction') === 'asc' ? 'desc' : 'asc']) }}" 
                           class="group inline-flex">
                            Subnet & Expected Location
                            <span class="ml-2 flex-none rounded text-gray-400 group-hover:text-gray-500">
                                <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </a>
                    </th>
                    <th class="table-header-cell">Total IPs</th>
                    <th class="table-header-cell">Location Mismatch</th>
                    <th class="table-header-cell">Blacklisted</th>
                    <th class="table-header-cell">VPN/Proxy</th>
                    <th class="table-header-cell">Datacenter</th>
                    <th class="table-header-cell">
                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'updated_at', 'direction' => request('sort') === 'updated_at' && request('direction') === 'asc' ? 'desc' : 'asc']) }}" 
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
                @foreach($subnets as $subnet)
                <tr>
                    <td class="table-cell">
                        <div>
                            <div class="flex items-center">
                                <a href="{{ route('subnets.show', $subnet) }}" class="text-sm font-medium text-primary-600 hover:text-primary-500">
                                    {{ $subnet->cidr }}
                                </a>
                                @if(!$subnet->is_active)
                                <span class="ml-2 badge badge-gray">Inactive</span>
                                @endif
                            </div>
                            <div class="text-sm text-gray-500">{{ $subnet->expected_location }}</div>
                        </div>
                    </td>
                    <td class="table-cell">
                        <span class="text-sm font-medium text-gray-900">{{ number_format($subnet->stats['total_ips']) }}</span>
                    </td>
                    <td class="table-cell">
                        @if($subnet->stats['location_mismatch_percentage'] > 0)
                        <div class="flex items-center">
                            <span class="text-sm font-medium text-danger-600">
                                {{ number_format($subnet->stats['location_mismatch_percentage'], 1) }}%
                            </span>
                        </div>
                        @else
                        <span class="text-sm text-gray-500">0%</span>
                        @endif
                    </td>
                    <td class="table-cell">
                        @if($subnet->stats['blacklisted_percentage'] > 0)
                        <div class="flex items-center">
                            <span class="text-sm font-medium text-danger-600">
                                {{ number_format($subnet->stats['blacklisted_percentage'], 1) }}%
                            </span>
                        </div>
                        @else
                        <span class="text-sm text-gray-500">0%</span>
                        @endif
                    </td>
                    <td class="table-cell">
                        @if($subnet->stats['vpn_proxy_percentage'] > 0)
                        <div class="flex items-center">
                            <span class="text-sm font-medium text-warning-600">
                                {{ number_format($subnet->stats['vpn_proxy_percentage'], 1) }}%
                            </span>
                        </div>
                        @else
                        <span class="text-sm text-gray-500">0%</span>
                        @endif
                    </td>
                    <td class="table-cell">
                        @if($subnet->stats['datacenter_percentage'] > 0)
                        <div class="flex items-center">
                            <span class="text-sm font-medium text-primary-600">
                                {{ number_format($subnet->stats['datacenter_percentage'], 1) }}%
                            </span>
                        </div>
                        @else
                        <span class="text-sm text-gray-500">0%</span>
                        @endif
                    </td>
                    <td class="table-cell">
                        @if($subnet->stats['last_updated'])
                        <span class="text-sm text-gray-900">{{ $subnet->stats['last_updated']->format('M j, Y H:i') }}</span>
                        @else
                        <span class="text-sm text-gray-500">Never</span>
                        @endif
                    </td>
                    <td class="table-cell">
                        <div class="flex space-x-2">
                            <a href="{{ route('subnets.show', $subnet) }}" class="text-primary-600 hover:text-primary-500">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                </svg>
                            </a>
                            <a href="{{ route('subnets.edit', $subnet) }}" class="text-gray-600 hover:text-gray-500">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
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
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14-7H5m14 14H5"></path>
            </svg>
            <h3 class="mt-2 text-sm font-medium text-gray-900">No subnets found</h3>
            <p class="mt-1 text-sm text-gray-500">Get started by creating a new subnet.</p>
            <div class="mt-6">
                <a href="{{ route('subnets.create') }}" class="btn btn-primary">
                    <svg class="-ml-1 mr-2 h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                    </svg>
                    Add Subnet
                </a>
            </div>
        </div>
        @endif
    </div>
</div>

<!-- Pagination -->
@if($subnets->hasPages())
<div class="mt-6">
    {{ $subnets->links() }}
</div>
@endif
@endsection

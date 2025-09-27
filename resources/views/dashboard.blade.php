@extends('layouts.app')

@section('title', '- Dashboard')

@section('header')
<div class="flex items-center justify-between">
    <h1 class="text-3xl font-bold leading-tight text-gray-900">Dashboard</h1>
    <div class="flex space-x-3">
        <span class="text-sm text-gray-500">Last updated: <span id="last-updated">{{ now()->format('H:i:s') }}</span></span>
    </div>
</div>
@endsection

@section('content')
<div x-data="dashboard()">
    <!-- Overview Stats -->
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4 mb-8">
        <!-- Total Subnets -->
        <div class="card">
            <div class="card-body">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex h-8 w-8 items-center justify-center rounded-md bg-primary-500 text-white">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14-7H5m14 14H5"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-5 w-0 flex-1">
                        <dl>
                            <dt class="text-sm font-medium text-gray-500 truncate">Total Subnets</dt>
                            <dd class="text-lg font-medium text-gray-900">{{ number_format($totalSubnets) }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <!-- Total IPs -->
        <div class="card">
            <div class="card-body">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex h-8 w-8 items-center justify-center rounded-md bg-success-500 text-white">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-5 w-0 flex-1">
                        <dl>
                            <dt class="text-sm font-medium text-gray-500 truncate">Monitored IPs</dt>
                            <dd class="text-lg font-medium text-gray-900">{{ number_format($totalIps) }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <!-- Blacklisted IPs -->
        <div class="card">
            <div class="card-body">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex h-8 w-8 items-center justify-center rounded-md bg-danger-500 text-white">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-5 w-0 flex-1">
                        <dl>
                            <dt class="text-sm font-medium text-gray-500 truncate">Blacklisted IPs</dt>
                            <dd class="text-lg font-medium text-gray-900">{{ number_format($totalBlacklisted) }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <!-- Blacklist Percentage -->
        <div class="card">
            <div class="card-body">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex h-8 w-8 items-center justify-center rounded-md bg-warning-500 text-white">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-5 w-0 flex-1">
                        <dl>
                            <dt class="text-sm font-medium text-gray-500 truncate">Blacklist Rate</dt>
                            <dd class="text-lg font-medium text-gray-900">
                                {{ $totalIps > 0 ? number_format(($totalBlacklisted / $totalIps) * 100, 1) : 0 }}%
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="grid grid-cols-1 gap-8 lg:grid-cols-2">
        <!-- Recent Activity -->
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-medium text-gray-900">Recent Activity</h3>
                <p class="mt-1 text-sm text-gray-500">Recently updated IP addresses</p>
            </div>
            <div class="card-body">
                @if($recentlyUpdated->count() > 0)
                <div class="flow-root">
                    <ul class="-mb-8">
                        @foreach($recentlyUpdated as $index => $ip)
                        <li>
                            <div class="relative pb-8">
                                @if(!$loop->last)
                                <span class="absolute top-4 left-4 -ml-px h-full w-0.5 bg-gray-200" aria-hidden="true"></span>
                                @endif
                                <div class="relative flex space-x-3">
                                    <div>
                                        <span class="h-8 w-8 rounded-full bg-primary-500 flex items-center justify-center ring-8 ring-white">
                                            <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                        </span>
                                    </div>
                                    <div class="min-w-0 flex-1 pt-1.5 flex justify-between space-x-4">
                                        <div>
                                            <p class="text-sm text-gray-500">
                                                <a href="{{ route('ip-addresses.show', $ip) }}" class="font-medium text-gray-900 hover:text-primary-600">
                                                    {{ $ip->ip_address }}
                                                </a>
                                                updated
                                            </p>
                                            <p class="text-xs text-gray-400">Subnet: {{ $ip->subnet->cidr }}</p>
                                        </div>
                                        <div class="text-right text-sm whitespace-nowrap text-gray-500">
                                            {{ $ip->last_updated->diffForHumans() }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </li>
                        @endforeach
                    </ul>
                </div>
                @else
                <div class="text-center py-6">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                    <h3 class="mt-2 text-sm font-medium text-gray-900">No recent activity</h3>
                    <p class="mt-1 text-sm text-gray-500">No IP addresses have been updated recently.</p>
                </div>
                @endif
            </div>
        </div>

        <!-- Problematic Subnets -->
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-medium text-gray-900">Problematic Subnets</h3>
                <p class="mt-1 text-sm text-gray-500">Subnets with highest blacklist/VPN rates</p>
            </div>
            <div class="card-body">
                @if($problematicSubnets->count() > 0)
                <div class="space-y-4">
                    @foreach($problematicSubnets as $subnet)
                    <div class="flex items-center justify-between">
                        <div class="flex-1 min-w-0">
                            <a href="{{ route('subnets.show', $subnet) }}" class="text-sm font-medium text-gray-900 hover:text-primary-600 truncate">
                                {{ $subnet->cidr }}
                            </a>
                            <p class="text-xs text-gray-500">{{ $subnet->expected_location }}</p>
                        </div>
                        <div class="flex space-x-2">
                            @if($subnet->blacklisted_percentage > 0)
                            <span class="badge badge-danger">
                                {{ number_format($subnet->blacklisted_percentage, 1) }}% Blacklisted
                            </span>
                            @endif
                            @if($subnet->vpn_proxy_percentage > 0)
                            <span class="badge badge-warning">
                                {{ number_format($subnet->vpn_proxy_percentage, 1) }}% VPN/Proxy
                            </span>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
                @else
                <div class="text-center py-6">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <h3 class="mt-2 text-sm font-medium text-gray-900">All subnets look good</h3>
                    <p class="mt-1 text-sm text-gray-500">No problematic subnets detected.</p>
                </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Additional Stats Grid -->
    <div class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-3">
        <!-- Geographic Distribution -->
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-medium text-gray-900">Geographic Distribution</h3>
            </div>
            <div class="card-body">
                @if($geographicDistribution->count() > 0)
                <div class="space-y-3">
                    @foreach($geographicDistribution->take(8) as $geo)
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-900">{{ $geo->country }}</span>
                        <span class="text-sm font-medium text-gray-600">{{ number_format($geo->ip_count) }}</span>
                    </div>
                    @endforeach
                </div>
                @else
                <p class="text-sm text-gray-500">No geographic data available</p>
                @endif
            </div>
        </div>

        <!-- Provider Stats -->
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-medium text-gray-900">Data Providers</h3>
            </div>
            <div class="card-body">
                <div class="space-y-4">
                    <div>
                        <h4 class="text-sm font-medium text-gray-700">Geolocation</h4>
                        <div class="mt-2 space-y-1">
                            @foreach($providerStats['geolocation'] as $provider)
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">{{ $provider->provider }}</span>
                                <span class="font-medium">{{ number_format($provider->count) }}</span>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <h4 class="text-sm font-medium text-gray-700">IP Data</h4>
                        <div class="mt-2 space-y-1">
                            @foreach($providerStats['data'] as $provider)
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">{{ $provider->provider }}</span>
                                <span class="font-medium">{{ number_format($provider->count) }}</span>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Security Overview -->
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-medium text-gray-900">Security Overview</h3>
            </div>
            <div class="card-body">
                @if($securityFlags)
                <div class="space-y-3">
                    @if($securityFlags->bot_count > 0)
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-900">Bot IPs</span>
                        <span class="badge badge-warning">{{ number_format($securityFlags->bot_count) }}</span>
                    </div>
                    @endif
                    @if($securityFlags->tor_count > 0)
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-900">Tor IPs</span>
                        <span class="badge badge-danger">{{ number_format($securityFlags->tor_count) }}</span>
                    </div>
                    @endif
                    @if($securityFlags->vpn_count > 0)
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-900">VPN IPs</span>
                        <span class="badge badge-warning">{{ number_format($securityFlags->vpn_count) }}</span>
                    </div>
                    @endif
                    @if($securityFlags->proxy_count > 0)
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-900">Proxy IPs</span>
                        <span class="badge badge-warning">{{ number_format($securityFlags->proxy_count) }}</span>
                    </div>
                    @endif
                    @if($securityFlags->datacenter_count > 0)
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-900">Datacenter IPs</span>
                        <span class="badge badge-info">{{ number_format($securityFlags->datacenter_count) }}</span>
                    </div>
                    @endif
                    @if($securityFlags->threat_count > 0)
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-900">Threat IPs</span>
                        <span class="badge badge-danger">{{ number_format($securityFlags->threat_count) }}</span>
                    </div>
                    @endif
                </div>
                @else
                <p class="text-sm text-gray-500">No security data available</p>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Update timestamp every minute
    setInterval(() => {
        document.getElementById('last-updated').textContent = new Date().toLocaleTimeString();
    }, 60000);
</script>
@endpush

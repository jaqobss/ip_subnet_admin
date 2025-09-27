@extends('layouts.app')

@section('title', '- Add Subnet')

@section('header')
<div class="flex items-center justify-between">
    <div>
        <h1 class="text-3xl font-bold leading-tight text-gray-900">Add Subnet</h1>
        <p class="mt-2 text-sm text-gray-600">Create a new subnet for monitoring</p>
    </div>
    <div>
        <a href="{{ route('subnets.index') }}" class="btn btn-outline">
            <svg class="-ml-1 mr-2 h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
            </svg>
            Back to Subnets
        </a>
    </div>
</div>
@endsection

@section('content')
<div class="max-w-2xl">
    <form action="{{ route('subnets.store') }}" method="POST" class="space-y-6">
        @csrf
        
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-medium text-gray-900">Subnet Information</h3>
                <p class="mt-1 text-sm text-gray-500">Basic subnet configuration</p>
            </div>
            <div class="card-body space-y-6">
                <!-- CIDR -->
                <div>
                    <label for="cidr" class="block text-sm font-medium text-gray-700">CIDR Notation *</label>
                    <input type="text" name="cidr" id="cidr" value="{{ old('cidr') }}" 
                           placeholder="e.g., 172.16.0.0/24" 
                           class="form-input mt-1 @error('cidr') border-red-300 @enderror" required>
                    @error('cidr')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-2 text-sm text-gray-500">Enter the subnet in CIDR notation (e.g., 192.168.1.0/24)</p>
                </div>

                <!-- Description -->
                <div>
                    <label for="description" class="block text-sm font-medium text-gray-700">Description</label>
                    <textarea name="description" id="description" rows="3" 
                              class="form-textarea mt-1 @error('description') border-red-300 @enderror" 
                              placeholder="Optional description of this subnet">{{ old('description') }}</textarea>
                    @error('description')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Active Status -->
                <div class="flex items-center">
                    <input type="checkbox" name="is_active" id="is_active" value="1" 
                           {{ old('is_active', true) ? 'checked' : '' }}
                           class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-gray-300 rounded">
                    <label for="is_active" class="ml-2 block text-sm text-gray-900">
                        Active subnet (enable monitoring)
                    </label>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-medium text-gray-900">Expected Location</h3>
                <p class="mt-1 text-sm text-gray-500">Define the expected geographic location for this subnet</p>
            </div>
            <div class="card-body space-y-6">
                <!-- Country -->
                <div>
                    <label for="expected_country" class="block text-sm font-medium text-gray-700">Country Code *</label>
                    <input type="text" name="expected_country" id="expected_country" value="{{ old('expected_country') }}" 
                           placeholder="e.g., US" maxlength="2" 
                           class="form-input mt-1 @error('expected_country') border-red-300 @enderror" required>
                    @error('expected_country')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-2 text-sm text-gray-500">2-letter ISO 3166-1 country code (e.g., US, GB, DE)</p>
                </div>

                <!-- Region -->
                <div>
                    <label for="expected_region" class="block text-sm font-medium text-gray-700">Region Code *</label>
                    <input type="text" name="expected_region" id="expected_region" value="{{ old('expected_region') }}" 
                           placeholder="e.g., TX" maxlength="10" 
                           class="form-input mt-1 @error('expected_region') border-red-300 @enderror" required>
                    @error('expected_region')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-2 text-sm text-gray-500">ISO 3166-2 region code (e.g., TX for Texas, CA for California)</p>
                </div>

                <!-- City -->
                <div>
                    <label for="expected_city" class="block text-sm font-medium text-gray-700">City</label>
                    <input type="text" name="expected_city" id="expected_city" value="{{ old('expected_city') }}" 
                           placeholder="e.g., Dallas" maxlength="100" 
                           class="form-input mt-1 @error('expected_city') border-red-300 @enderror">
                    @error('expected_city')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-2 text-sm text-gray-500">Optional city name in English</p>
                </div>

                <!-- Postal Code -->
                <div>
                    <label for="expected_postal_code" class="block text-sm font-medium text-gray-700">Postal Code</label>
                    <input type="text" name="expected_postal_code" id="expected_postal_code" value="{{ old('expected_postal_code') }}" 
                           placeholder="e.g., 75201" maxlength="20" 
                           class="form-input mt-1 @error('expected_postal_code') border-red-300 @enderror">
                    @error('expected_postal_code')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-2 text-sm text-gray-500">Optional postal/ZIP code</p>
                </div>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-end space-x-3">
            <a href="{{ route('subnets.index') }}" class="btn btn-outline">Cancel</a>
            <button type="submit" class="btn btn-primary">Create Subnet</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    // Auto-uppercase country and region codes
    document.getElementById('expected_country').addEventListener('input', function(e) {
        e.target.value = e.target.value.toUpperCase();
    });
    
    document.getElementById('expected_region').addEventListener('input', function(e) {
        e.target.value = e.target.value.toUpperCase();
    });
</script>
@endpush

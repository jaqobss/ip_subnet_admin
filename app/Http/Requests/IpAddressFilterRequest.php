<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IpAddressFilterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'search' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^[0-9\.\*\s\-]+$/',
            ],
            'subnet_id' => [
                'nullable',
                'integer',
                'exists:subnets,id',
            ],
            'monitored' => [
                'nullable',
                'boolean',
            ],
            'blacklisted' => [
                'nullable',
                'boolean',
            ],
            'vpn_proxy' => [
                'nullable',
                'boolean',
            ],
            'datacenter' => [
                'nullable',
                'boolean',
            ],
            'threat' => [
                'nullable',
                'boolean',
            ],
            'location_mismatch' => [
                'nullable',
                'boolean',
            ],
            'sort' => [
                'nullable',
                'string',
                'in:ip_address,last_updated,created_at',
            ],
            'direction' => [
                'nullable',
                'string',
                'in:asc,desc',
            ],
            'per_page' => [
                'nullable',
                'integer',
                'min:10',
                'max:100',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'search.regex' => 'The search field may only contain IP address characters.',
            'subnet_id.exists' => 'The selected subnet does not exist.',
            'sort.in' => 'The sort field must be one of: ip_address, last_updated, created_at.',
            'direction.in' => 'The direction field must be either asc or desc.',
            'per_page.min' => 'The per page value must be at least 10.',
            'per_page.max' => 'The per page value may not be greater than 100.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'subnet_id' => 'subnet',
            'per_page' => 'items per page',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Clean up search input
        if ($this->has('search')) {
            $search = trim($this->get('search'));
            $this->merge(['search' => $search ?: null]);
        }

        // Set default values
        $this->merge([
            'sort' => $this->get('sort', 'ip_address'),
            'direction' => $this->get('direction', 'asc'),
            'per_page' => (int) $this->get('per_page', 50),
        ]);
    }

    /**
     * Get filters as array
     */
    public function getFilters(): array
    {
        return array_filter([
            'search' => $this->get('search'),
            'subnet_id' => $this->get('subnet_id'),
            'monitored' => $this->has('monitored') ? $this->boolean('monitored') : null,
            'blacklisted' => $this->has('blacklisted') ? $this->boolean('blacklisted') : null,
            'vpn_proxy' => $this->has('vpn_proxy') ? $this->boolean('vpn_proxy') : null,
            'datacenter' => $this->has('datacenter') ? $this->boolean('datacenter') : null,
            'threat' => $this->has('threat') ? $this->boolean('threat') : null,
            'location_mismatch' => $this->has('location_mismatch') ? $this->boolean('location_mismatch') : null,
            'sort' => $this->get('sort'),
            'direction' => $this->get('direction'),
        ], function ($value) {
            return !is_null($value);
        });
    }

    /**
     * Get filter cache key
     */
    public function getFilterCacheKey(): string
    {
        $filters = $this->getFilters();
        ksort($filters);
        return 'ip_filter_' . md5(http_build_query($filters));
    }

    /**
     * Check if any filters are applied
     */
    public function hasFilters(): bool
    {
        $filters = $this->getFilters();
        
        // Remove pagination and sorting from filter check
        unset($filters['sort'], $filters['direction']);
        
        return !empty($filters);
    }
}

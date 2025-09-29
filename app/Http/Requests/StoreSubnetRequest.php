<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSubnetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Implement authorization logic as needed
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'cidr' => [
                'required',
                'string',
                'regex:/^(\d{1,3}\.){3}\d{1,3}\/\d{1,2}$/',
                'unique:subnets,cidr',
                function ($attribute, $value, $fail) {
                    if (!$this->isValidCidr($value)) {
                        $fail('The ' . $attribute . ' must be a valid CIDR notation.');
                    }
                },
            ],
            'expected_country' => [
                'required',
                'string',
                'size:2',
                'regex:/^[A-Z]{2}$/',
            ],
            'expected_region' => [
                'required',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9\s\-\.]+$/',
            ],
            'expected_city' => [
                'nullable',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9\s\-\.\']+$/',
            ],
            'expected_postal_code' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^[A-Za-z0-9\s\-]+$/',
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'is_active' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'cidr.required' => 'The CIDR notation is required.',
            'cidr.regex' => 'The CIDR notation must be in the format X.X.X.X/Y.',
            'cidr.unique' => 'This subnet already exists in the system.',
            'expected_country.required' => 'The expected country is required.',
            'expected_country.size' => 'The expected country must be a 2-character country code.',
            'expected_country.regex' => 'The expected country must be uppercase letters only.',
            'expected_region.required' => 'The expected region is required.',
            'expected_region.max' => 'The expected region may not be greater than 100 characters.',
            'expected_region.regex' => 'The expected region contains invalid characters.',
            'expected_city.max' => 'The expected city may not be greater than 100 characters.',
            'expected_city.regex' => 'The expected city contains invalid characters.',
            'expected_postal_code.max' => 'The expected postal code may not be greater than 20 characters.',
            'expected_postal_code.regex' => 'The expected postal code contains invalid characters.',
            'description.max' => 'The description may not be greater than 1000 characters.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'cidr' => 'CIDR notation',
            'expected_country' => 'expected country',
            'expected_region' => 'expected region',
            'expected_city' => 'expected city',
            'expected_postal_code' => 'expected postal code',
            'is_active' => 'active status',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'expected_country' => strtoupper($this->expected_country ?? ''),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * Validate CIDR notation
     */
    private function isValidCidr(string $cidr): bool
    {
        if (!preg_match('/^(\d{1,3}\.){3}\d{1,3}\/\d{1,2}$/', $cidr)) {
            return false;
        }

        [$network, $prefixLength] = explode('/', $cidr);
        $prefixLength = (int) $prefixLength;

        // Validate IP address
        if (!filter_var($network, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }

        // Validate prefix length
        if ($prefixLength < 8 || $prefixLength > 30) {
            return false;
        }

        // Validate network address alignment
        $networkLong = ip2long($network);
        $mask = -1 << (32 - $prefixLength);
        
        if (($networkLong & $mask) !== $networkLong) {
            return false;
        }

        // Prevent private ranges that are too broad
        if ($prefixLength < 16 && $this->isPrivateRange($network)) {
            return false;
        }

        return true;
    }

    /**
     * Check if IP is in private range
     */
    private function isPrivateRange(string $ip): bool
    {
        $privateRanges = [
            ['10.0.0.0', '10.255.255.255'],
            ['172.16.0.0', '172.31.255.255'],
            ['192.168.0.0', '192.168.255.255'],
        ];

        $ipLong = ip2long($ip);
        
        foreach ($privateRanges as $range) {
            $startLong = ip2long($range[0]);
            $endLong = ip2long($range[1]);
            
            if ($ipLong >= $startLong && $ipLong <= $endLong) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get validated data with processed values
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);
        
        // Ensure certain fields have default values
        $validated['is_active'] = $validated['is_active'] ?? true;
        
        return $validated;
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BulkUpdateMonitoringRequest extends FormRequest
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
            'ip_ids' => [
                'required',
                'array',
                'min:1',
                'max:1000', // Prevent excessive bulk operations
            ],
            'ip_ids.*' => [
                'required',
                'integer',
                'exists:ip_addresses,id',
            ],
            'is_monitored' => [
                'required',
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
            'ip_ids.required' => 'At least one IP address must be selected.',
            'ip_ids.min' => 'At least one IP address must be selected.',
            'ip_ids.max' => 'Cannot update more than 1000 IP addresses at once.',
            'ip_ids.*.exists' => 'One or more selected IP addresses do not exist.',
            'is_monitored.required' => 'The monitoring status is required.',
            'is_monitored.boolean' => 'The monitoring status must be true or false.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'ip_ids' => 'IP addresses',
            'is_monitored' => 'monitoring status',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Ensure ip_ids is an array and remove duplicates
        if ($this->has('ip_ids')) {
            $ipIds = $this->get('ip_ids');
            
            if (!is_array($ipIds)) {
                $ipIds = [$ipIds];
            }
            
            $ipIds = array_unique(array_filter($ipIds, 'is_numeric'));
            $this->merge(['ip_ids' => array_values($ipIds)]);
        }
    }

    /**
     * Get validated IP IDs as integers
     */
    public function getIpIds(): array
    {
        return array_map('intval', $this->validated('ip_ids', []));
    }

    /**
     * Get the monitoring status
     */
    public function getMonitoringStatus(): bool
    {
        return $this->boolean('is_monitored');
    }
}

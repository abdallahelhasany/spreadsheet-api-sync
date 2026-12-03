<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSyncProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\SyncProfile::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'sheet_driver' => ['required', Rule::in(['csv', 'google'])],
            'sheet_file' => ['required_if:sheet_driver,csv', 'nullable', 'file', 'mimes:csv,txt', 'max:2048'],
            'google_spreadsheet_id' => ['required_if:sheet_driver,google', 'nullable', 'string', 'max:200'],
            'google_sheet_name' => ['required_if:sheet_driver,google', 'nullable', 'string', 'max:120'],
            'google_access_token' => ['required_if:sheet_driver,google', 'nullable', 'string', 'max:2000'],
            'api_driver' => ['required', Rule::in(['fake', 'http'])],
            'http_base_url' => ['required_if:api_driver,http', 'nullable', 'url', 'max:300'],
            'http_path' => ['required_if:api_driver,http', 'nullable', 'string', 'starts_with:/', 'max:300'],
            'http_token' => ['nullable', 'string', 'max:2000'],
            'key_column' => ['required', 'string', 'max:120'],
            'mapping' => ['required', 'array', 'min:1'],
            'mapping.*.column' => ['required', 'string', 'max:120', 'distinct'],
            'mapping.*.field' => ['required', 'string', 'max:120', 'distinct', 'regex:/^[A-Za-z_][A-Za-z0-9_]*$/'],
            'required_fields' => ['nullable', 'array'],
            'required_fields.*' => ['string', 'max:120'],
            'schedule_interval_minutes' => ['nullable', 'integer', 'min:5', 'max:10080'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $mapping = collect($this->input('mapping', []))
            ->filter(fn ($row) => trim((string) ($row['column'] ?? '')) !== '' || trim((string) ($row['field'] ?? '')) !== '')
            ->values()
            ->all();

        $this->merge(['mapping' => $mapping]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $mapping = collect($this->input('mapping', []));
            $keyColumn = $this->input('key_column');

            if ($keyColumn && $mapping->where('column', $keyColumn)->isEmpty()) {
                $validator->errors()->add('key_column', 'The key column must be one of the mapped columns.');
            }

            $fields = $mapping->pluck('field')->filter();
            foreach ($this->input('required_fields', []) as $field) {
                if (! $fields->contains($field)) {
                    $validator->errors()->add('required_fields', "Required field [{$field}] is not a mapped api field.");
                }
            }
        });
    }

    /** Column mapping as {column: field} plus the HTTP adapter config. */
    public function columnMapping(): array
    {
        return collect($this->input('mapping', []))
            ->mapWithKeys(fn ($row) => [$row['column'] => $row['field']])
            ->all();
    }
}

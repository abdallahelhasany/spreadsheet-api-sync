<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveConflictRequest extends FormRequest
{
    public function authorize(): bool
    {
        $conflict = $this->route('conflict');

        return $conflict && $this->user()?->can('operate', $conflict->profile);
    }

    public function rules(): array
    {
        return [
            'resolution' => ['required', Rule::in(['sheet', 'api', 'merge'])],
            'merged' => ['required_if:resolution,merge', 'nullable', 'array'],
            'merged.*' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

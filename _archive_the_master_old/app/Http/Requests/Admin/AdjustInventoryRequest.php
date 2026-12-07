<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'quantity_delta' => ['required', 'integer', 'between:-100000,100000'],
            'reason' => ['required', 'string', 'max:500'],
            'type' => ['sometimes', Rule::in(['RESTOCK', 'ADJUSTMENT'])],
        ];
    }
}

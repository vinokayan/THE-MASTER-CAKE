<?php

namespace App\Http\Requests\Cart;

use Illuminate\Foundation\Http\FormRequest;

class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'addons' => ['sometimes', 'array', 'max:20'],
            'addons.*.product_addon_id' => ['required', 'integer', 'distinct', 'exists:product_addons,id'],
            'addons.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
        ];
    }
}

<?php

namespace App\Http\Requests\Payment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class SubmitPaymentProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'proof' => [
                'required',
                'file',
                File::types(['jpg', 'jpeg', 'png', 'webp', 'pdf'])->max(5 * 1024),
            ],
        ];
    }
}

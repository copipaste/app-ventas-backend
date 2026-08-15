<?php

namespace App\Http\Requests\GeminiOrder;

use Illuminate\Foundation\Http\FormRequest;

class StoreGeminiOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.required' => 'Debes indicar la cantidad de links.',
            'quantity.min' => 'La cantidad mínima es 1.',
            'quantity.max' => 'La cantidad máxima por orden es 100.',
        ];
    }
}

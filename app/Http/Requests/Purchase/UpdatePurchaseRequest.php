<?php

namespace App\Http\Requests\Purchase;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0'],
            'purchase_date' => ['required', 'date'],
            'concept' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'responsible_user_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }
}

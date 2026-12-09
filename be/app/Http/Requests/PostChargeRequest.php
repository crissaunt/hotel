<?php

namespace App\Http\Requests;

use App\Enums\ChargeCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PostChargeRequest extends FormRequest
{
    /**
     * Permission is checked by the route's `can:` middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'category' => ['nullable', Rule::enum(ChargeCategory::class)],
            'window' => ['nullable', 'in:A,B'],
            'reference' => ['nullable', 'string', 'max:100'],
            'outlet' => ['nullable', 'string', 'max:100'],
        ];
    }
}

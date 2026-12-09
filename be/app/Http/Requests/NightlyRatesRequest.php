<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class NightlyRatesRequest extends FormRequest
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
            'nights' => ['required', 'array', 'min:1'],
            'nights.*.date' => ['required', 'date'],
            'nights.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ];
    }
}

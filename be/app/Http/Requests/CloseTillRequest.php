<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CloseTillRequest extends FormRequest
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
            'counted_amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'variance_note' => ['nullable', 'string', 'max:255'],
        ];
    }
}

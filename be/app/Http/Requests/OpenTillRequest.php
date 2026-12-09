<?php

namespace App\Http\Requests;

use App\Enums\CashierShift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpenTillRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:50'],
            'shift' => ['required', Rule::enum(CashierShift::class)],
            'opening_amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'opening_notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}

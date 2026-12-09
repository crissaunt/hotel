<?php

namespace App\Http\Requests;

use App\Enums\Department;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTraceRequest extends FormRequest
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
            'department' => ['required', Rule::enum(Department::class)],
            'message' => ['required', 'string', 'max:1000'],
            'due_date' => ['nullable', 'date'],
            'reservation_id' => ['nullable', 'integer', 'exists:reservations,id'],
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Services\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLostAndFoundItemRequest extends FormRequest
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
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'location' => ['required', 'string', 'max:100'],
            'storage_location' => ['required', 'string', 'max:100'],
            'category' => ['required', Rule::in(['Electronics', 'Clothing', 'Documents', 'Jewellery', 'Other'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'description' => ['required', 'string', 'max:255'],
            // The hotel's business date, not the server's calendar date: an item cannot be logged as found in the future.
            'found_on' => ['required', 'date', 'before_or_equal:'.app(BusinessDate::class)->today()->toDateString()],
            'found_by_name' => ['required', 'string', 'max:100'],
            'found_by_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}

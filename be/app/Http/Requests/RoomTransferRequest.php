<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RoomTransferRequest extends FormRequest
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
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMaintenanceRequestRequest extends FormRequest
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
            'area_name' => ['nullable', 'string', 'max:100'],
            'category' => ['required', Rule::in(['Electrical', 'HVAC', 'Plumbing', 'Carpentry', 'Appliance', 'General'])],
            'priority' => ['required', Rule::in(['Low', 'Normal', 'High'])],
            'description' => ['required', 'string', 'max:1000'],
            'blocks_room' => ['required', 'boolean'],
        ];
    }

    /**
     * A problem sits in one room or one public area, never both and never neither.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $hasRoom = filled($this->input('room_id'));
            $hasArea = filled($this->input('area_name'));

            if ($hasRoom === $hasArea) {
                $validator->errors()->add('room_id', 'Give a room or an area for the problem, not both.');
            }
        });
    }
}

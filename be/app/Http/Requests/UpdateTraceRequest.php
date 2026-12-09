<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTraceRequest extends FormRequest
{
    /**
     * Who may close a trace is checked in the controller (it depends on the trace's department).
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
            'status' => ['required', 'in:Open,Done'],
        ];
    }
}

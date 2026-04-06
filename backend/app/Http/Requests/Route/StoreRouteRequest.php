<?php

declare(strict_types=1);

namespace App\Http\Requests\Route;

use Illuminate\Foundation\Http\FormRequest;

class StoreRouteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'coordinates' => ['required', 'array', 'min:2'],
            'coordinates.*' => ['required', 'array', 'size:2'],
            'coordinates.*.0' => ['required', 'numeric', 'between:-90,90'],
            'coordinates.*.1' => ['required', 'numeric', 'between:-180,180'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'coordinates.required' => 'Coordinates are required.',
            'coordinates.array' => 'Coordinates must be an array.',
            'coordinates.min' => 'At least 2 coordinate points are required to form a route.',
            'coordinates.*.size' => 'Each coordinate must have exactly 2 values: [lat, lng].',
            'coordinates.*.0.between' => 'Latitude must be between -90 and 90.',
            'coordinates.*.1.between' => 'Longitude must be between -180 and 180.',
        ];
    }
}

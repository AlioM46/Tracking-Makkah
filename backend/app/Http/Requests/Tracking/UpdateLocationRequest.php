<?php

declare(strict_types=1);

namespace App\Http\Requests\Tracking;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLocationRequest extends FormRequest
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
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'speed' => ['nullable', 'numeric', 'min:0'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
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
            'lat.required' => 'خط العرض مطلوب.',
            'lat.between' => 'خط العرض يجب أن يكون بين -90 و 90.',
            'lng.required' => 'خط الطول مطلوب.',
            'lng.between' => 'خط الطول يجب أن يكون بين -180 و 180.',
            'speed.min' => 'السرعة يجب أن تكون قيمة موجبة.',
            'heading.between' => 'الاتجاه يجب أن يكون بين 0 و 360.',
        ];
    }
}

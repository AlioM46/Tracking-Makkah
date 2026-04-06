<?php

declare(strict_types=1);

namespace App\Http\Requests\Alert;

use Illuminate\Foundation\Http\FormRequest;

class SendAlertRequest extends FormRequest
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
            'title' => ['sometimes', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:1000'],
            'data' => ['sometimes', 'array'],
            'route_data' => ['sometimes', 'array'],
            'route_id' => ['sometimes', 'integer', 'exists:routes,id'],
            'driver_ids' => ['sometimes', 'array'],
            'driver_ids.*' => ['integer', 'exists:users,id'],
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
            'message.required' => 'نص الرسالة مطلوب.',
            'message.max' => 'نص الرسالة يجب ألا يتجاوز 1000 حرف.',
            'title.max' => 'عنوان الرسالة يجب ألا يتجاوز 255 حرف.',
            'route_id.exists' => 'المسار المحدد غير موجود.',
            'driver_ids.array' => 'يجب أن تكون قائمة السائقين بصيغة صحيحة.',
            'driver_ids.*.exists' => 'أحد السائقين المحددين غير موجود.',
        ];
    }
}

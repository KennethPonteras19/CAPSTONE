<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The existing staff authentication and module middleware authorize this route.
    }

    protected function prepareForValidation(): void
    {
        $fields = [];
        foreach (['name', 'phone', 'backup_phone'] as $field) {
            if (is_string($this->input($field))) {
                $fields[$field] = trim($this->input($field));
            }
        }
        $this->merge($fields);
    }

    public function rules(): array
    {
        $phone = ['bail', 'required', 'string', 'max:40', 'regex:/^\+?[0-9()\s.-]+$/', function ($attribute, $value, $fail) {
            $digits = preg_replace('/\D/', '', $value);
            if (strlen($digits) < 7 || strlen($digits) > 15) {
                $fail('The contact number must contain 7 to 15 digits.');
            }
        }];

        return [
            'name' => ['bail', 'required', 'string', 'min:2', 'max:255', "regex:/^[\p{L}\p{M}][\p{L}\p{M}0-9\s.'’&(),-]*$/u"],
            'phone' => $phone,
            'backup_phone' => [...$phone, function ($attribute, $value, $fail) {
                $normalize = static function ($number) {
                    $digits = preg_replace('/\D/', '', $number);
                    return str_starts_with($digits, '63') && strlen($digits) === 12 ? '0'.substr($digits, 2) : $digits;
                };
                if (is_string($this->input('phone')) && $normalize($value) === $normalize($this->input('phone'))) {
                    $fail('Use a different backup contact number.');
                }
            }],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('customers')->ignore($this->route('customer')?->id)],
            'address' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.regex' => 'Enter a valid customer name without markup or special symbols.',
            'phone.required' => 'A primary contact number is required.',
            'backup_phone.required' => 'A backup contact number is required.',
            'phone.regex' => 'Enter a valid primary contact number.',
            'backup_phone.regex' => 'Enter a valid backup contact number.',
        ];
    }
}

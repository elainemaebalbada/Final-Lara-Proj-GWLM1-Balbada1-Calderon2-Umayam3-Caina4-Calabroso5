<?php

namespace App\Http\Requests;

use App\Rules\PhilippineMobileNumber;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && $this->user()->isActive()
            && $this->user()->isAdmin()
            && ! $this->user()->requiresPasswordChange();
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:2000'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'contact_number' => ['nullable', 'string', new PhilippineMobileNumber()],

            'id' => ['prohibited'],
            'name' => ['prohibited'],
            'employee_number' => ['prohibited'],
            'email' => ['prohibited'],
            'role' => ['prohibited'],
            'designation' => ['prohibited'],
            'status' => ['prohibited'],
            'password' => ['prohibited'],
            'must_change_password' => ['prohibited'],
            'last_login_at' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
            'remember_token' => ['prohibited'],
        ];
    }
}

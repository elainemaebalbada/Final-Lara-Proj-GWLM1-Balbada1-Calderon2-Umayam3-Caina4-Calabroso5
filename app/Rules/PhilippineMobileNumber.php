<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class PhilippineMobileNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/\A(?:09|\+639)[0-9]{9}\z/', $value)) {
            $fail('Enter a Philippine mobile number such as 09171234567 or +639171234567, without spaces or hyphens.');
        }
    }
}

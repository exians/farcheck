<?php

namespace App\Sites;

use App\Probe\Target;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Override;

final class PublicWebsite implements ValidationRule
{
    #[Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (Target::host($value) === null) {
            $fail('Укажите публичный адрес сайта без логина, пароля и фрагмента после #.');
        }
    }
}

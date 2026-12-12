<?php

namespace App\Actions\Fortify;

use Illuminate\Contracts\Validation\Rule;

trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, Rule|array<mixed>|string>
     */
    protected function passwordRules(): array
    {
        return array_merge(\App\Support\PasswordPolicy::rules('admin'), ['confirmed']); // parola politikası (#105)
    }
}

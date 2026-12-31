<?php

namespace InternetGuru\LaravelRecaptchaV3\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;

class Recaptcha implements ValidationRule
{
    public function __construct(private ?string $action = null, private ?float $minScore = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $recaptcha = app(RecaptchaV3::class);

        if (! $recaptcha->isEnabled()) {
            return;
        }

        $minScore = $this->minScore === null ? [] : ['minScore' => $this->minScore];

        if (! $recaptcha->verify(...['token' => is_string($value) ? $value : null, 'action' => $this->action, ...$minScore])) {
            $fail(__('recaptchav3::messages.failed'), null);
        }
    }
}

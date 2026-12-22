<?php

namespace InternetGuru\LaravelRecaptchaV3\Traits;

use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;

// @phpstan-ignore trait.unused (used by the applications)
trait WithRecaptcha
{
    public $recaptchaToken;

    /**
     * @param  ?string  $action  the action given to `@recaptchaLivewire`
     */
    public function verifyRecaptcha(?string $action = null): void
    {
        $token = is_string($this->recaptchaToken) ? $this->recaptchaToken : '';

        if (! app(RecaptchaV3::class)->verify($token, action: $action)) {
            throw ValidationException::withMessages([
                'recaptchaToken' => [__($token === '' ? 'recaptchav3::messages.not-loaded' : 'recaptchav3::messages.failed')],
            ]);
        }
    }

    public function rules()
    {
        return [
            'recaptchaToken' => [Rule::requiredIf(fn () => app(RecaptchaV3::class)->isEnabled()), 'recaptchav3'],
        ];
    }
}

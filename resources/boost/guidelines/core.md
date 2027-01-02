# Laravel reCAPTCHA v3 (internetguru/laravel-recaptchav3)

Google reCAPTCHA v3 for forms and Livewire components. laravel-common's `x-ig::form` already wires it in, so most forms need nothing. The full reference is `vendor/internetguru/laravel-recaptchav3/README.md`.

## When it is active

`RecaptchaV3::isEnabled()` is false, and verification passes, in any of these cases:
- in the console
- in the `local` and `testing` environments
- for signed-in users, or only those accepted by the callback given to `RecaptchaV3::skipUsersUsing()` in a service provider
- for requests with a valid laravel-common HMAC signature
- without the keys, which logs an error

The keys come from `RECAPTCHAV3_SITEKEY` and `RECAPTCHAV3_SECRET`. So a missing reCAPTCHA locally or in tests is expected, not a bug. To test the enabled path, mock the service: `$this->mock(RecaptchaV3::class, fn ($mock) => $mock->shouldReceive('verify')->andReturn(true));`.

## Usage outside `x-ig::form`

- A middleware in the `web` group loads Google's script; do not add it to the layout.
- The same middleware hides Google's badge on pages that show `@recaptchaNotice`, which laravel-common's footer prints. Do not hide the badge in the application's styles.
- **Plain form:** `@recaptchaField('action_name')` inside the form and `@recaptchaScript('action_name')` after its fields. Validate with `'g-recaptcha-response' => [Rule::requiredIf(fn () => app(RecaptchaV3::class)->isEnabled()), new Recaptcha('action_name')]`. Laravel skips a rule when its field is missing, so the `Recaptcha` rule (or the `recaptchav3` string rule) alone lets a request that omits the field through. A plain `required`, on the other hand, fails wherever reCAPTCHA is disabled and the field is not rendered.
- **Livewire:** `@recaptchaLivewire('action_name')` in the form, the `WithRecaptcha` trait on the component, and `$this->verifyRecaptcha('action_name')` in the action, after validation and right before the side effect. It throws a `ValidationException` on failure.
- Google accepts each token once: verify it once per submit. The snippets fetch a new one for every submit, so verify it in the action of `wire:submit`; a `wire:click` inside the form gets none.
- In laravel-common's safe mode every form needs a score of at least 0.7.
- When Google is unavailable, verification passes and logs a warning, so give an action open to guests a throttle too.
- Action names may contain only letters, digits, slashes and underscores (Google's rule); `x-ig::form` derives its own.

# Laravel Recaptcha V3

A Laravel package for Google's reCAPTCHA v3, supporting both standard Controllers and Livewire components.

## Installation

Install the package via Composer:

```bash
composer require internetguru/laravel-recaptchav3
```

## Configuration

Add your reCAPTCHA keys to your `.env` file:

```env
RECAPTCHAV3_SITEKEY=your-site-key
RECAPTCHAV3_SECRET=your-secret-key
```

Optional settings:

```env
# The lowest score let through, from 0 (a bot) to 1 (a person)
RECAPTCHAV3_SCORE=0.7
# The language of Google's texts
RECAPTCHAV3_LOCALE=en
```

Optionally, you can publish the configuration file:

```bash
php artisan vendor:publish --tag=recaptchav3-config
```

## Usage

### Initialization

Nothing to add: a middleware in the `web` group puts Google's script into the `<head>` of every HTML page while reCAPTCHA is on. `@recaptchaInit` prints the same script where a page does not go through that group.

reCAPTCHA is off, and verification passes, in the console, in the `local` and `testing` environments, for signed-in users, for requests signed with laravel-common, and without the keys, which logs an error.

Where customers can sign in too, let only some users skip it, for example staff. Call this in the `boot` method of a service provider:

```php
RecaptchaV3::skipUsersUsing(fn (User $user): bool => $user->isAtLeast(Role::OPERATOR));
```

Google's floating badge is hidden on every page that shows the notice Google requires instead, so the site needs no style of its own. laravel-common's footer prints the notice; elsewhere, print it yourself:

```blade
<p>@recaptchaNotice</p>
```

A page without the notice, or outside the `web` group, keeps the badge.

### Standard Forms (Controllers)

1.  **Blade View**: Add the directives to your form.

    ```blade
    <form method="POST" action="/contact">
        @csrf

        <!-- 1. Add hidden input field -->
        @recaptchaField('contact_submit')

        <!-- Form fields... -->
        <input type="text" name="name">

        <button type="submit">Send</button>

        <!-- 2. Add script to handle token generation/refresh -->
        @recaptchaScript('contact_submit')
    </form>
    ```

2.  **Controller**: Validate the request. The rule alone lets a request without the field through, and a plain `required` fails wherever reCAPTCHA is off, so require the field only while it is on.

    ```php
    use Illuminate\Http\Request;
    use Illuminate\Validation\Rule;
    use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;
    use InternetGuru\LaravelRecaptchaV3\Rules\Recaptcha;

    public function submit(Request $request)
    {
        $request->validate([
            'g-recaptcha-response' => [
                Rule::requiredIf(fn () => app(RecaptchaV3::class)->isEnabled()),
                new Recaptcha('contact_submit'),
                // OR use the string alias:
                // 'recaptchav3:contact_submit',
            ],
        ], [
            'g-recaptcha-response.required' => __('recaptchav3::messages.not-loaded'),
        ]);

        // ...
    }
    ```

### Livewire Components

1.  **Blade View**: Add the directives.

    ```blade
    <div>
        <form wire:submit.prevent="save">
            <!-- Form fields... -->
            <input type="text" wire:model="name">

            <button type="submit">Save</button>

            <!-- Add Livewire component to handle token -->
            @recaptchaLivewire('contact_save')
        </form>
    </div>
    ```

    The token is fetched when the form is submitted, so verify it in the action of `wire:submit`; an action called by `wire:click` or `$wire` inside the form gets none. Outside a form it is fetched on the first interaction with the parent element. While the token is on its way, the form has `aria-busy="true"`.

2.  **Component**: Use the trait and verify.

    ```php
    use Livewire\Component;
    use InternetGuru\LaravelRecaptchaV3\Traits\WithRecaptcha;

    class ContactForm extends Component
    {
        use WithRecaptcha;

        public $name;

        public function save()
        {
            $this->validate(['name' => 'required']);

            // Last before the side effect: Google accepts each token only once
            // Verify reCAPTCHA (throws ValidationException on failure)
            $this->verifyRecaptcha('contact_save');

            // ...
        }
    }
    ```

## A Stricter Score for One Form

A second parameter asks for a higher score than `RECAPTCHAV3_SCORE`, for example while a form is under attack: `new Recaptcha('contact_submit', 0.9)` or `'recaptchav3:contact_submit,0.9'`. A lower one has no effect. The string rule also takes a message of your own under `g-recaptcha-response.recaptchav3`.

## Safe Mode

While laravel-common's safe mode is on, every form asks for a score of at least 0.7, or for `RECAPTCHAV3_SCORE` or a score of its own when that is higher. It is not stricter on purpose: without a billing account Google gives only 0.1, 0.3, 0.7 or 0.9, so anything above 0.7 would refuse many people.

Passed and refused checks also count toward turning it on automatically, from laravel-common 15.9 (see `IG_SAFE_AUTO` there). Google's outages, a wrong secret, action or hostname, and a refusal only by a form's own stricter score do not count.

## Demo Mode

reCAPTCHA runs in demo mode (`app.demo`) like anywhere else. Allow the demo's domain for the keys in the Google reCAPTCHA console, or leave the keys out to keep it off.

## When Google Is Unavailable

Verification passes and logs a warning when Google cannot be reached within a few seconds or answers with a server error, so an outage does not stop your forms. Give an action open to guests a throttle of its own as well. Refusals are logged at the `info` level with their reason, error codes and score; a wrong action or hostname as a warning and a wrong secret as an error, as these point to the setup.

## Translations

The package comes with translations for English (en), Danish (da), and Czech (cs).

To customize the error messages, publish the translations:

```bash
php artisan vendor:publish --tag=recaptchav3-translations
```

Then edit the files in `lang/vendor/recaptchav3`.

## Testing

You can mock the `RecaptchaV3` service in your tests:

```php
use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;

$this->mock(RecaptchaV3::class, function ($mock) {
    $mock->shouldReceive('verify')->andReturn(true);
});
```
## Considerations

- **Next major: drop `WithRecaptcha::rules()`.** A component calling both `validate()` without rules of its own and `verifyRecaptcha()` verifies the same token twice, and Google refuses the second time.
- **Snippets: do not wait when Google rejects the site key.** `grecaptcha.execute()` throws at once for an unknown key, which `fetchToken` does not catch, so each submit waits the full 10 seconds before the form goes out without a token. Resolve with an empty token in a `catch`.

## License & Commercial Terms

### Open Source License

Copyright © 2026 **Internet Guru**

This software is licensed under the [Creative Commons Attribution-NonCommercial-ShareAlike 4.0 International (CC BY-NC-SA 4.0)](http://creativecommons.org/licenses/by-nc-sa/4.0/) license.

> **Disclaimer:** This software is provided "as is", without warranty of any kind, express or implied. In no event shall the authors or copyright holders be liable for any claim, damages or other liability.

---

### Commercial Use

The standard CC BY-NC-SA license prohibits commercial use. If you wish to use this software in a commercial environment or product, we offer **flexible commercial licenses** tailored to:

* Your company size.
* The nature of your project.
* Your specific integration needs.

**Note:** In many instances (especially for startups or small-scale tools), this may result in no fees being charged at all. Please contact us to obtain written permission or a commercial agreement.

**Contact for Licensing:** [info@internetguru.io](mailto:info@internetguru.io)

---

### Professional Services

Are you looking to get the most out of this project? We are available for:

* **Custom Development:** Tailoring the software to your specific requirements.
* **Integration & Support:** Helping your team implement and maintain the solution.
* **Training & Workshops:** Seminars and hands-on workshops for your developers.

Reach out to us at [info@internetguru.io](mailto:info@internetguru.io) — we are more than happy to assist you!

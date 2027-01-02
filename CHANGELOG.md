# Change Log
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [Unreleased]

## [1.14.0] - 2027-01-01

_Stable release based on [1.14.0-rc.1]._

## [1.14.0-rc.1] - 2027-01-01

### Added

- Google's badge is hidden on every page that shows the reCAPTCHA notice, such as in laravel-common's footer. Remove the application's own `.grecaptcha-badge` style.

## [1.13.0] - 2027-01-01

_Stable release based on [1.13.0-rc.1]._

## [1.13.0-rc.1] - 2027-01-01

### Added

- Passed and refused checks count toward laravel-common's automatic safe mode, from its version 15.9. Google's outages and a wrong secret, action or hostname do not.

## [1.12.0] - 2026-12-31

_Stable release based on [1.12.0-rc.1]._

## [1.12.0-rc.1] - 2026-12-31

### Changed

- In laravel-common's safe mode every form asks for a score of at least 0.7, instead of 0.2 above the configured one.

## [1.11.0] - 2026-12-30

_Stable release based on [1.11.0-rc.1]._

## [1.11.0-rc.1] - 2026-12-30

### Added

- In laravel-common's safe mode, forms ask for a score 0.2 higher than configured, at least 0.7 and at most 0.9. A form that asks for a score of its own keeps it.

### Changed

- reCAPTCHA also runs in demo mode. Allow the demo's domain for the keys in the Google reCAPTCHA console, or leave the keys out.

## [1.10.0] - 2026-12-30

_Stable release based on [1.10.0-rc.1]._

## [1.10.0-rc.1] - 2026-12-30

### Added

- `RecaptchaV3::skipUsersUsing()` narrows which signed-in users skip reCAPTCHA, for example to staff only. Without it, all of them still do.
- The validation rule takes a minimum score as its second parameter, `recaptchav3:contact_submit,0.9` or `new Recaptcha('contact_submit', 0.9)`, to ask for more than `RECAPTCHAV3_SCORE` on one form.
- The string rule uses the message a form sets for it, such as `'g-recaptcha-response.recaptchav3' => '…'`, instead of always its own. A `validation.recaptchav3` text in the application's translations is used too.

## [1.9.2] - 2026-12-28

### Changed

- The reCAPTCHA-off note now reads "reCAPTCHA is currently disabled.", a neutral wording that fits every case where reCAPTCHA does not run, including authenticated users on production.

## [1.9.1] - 2026-12-27

### Changed

- `@recaptchaNotice` shows the reCAPTCHA-off note wherever reCAPTCHA is not running (authenticated users, demo mode, missing keys), not only in `local` and `testing`; the note now reads as a prompt to turn reCAPTCHA on or uninstall the package.

## [1.9.0] - 2026-12-27

_Stable release based on [1.9.0-rc.1]._

## [1.9.0-rc.1] - 2026-12-27

### Changed

- In `local` and `testing`, `@recaptchaNotice` now shows a note that reCAPTCHA is disabled, so a hidden badge is not mistaken for a broken one. It stays empty in the other cases where reCAPTCHA does not fire (authenticated users, demo mode, missing keys).

## [1.8.0] - 2026-12-27

_Stable release based on [1.8.0-rc.1]._

## [1.8.0-rc.1] - 2026-12-27

### Added

- A reCAPTCHA section for laravel-common's composable privacy page, registered when laravel-common is present and reCAPTCHA keys are configured. New public `RecaptchaV3::isConfigured()` reports whether the keys are set, regardless of whether reCAPTCHA fires for the current request.

### Changed

- `@recaptchaNotice` now shows only "This site is protected by reCAPTCHA." Google no longer requires the Privacy Policy and Terms of Service links where the badge is hidden; the reCAPTCHA data disclosure moves to the privacy page.

## [1.7.0] - 2026-12-21

_Stable release based on [1.7.0-rc.1]._

## [1.7.0-rc.1] - 2026-12-21

### Added

- `verifyRecaptcha()`, `verify()`, the `Recaptcha` rule and `recaptchav3:action` take the expected action and refuse a token fetched for another one.
- `@recaptchaNotice` prints the sentence Google requires where its badge is hidden.
- `@recaptchaField` and `@recaptchaScript` take an id as a second argument, for two forms with the same action on one page.

### Changed

- A token fetched on another domain is refused, which is logged as a warning.
- In a `<form>`, `@recaptchaLivewire` fetches the token when the form is submitted, not on the first interaction. An action verifying it must run from the form's `wire:submit`, not from a `wire:click` inside the form.
- Without a site key or secret, reCAPTCHA is off and logs an error once an hour, instead of refusing every guest.
- When Google's script was blocked or failed, the visitor is told that the security check could not load, not that they are not human.
- When Google cannot be reached or fails, verification lets the visitor through and logs a warning, instead of ending in a server error after up to 30 seconds. Limit the action itself, for example with a throttle, where that matters.
- Every refusal is logged with its reason, Google's error codes, score, action and hostname; a wrong secret is logged as an error.

### Fixed

- Every submit of a form fetches its own token, so a form sent again after a validation error, or from a tab left open, is no longer refused.
- A Livewire form no longer re-renders every 100 seconds to refresh its token, and no longer fetches tokens nobody reads when it is an `x-ig::form`.
- A blocked Google script no longer throws errors in the page.
- A layout with `@recaptchaInit` no longer loads Google's script twice.
- A token that is not a string is refused instead of ending in a server error.
- `WithRecaptcha::rules()` requires a token only where reCAPTCHA is on.

## [1.6.0] - 2026-11-20

_Stable release based on [1.6.0-rc.1]._

## [1.6.0-rc.1] - 2026-11-20

### Fixed

- ReCaptcha works without `internetguru/laravel-common` installed instead of failing on its missing `Helpers` class.

## [1.5.0] - 2026-11-10

_Stable release based on [1.5.0-rc.1]._

## [1.5.0-rc.1] - 2026-11-10

### Changed

- Tests install on current Laravel with Testbench 10 and 11.

## [1.4.0] - 2026-10-30

_Stable release based on [1.4.0-rc.1]._

## [1.4.0-rc.1] - 2026-10-30

### Fixed

- The script middleware is registered through the HTTP kernel, so it also runs in an application's feature tests, where the kernel used to drop it.

## [1.3.1] - 2026-09-24

### Fixed

- The Livewire `recaptchaToken` property is excluded from laravel-common input sanitizing, so it is no longer logged as unmapped input.

## [1.3.0] - 2026-09-23

_Stable release based on [1.3.0-rc.1]._

## [1.3.0-rc.1] - 2026-09-23

### Added

- Guidelines for AI agents: `php artisan boost:update` adds how to use this package to the instructions of an application using Laravel Boost.

## [1.2.1] - 2026-08-18

### Fixed

- Fix using var instead of let,const.

## [1.2.0] - 2026-08-18

_Stable release based on [1.2.0-rc.1]._

## [1.2.0-rc.1] - 2026-08-18

### Fixed

- Fetch the Livewire reCAPTCHA token on the first interaction with the form, so a form revealed client-side is not submitted without a token.

## [1.1.10] - 2026-06-02

### Fixed

- Add support for livewire 4 and laravel 12 and 13.

## [1.1.9] - 2026-03-31

### Fixed

- Fix error messages not translated for `recaptchav3` validation rule.

## [1.1.8] - 2026-01-25

### Fixed

- Fix pushing workflow badge.

## [1.1.7] - 2026-01-25

### Fixed

- Retry push workflow badge.

## [1.1.6] - 2026-01-25

### Fixed

- Fix github workflow is sometimes canceled.

## [1.1.5] - 2026-01-25

### Fixed

- Fix github workflow concurrency.

## [1.1.4] - 2026-01-25

### Fixed

- Fix phpunit.xml.

## [1.1.3] - 2026-01-25

### Fixed

- Fix github workflow.

## [1.1.2] - 2026-01-25

### Changed

- Change license to CC BY-NC-SA 4.0.

## [1.1.1] - 2026-01-19

### Fixed

- Verify request signature instead of allowing private ips in isEnabled.

## [1.1.0] - 2026-01-19

_Stable release based on [1.1.0-rc.1]._

## [1.1.0-rc.1] - 2026-01-19

### Changed

- Skip recaptcha for private ip addresses ~ e.g. server ips.

## [1.0.1] - 2025-12-04

### Fixed

- Do not validate if recaptcha is disabled.

## [1.0.0] - 2025-12-02

_Stable release based on [1.0.0-rc.1]._

## [1.0.0-rc.1] - 2025-12-02

### Changed

- Udate major version to `1`.

## [0.1.0] - 2025-12-02

_Stable release based on [3.0.0-rc.1]._

## [0.1.0-rc.2] - 2025-12-02

### Changed

- Reimplement package for both Livewire and classic Controller usage.

### Removed

- Remove Lunaweb RecaptchaV3 package dependency.

## [0.1.0-rc.1] - 2025-07-30

### Added

- Old recaptcha implementation based on third-party package.


## [0.1.0-rc.1] - 2025-07-30

## [0.0.4] - 2025-12-02

## [0.0.3] - 2025-12-02

### Changed

- Minor unknown updates.

## [0.0.2] - 2025-11-14

### Changed

- Minor unknown updates.

## [0.0.1] - 2025-08-04

### Changed

- Minor unknown updates.

## [0.0.0] - 2025-02-28

### Added

- New changelog file.

[Unreleased]: https://github.com/internetguru/laravel-recaptchav3/compare/staging...dev
[1.14.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.13.0...v1.14.0
[1.14.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.13.0...staging
[1.13.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.12.0...v1.13.0
[1.13.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.12.0...staging
[1.12.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.11.0...v1.12.0
[1.12.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.11.0...staging
[1.11.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.10.0...v1.11.0
[1.11.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.10.0...staging
[1.10.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.9.2...v1.10.0
[1.10.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.9.2...staging
[1.9.2]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.9.1...v1.9.2
[1.9.1]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.9.0...v1.9.1
[1.9.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.8.0...v1.9.0
[1.9.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.8.0...staging
[1.8.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.7.0...v1.8.0
[1.8.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.7.0...staging
[1.7.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.6.0...v1.7.0
[1.7.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.6.0...staging
[1.6.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.5.0...v1.6.0
[1.6.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v1.5.0
[1.5.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.4.0...v1.5.0
[1.5.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v1.4.0
[1.4.0]: https://github.com/internetguru/laravel-recaptchav3/compare/v1.3.1...v1.4.0
[1.4.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v1.3.1
[1.3.1]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.3.0...v1.3.1
[1.3.0]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.2.1...v1.3.0
[1.3.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v1.2.1
[1.2.1]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.2.0...v1.2.1
[1.2.0]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.10...v1.2.0
[1.2.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v1.1.10
[1.1.10]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.9...v1.1.10
[1.1.9]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.8...v1.1.9
[1.1.8]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.7...v1.1.8
[1.1.7]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.6...v1.1.7
[1.1.6]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.5...v1.1.6
[1.1.5]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.4...v1.1.5
[1.1.4]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.3...v1.1.4
[1.1.3]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.2...v1.1.3
[1.1.2]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.1...v1.1.2
[1.1.1]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.1.0...v1.1.1
[1.1.0]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.0.1...v1.1.0
[1.1.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v1.0.1
[1.0.1]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v1.0.0...v1.0.1
[1.0.0]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v0.1.0...v1.0.0
[1.0.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v0.1.0
[0.1.0]: https://https://github.com/internetguru/laravel-recaptchav3/compare/v0.0.4...v0.1.0
[0.1.0-rc.2]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v0.1.0
[0.1.0-rc.1]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v0.0.0
[0.0.4]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v0.0.4
[0.0.3]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v0.0.3
[0.0.2]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v0.0.2
[0.0.1]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v0.0.1
[0.0.0]: https://github.com/internetguru/laravel-recaptchav3/releases/tag/v0.0.0

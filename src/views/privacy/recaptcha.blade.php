@if (app(\InternetGuru\LaravelRecaptchaV3\RecaptchaV3::class)->isConfigured())
    <section data-testid="privacy-recaptcha">
        <h2>@lang('recaptchav3::privacy.title')</h2>
        <p>{!! __('recaptchav3::privacy.body') !!}</p>
    </section>
@endif

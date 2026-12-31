<?php

namespace InternetGuru\LaravelRecaptchaV3;

use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use InternetGuru\LaravelCommon\Support\PrivacyPolicy;
use InternetGuru\LaravelRecaptchaV3\Middleware\InjectRecaptchaScript;

class RecaptchaV3ServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/recaptchav3.php', 'recaptchav3');

        $this->app->singleton(RecaptchaV3::class, function ($app) {
            return new RecaptchaV3(
                origin: config('recaptchav3.origin', 'https://www.google.com/recaptcha'),
                sitekey: (string) config('recaptchav3.sitekey'),
                secret: (string) config('recaptchav3.secret'),
                locale: config('recaptchav3.locale'),
                score: config('recaptchav3.score'),
                http: $app['Illuminate\Http\Client\Factory'],
                request: $app['request']
            );
        });
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'recaptchav3');
        $this->loadViewsFrom(__DIR__.'/views', 'recaptchav3');

        // The reCAPTCHA section of the shared privacy page. laravel-common is optional here
        // (it requires this package, not the other way round), so register only when present.
        if (class_exists(PrivacyPolicy::class)) {
            PrivacyPolicy::register('recaptcha', 'recaptchav3::privacy.recaptcha', 50);
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/config/recaptchav3.php' => config_path('recaptchav3.php'),
            ], 'recaptchav3-config');

            $this->publishes([
                __DIR__.'/lang' => $this->app->langPath('vendor/recaptchav3'),
            ], 'recaptchav3-translations');
        }

        // Through the kernel: it overwrites the router's groups whenever it is resolved after boot, as in tests.
        $kernel = $this->app->make(HttpKernelContract::class);
        // @phpstan-ignore instanceof.alwaysTrue (only the Testbench kernel is known during analysis)
        if ($kernel instanceof HttpKernel) {
            $kernel->appendMiddlewareToGroup('web', InjectRecaptchaScript::class);
        }

        Blade::directive('recaptchaInit', function () {
            return "<?php echo app(\InternetGuru\LaravelRecaptchaV3\RecaptchaV3::class)->initJs(); ?>";
        });

        Blade::directive('recaptchaField', function ($expression) {
            return "<?php echo app(\InternetGuru\LaravelRecaptchaV3\RecaptchaV3::class)->field($expression); ?>";
        });

        Blade::directive('recaptchaScript', function ($expression) {
            return "<?php echo app(\InternetGuru\LaravelRecaptchaV3\RecaptchaV3::class)->script($expression); ?>";
        });

        Blade::directive('recaptchaLivewire', function ($expression) {
            return "<?php echo app(\InternetGuru\LaravelRecaptchaV3\RecaptchaV3::class)->livewire($expression); ?>";
        });

        Blade::directive('recaptchaNotice', function () {
            return "<?php echo app(\InternetGuru\LaravelRecaptchaV3\RecaptchaV3::class)->notice(); ?>";
        });

        Validator::extend('recaptchav3', function ($attribute, $value, $parameters, $validator) {
            $minScore = isset($parameters[1]) ? ['minScore' => (float) $parameters[1]] : [];

            return app(RecaptchaV3::class)->verify(...['token' => is_string($value) ? $value : null, 'action' => ($parameters[0] ?? '') ?: null, ...$minScore]);
        });

        Validator::replacer('recaptchav3', function ($message, $attribute, $rule, $parameters) {
            return $message === 'validation.recaptchav3' ? trans('recaptchav3::messages.failed') : $message;
        });

        $this->excludeTokenFromSanitizing();
    }

    /**
     * laravel-common sanitizes every Livewire property it validates and reports the ones it cannot type.
     * The token is Google's opaque value, so it is skipped like the g-recaptcha-response field.
     */
    protected function excludeTokenFromSanitizing(): void
    {
        $except = config('ig-common.sanitize.except');

        if (! is_array($except)) {
            return;
        }

        config(['ig-common.sanitize.except' => [...$except, 'recaptchaToken']]);
    }
}

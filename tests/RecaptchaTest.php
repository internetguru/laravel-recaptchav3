<?php

namespace Tests;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InternetGuru\LaravelRecaptchaV3\Middleware\InjectRecaptchaScript;
use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

class RecaptchaTest extends TestCase
{
    public function test_service_is_bound()
    {
        $this->assertTrue($this->app->bound(RecaptchaV3::class));
    }

    public function test_directives_are_registered()
    {
        $directives = Blade::getCustomDirectives();
        $this->assertArrayHasKey('recaptchaInit', $directives);
        $this->assertArrayHasKey('recaptchaField', $directives);
        $this->assertArrayHasKey('recaptchaScript', $directives);
        $this->assertArrayHasKey('recaptchaLivewire', $directives);
    }

    public function test_validation_rule_is_registered()
    {
        $validator = $this->app['validator']->make(['g-recaptcha-response' => 'token'], ['g-recaptcha-response' => 'recaptchav3']);
        // It will fail because we are not mocking the HTTP request and token is invalid, but it proves the rule exists.
        // If the rule didn't exist, it would throw an exception or behave differently depending on Laravel version (usually "Method [validateRecaptchav3] does not exist").

        // Actually, let's mock the service to return true.
        $this->mock(RecaptchaV3::class, function ($mock) {
            $mock->shouldReceive('verify')->andReturn(true);
        });

        $validator = $this->app['validator']->make(['g-recaptcha-response' => 'token'], ['g-recaptcha-response' => 'recaptchav3']);
        $this->assertTrue($validator->passes());
    }

    public function test_livewire_snippet_fetches_a_token_of_its_own_for_every_submit()
    {
        $html = $this->enabledRecaptcha()->livewire('feedback_send');

        $this->assertStringContainsString("form.addEventListener('submit'", $html);
        $this->assertStringContainsString("grecaptcha.execute('sitekey', {action: 'feedback_send'})", $html);
        // Deferred, so the token travels with the submit instead of re-rendering the component
        $this->assertStringContainsString("\$wire.set('recaptchaToken', token, false)", $html);
    }

    public function test_livewire_snippet_stays_inside_its_attribute()
    {
        $html = $this->enabledRecaptcha()->livewire('feedback_send');

        $this->assertSame(2, substr_count($html, '"'));
    }

    public function test_plain_form_script_fetches_a_token_for_every_submit()
    {
        $html = $this->enabledRecaptcha()->script('login');

        $this->assertStringContainsString("form.addEventListener('submit'", $html);
        $this->assertStringContainsString("startsWith('wire:submit')", $html);
    }

    /** @param  array<string, mixed>  $answer */
    #[DataProvider('googleAnswers')]
    public function test_verify_follows_the_answer_of_google(array $answer, bool $passes, ?string $level)
    {
        Log::spy();
        Http::fake(['*/api/siteverify' => Http::response($answer)]);

        $this->assertSame($passes, $this->enabledRecaptcha()->verify('token'));

        $level === null
            ? Log::shouldNotHaveReceived('log')
            : Log::shouldHaveReceived('log')->once()->withArgs(fn (string $logged) => $logged === $level);
    }

    /** @return array<string, array{array<string, mixed>, bool, ?string}> */
    public static function googleAnswers(): array
    {
        return [
            'good score' => [['success' => true, 'score' => 0.9], true, null],
            'low score' => [['success' => true, 'score' => 0.3], false, 'info'],
            'used token' => [['success' => false, 'error-codes' => ['timeout-or-duplicate']], false, 'info'],
            'wrong secret' => [['success' => false, 'error-codes' => ['invalid-input-secret']], false, 'error'],
        ];
    }

    public function test_verify_lets_the_visitor_through_and_logs_when_google_is_unavailable()
    {
        Log::spy();
        Http::fakeSequence('*/api/siteverify')->pushFailedConnection()->pushStatus(503);

        $this->assertTrue($this->enabledRecaptcha()->verify('token'));
        $this->assertTrue($this->enabledRecaptcha()->verify('token'));

        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_verify_refuses_an_unusable_token_without_asking_google()
    {
        Http::fake();

        $this->assertFalse($this->enabledRecaptcha()->verify(''));
        $this->assertFalse($this->enabledRecaptcha()->verify(str_repeat('a', 20000)));

        Http::assertNothingSent();
    }

    public function test_livewire_snippet_starts_with_a_declaration_alpine_can_evaluate()
    {
        $html = $this->enabledRecaptcha()->livewire('feedback_send');

        // Alpine only wraps an x-init expression in an async IIFE when it starts with
        // `if (`, `let` or `const`; anything else is evaluated as a single expression.
        preg_match('/x-init="(.*?)"><\/div>/s', $html, $matches);
        $this->assertMatchesRegularExpression('/^(let|const)\s/', trim($matches[1] ?? ''));
    }

    public function test_livewire_snippet_is_empty_when_disabled()
    {
        $this->assertSame('', app(RecaptchaV3::class)->livewire('feedback_send'));
    }

    #[DefineEnvironment('withLaravelCommonSanitizer')]
    public function test_livewire_token_is_excluded_from_laravel_common_sanitizing()
    {
        $this->assertSame(['g-recaptcha-response', 'recaptchaToken'], config('ig-common.sanitize.except'));
    }

    public function test_laravel_common_config_is_left_alone_without_laravel_common()
    {
        $this->assertNull(config('ig-common'));
    }

    protected function withLaravelCommonSanitizer($app): void
    {
        $app['config']->set('ig-common.sanitize.except', ['g-recaptcha-response']);
    }

    private function enabledRecaptcha(): RecaptchaV3
    {
        return new class('https://www.google.com/recaptcha', 'sitekey', 'secret', null, 0.7, app(HttpFactory::class), app(Request::class)) extends RecaptchaV3
        {
            public function isEnabled(): bool
            {
                return true;
            }
        };
    }

    public function test_script_middleware_survives_the_kernel_syncing_its_groups()
    {
        $kernel = app(HttpKernel::class);
        $kernel->setMiddlewareGroups($kernel->getMiddlewareGroups());

        $this->assertContains(InjectRecaptchaScript::class, app('router')->getMiddlewareGroups()['web']);
    }
}

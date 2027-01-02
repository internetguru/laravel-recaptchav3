<?php

namespace Tests;

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InternetGuru\LaravelCommon\Support\AttackSignals;
use InternetGuru\LaravelCommon\Support\SafeMode;
use InternetGuru\LaravelRecaptchaV3\Middleware\InjectRecaptchaScript;
use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;
use InternetGuru\LaravelRecaptchaV3\Rules\Recaptcha;
use InternetGuru\LaravelRecaptchaV3\Traits\WithRecaptcha;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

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
            'own domain' => [['success' => true, 'score' => 0.9, 'hostname' => 'LOCALHOST'], true, null],
            'other domain' => [['success' => true, 'score' => 0.9, 'hostname' => 'example.com'], false, 'warning'],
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

    public function test_verify_refuses_a_token_of_another_action()
    {
        Http::fake(['*/api/siteverify' => Http::response(['success' => true, 'score' => 0.9, 'action' => 'login'])]);

        $this->assertTrue($this->enabledRecaptcha()->verify('token', action: 'login'));
        $this->assertFalse($this->enabledRecaptcha()->verify('token', action: 'order'));
    }

    public function test_a_rule_can_raise_the_score_but_not_lower_it()
    {
        $this->app->instance(RecaptchaV3::class, $this->enabledRecaptcha());
        $score = 0.8;
        Http::fake(function () use (&$score) {
            return Http::response(['success' => true, 'score' => $score, 'action' => 'login']);
        });
        $passes = fn (mixed $rule): bool => Validator::make(['token' => 'token'], ['token' => [$rule]])->passes();

        $this->assertTrue($passes('recaptchav3:login'));
        $this->assertFalse($passes('recaptchav3:login,0.9'));
        $this->assertTrue($passes('recaptchav3:,0.8'));
        $this->assertFalse($passes('recaptchav3:,0.9'));
        $this->assertFalse($passes(new Recaptcha('login', 0.9)));

        $score = 0.3;
        $this->assertFalse($passes('recaptchav3:login,0.1'));
        $this->assertFalse($passes(new Recaptcha('login', 0.1)));
    }

    /**
     * @param  array<string, mixed>|string  $answer
     * @param  list<bool>  $reported
     */
    #[DataProvider('reportedChecks')]
    public function test_checks_are_reported_as_signs_of_an_attack(array|string $answer, int $status, array $reported, ?string $token = 'token')
    {
        class_exists(AttackSignals::class) || class_alias(FakeAttackSignals::class, AttackSignals::class);
        FakeAttackSignals::$refused = [];
        Http::fake(['*' => Http::response($answer, $status)]);

        $this->enabledRecaptcha(0.5)->verify($token, action: 'login', minScore: 0.7);

        $this->assertSame($reported, FakeAttackSignals::$refused);
    }

    public static function reportedChecks(): array
    {
        return [
            'passed' => [['success' => true, 'score' => 0.9, 'action' => 'login'], 200, [false]],
            'low score' => [['success' => true, 'score' => 0.1, 'action' => 'login'], 200, [true]],
            'below a stricter score only' => [['success' => true, 'score' => 0.6, 'action' => 'login'], 200, []],
            'rejected token' => [['success' => false, 'error-codes' => ['invalid-input-response']], 200, [true]],
            'no token' => [[], 200, [true], null],
            'wrong secret' => [['success' => false, 'error-codes' => ['invalid-input-secret']], 200, []],
            'wrong action' => [['success' => true, 'score' => 0.9, 'action' => 'other'], 200, []],
            'Google unavailable' => [[], 503, []],
            'no verdict' => ['Too many requests', 429, []],
        ];
    }

    #[DataProvider('safeModeScores')]
    public function test_safe_mode_asks_for_a_higher_score(float $configured, ?float $own, float $required)
    {
        class_exists(SafeMode::class) || class_alias(FakeSafeMode::class, SafeMode::class);
        $recaptcha = $this->enabledRecaptcha($configured);
        $score = 0.0;
        Http::fake(function () use (&$score) {
            return Http::response(['success' => true, 'score' => $score]);
        });

        FakeSafeMode::$active = true;
        try {
            $score = $required;
            $this->assertTrue($recaptcha->verify('token', minScore: $own));
            $score = $required - 0.05;
            $this->assertFalse($recaptcha->verify('token', minScore: $own));
        } finally {
            FakeSafeMode::$active = false;
        }
        $score = $configured;
        $this->assertTrue($recaptcha->verify('token'));
    }

    /** @return array<string, array{float, ?float, float}> */
    public static function safeModeScores(): array
    {
        return [
            'at least 0.7' => [0.5, null, 0.7],
            'the configured score when higher' => [0.8, null, 0.8],
            'a score of its own when higher' => [0.5, 0.9, 0.9],
            'at least 0.7 whatever the form asks for' => [0.5, 0.6, 0.7],
        ];
    }

    public function test_the_string_rule_uses_the_message_of_the_form()
    {
        $this->mock(RecaptchaV3::class)->shouldReceive('verify')->andReturn(false);
        $message = fn (array $messages): string => Validator::make(['token' => 'token'], ['token' => 'recaptchav3:login'], $messages)->errors()->first();

        $this->assertSame(__('recaptchav3::messages.failed'), $message([]));
        $this->assertSame('Try later.', $message(['token.recaptchav3' => 'Try later.']));
    }

    public function test_every_way_to_verify_passes_the_action_on_and_survives_an_array()
    {
        $this->app->instance(RecaptchaV3::class, $this->enabledRecaptcha());
        Http::fake(['*/api/siteverify' => Http::response(['success' => true, 'score' => 0.9, 'action' => 'login'])]);
        $passes = fn (mixed $token, mixed $rule) => validator(['t' => $token], ['t' => $rule])->passes();

        $this->assertTrue($passes('token', 'recaptchav3:login'));
        $this->assertFalse($passes('token', 'recaptchav3:order'));
        $this->assertFalse($passes(['token'], 'recaptchav3:login'));
        $this->assertTrue($passes('token', new Recaptcha('login')));
        $this->assertFalse($passes('token', new Recaptcha('order')));
        $this->assertFalse($passes(['token'], new Recaptcha));
    }

    public function test_livewire_tells_a_check_that_did_not_load_from_a_refusal()
    {
        $this->app->instance(RecaptchaV3::class, $this->enabledRecaptcha());
        Http::fake(['*/api/siteverify' => Http::response(['success' => false])]);
        $component = new class
        {
            use WithRecaptcha;
        };
        $message = function (mixed $token) use ($component): string {
            $component->recaptchaToken = $token;
            try {
                $component->verifyRecaptcha('login');
            } catch (ValidationException $e) {
                return $e->getMessage();
            }

            return '';
        };

        $this->assertSame(__('recaptchav3::messages.not-loaded'), $message(null));
        $this->assertSame(__('recaptchav3::messages.not-loaded'), $message(['token']));
        $this->assertSame(__('recaptchav3::messages.failed'), $message('token'));
    }

    public function test_missing_keys_switch_it_off_with_one_error()
    {
        Log::spy();
        $this->app['env'] = 'production';
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
        $make = fn (string $secret) => new RecaptchaV3('https://www.google.com/recaptcha', 'sitekey', $secret, null, 0.7, app(HttpFactory::class), app(Request::class));

        $this->assertTrue($make('secret')->isEnabled());
        config(['app.demo' => true]);
        $this->assertTrue($make('secret')->isEnabled());
        $this->assertFalse($make('')->isEnabled());
        Log::shouldNotHaveReceived('error');
        config(['app.demo' => false]);
        $recaptcha = $make('');
        $this->assertFalse($recaptcha->isEnabled());
        $this->assertFalse($recaptcha->isEnabled());
        $this->assertTrue($recaptcha->verify(null));

        Log::shouldHaveReceived('error')->once();
    }

    public function test_signed_in_users_skip_it_unless_the_application_narrows_them()
    {
        $this->app['env'] = 'production';
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
        $recaptcha = new RecaptchaV3('https://www.google.com/recaptcha', 'sitekey', 'secret', null, 0.7, app(HttpFactory::class), app(Request::class));
        $enabledFor = function (string $role) use ($recaptcha): bool {
            $this->actingAs(new GenericUser(['id' => 1, 'role' => $role]));

            return $recaptcha->isEnabled();
        };

        $this->assertTrue($recaptcha->isEnabled());
        $this->assertFalse($enabledFor('customer'));

        RecaptchaV3::skipUsersUsing(fn (GenericUser $user): bool => $user->role === 'operator');

        try {
            $this->assertTrue($enabledFor('customer'));
            $this->assertFalse($recaptcha->verify(null));
            $this->assertFalse($enabledFor('operator'));
            $this->assertTrue($recaptcha->verify(null));

            auth()->forgetUser();
            $this->assertTrue($recaptcha->isEnabled());
        } finally {
            RecaptchaV3::skipUsersUsing(null);
        }
    }

    public function test_the_script_is_loaded_once_even_where_the_layout_prints_it()
    {
        $this->app->instance(RecaptchaV3::class, $this->enabledRecaptcha());
        $load = fn (string $head) => (string) (new InjectRecaptchaScript)->handle(
            app(Request::class),
            fn () => response("<html><head>$head</head></html>", 200, ['Content-Type' => 'text/html']),
        )->getContent();

        $this->assertSame(1, substr_count($load(''), 'api.js'));
        $this->assertSame(1, substr_count($load(Blade::render('@recaptchaInit')), 'api.js'));
    }

    public function test_the_badge_is_hidden_only_where_the_page_shows_the_notice()
    {
        $load = fn (string $head, string $body) => (string) (new InjectRecaptchaScript)->handle(
            app(Request::class),
            fn () => response("<html><head>$head</head><body>$body</body></html>", 200, ['Content-Type' => 'text/html']),
        )->getContent();

        $this->assertStringNotContainsString('grecaptcha-badge', $load('', Blade::render('@recaptchaNotice')));

        $this->app->instance(RecaptchaV3::class, $this->enabledRecaptcha());
        $notice = Blade::render('@recaptchaNotice');

        $this->assertStringContainsString('.grecaptcha-badge { visibility: hidden; }</style></head>', $load('', $notice));
        $this->assertStringContainsString('.grecaptcha-badge', $load(Blade::render('@recaptchaInit'), $notice));
        $this->assertStringNotContainsString('grecaptcha-badge', $load('', 'No notice'));

        app('translator')->addLines(['messages.notice' => ''], 'en', 'recaptchav3');
        $this->assertStringNotContainsString('grecaptcha-badge', $load('', 'No notice'));
    }

    public function test_two_forms_with_one_action_keep_their_own_fields()
    {
        $this->app->instance(RecaptchaV3::class, $this->enabledRecaptcha());

        $html = Blade::render("@recaptchaField('login', 'a') @recaptchaScript('login', 'a')");

        $this->assertStringContainsString('id="g-recaptcha-response-a"', $html);
        $this->assertStringContainsString("getElementById('g-recaptcha-response-a')", $html);
        $this->assertStringContainsString("{action: 'login'}", $html);
    }

    public function test_the_notice_shows_the_disabled_banner_while_off_and_the_disclosure_while_on()
    {
        $this->assertSame(__('recaptchav3::messages.disabled'), Blade::render('@recaptchaNotice'));

        $this->app->instance(RecaptchaV3::class, $this->enabledRecaptcha());
        $this->assertSame(__('recaptchav3::messages.notice'), Blade::render('@recaptchaNotice'));
    }

    public function test_the_disabled_banner_shows_even_outside_local_and_testing()
    {
        $this->app['env'] = 'production';

        $disabled = new class('https://www.google.com/recaptcha', 'sitekey', 'secret', null, 0.7, app(HttpFactory::class), app(Request::class)) extends RecaptchaV3
        {
            public function isEnabled(): bool
            {
                return false;
            }
        };

        $this->assertSame(__('recaptchav3::messages.disabled'), $disabled->notice());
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

    private function enabledRecaptcha(float $score = 0.7): RecaptchaV3
    {
        return new class('https://www.google.com/recaptcha', 'sitekey', 'secret', null, $score, app(HttpFactory::class), app(Request::class)) extends RecaptchaV3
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

// laravel-common is not installed here, as it requires this package
class FakeAttackSignals
{
    /** @var list<bool> */
    public static array $refused = [];

    public static function recaptchaChecked(bool $refused): void
    {
        self::$refused[] = $refused;
    }
}

class FakeSafeMode
{
    public static bool $active = false;

    public static function active(): bool
    {
        return self::$active;
    }
}

<?php

namespace InternetGuru\LaravelRecaptchaV3;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InternetGuru\LaravelCommon\Support\AttackSignals;
use InternetGuru\LaravelCommon\Support\Helpers;
use InternetGuru\LaravelCommon\Support\SafeMode;

class RecaptchaV3
{
    private const MAX_TOKEN_LENGTH = 16384;

    // Without billing Google gives only 0.1, 0.3, 0.7 or 0.9, so anything above 0.7 would refuse many people
    private const SAFE_SCORE = 0.7;

    /** @var ?Closure(Authenticatable): bool */
    private static ?Closure $skipUsersUsing = null;

    public function __construct(
        protected string $origin,
        protected string $sitekey,
        protected string $secret,
        protected ?string $locale,
        protected float $score,
        protected HttpFactory $http,
        protected Request $request
    ) {}

    public function sitekey(): string
    {
        return $this->sitekey;
    }

    /**
     * @param  ?Closure(Authenticatable): bool  $callback  null skips every signed-in user
     */
    public static function skipUsersUsing(?Closure $callback): void
    {
        self::$skipUsersUsing = $callback;
    }

    private function skipsUser(): bool
    {
        $user = auth()->user();

        return $user !== null && (self::$skipUsersUsing === null || (self::$skipUsersUsing)($user));
    }

    public function isEnabled(): bool
    {
        if (app()->runningInConsole()) {
            return false;
        }
        // laravel-common is optional; it requires this package, not the other way round
        if (class_exists(Helpers::class) && Helpers::verifyRequestSignature(request())) {
            return false;
        }
        if (app()->environment('local')) {
            return false;
        }
        if (app()->environment('testing')) {
            return false;
        }
        if ($this->skipsUser()) {
            return false;
        }

        return $this->hasKeys();
    }

    /**
     * Without keys no token can be had, and refusing every guest would only hide the mistake.
     */
    /**
     * Whether reCAPTCHA keys are set for the site, regardless of whether it fires for the current
     * request (that is isEnabled()). Used to disclose reCAPTCHA in the privacy policy.
     */
    public function isConfigured(): bool
    {
        return $this->sitekey !== '' && $this->secret !== '';
    }

    private function hasKeys(): bool
    {
        if ($this->isConfigured()) {
            return true;
        }

        // A demo may leave the keys out on purpose
        if (! config('app.demo') && Cache::add('recaptchav3-missing-keys', true, 3600)) {
            Log::error('reCAPTCHA is off: set RECAPTCHAV3_SITEKEY and RECAPTCHAV3_SECRET');
        }

        return false;
    }

    /**
     * When reCAPTCHA runs, the disclosure Google requires where its badge is hidden; otherwise a
     * note that reCAPTCHA is off, so an installed but inactive package is never silently invisible.
     */
    public function notice(): string
    {
        if ($this->isEnabled()) {
            return (string) __('recaptchav3::messages.notice');
        }

        return (string) __('recaptchav3::messages.disabled');
    }

    public function initJs(): string
    {
        if (! $this->isEnabled()) {
            return '';
        }

        $url = $this->origin.'/api.js?render='.$this->sitekey;
        if ($this->locale) {
            $url .= '&hl='.$this->locale;
        }

        return '<script src="'.$url.'"></script>';
    }

    /**
     * @param  ?string  $id  tells apart two forms with the same action on one page
     */
    public function field(string $action, ?string $id = null): string
    {
        if (! $this->isEnabled()) {
            return '';
        }

        return '<input type="hidden" name="g-recaptcha-response" id="g-recaptcha-response-'.($id ?? $action).'">';
    }

    public function script(string $action, ?string $id = null): string
    {
        if (! $this->isEnabled()) {
            return '';
        }

        // Livewire never reads this field, so its forms are left to livewire()
        return "
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const input = document.getElementById('g-recaptcha-response-".($id ?? $action)."');
                    const form = input ? input.form : null;
                    if (!input || (form && form.getAttributeNames().some(function (name) { return name.startsWith('wire:submit'); }))) {
                        return;
                    }
                    const fetchToken = ".$this->fetchTokenJs($action).';
                    const store = function (token) {
                        if (token) {
                            input.value = token;
                        }
                    };
                    const refresh = function () { fetchToken().then(store); };
                    refresh();
                    setInterval(refresh, 100000);
                    if (form) {
                        '.$this->submitWithFreshTokenJs('input').'
                    }
                });
            </script>
        ';
    }

    /**
     * Alpine snippet filling the `recaptchaToken` property of a Livewire component.
     *
     * Google accepts each token once and for two minutes, so every submit of the surrounding
     * form fetches its own. Without a form there is no submit to wait for: the token is then
     * fetched on the first interaction and kept fresh.
     */
    public function livewire(string $action): string
    {
        if (! $this->isEnabled()) {
            return '';
        }

        return "
            <div x-data x-init=\"
                let form = \$el.closest('form');
                const fetchToken = ".$this->fetchTokenJs($action).";
                const store = function (token) { \$wire.set('recaptchaToken', token, false); };
                if (form) {
                    ".$this->submitWithFreshTokenJs('$el')."
                } else {
                    const host = \$el.parentElement || \$el;
                    let started = false;
                    const start = function () {
                        if (started) {
                            return;
                        }
                        started = true;
                        const refresh = function () { fetchToken().then(store); };
                        refresh();
                        setInterval(refresh, 100000);
                    };
                    host.addEventListener('focusin', start);
                    host.addEventListener('pointerdown', start);
                }
            \"></div>
        ";
    }

    /**
     * A function resolving to a token, or to an empty string when Google's script is blocked, fails or hangs.
     *
     * The snippets also end up in an HTML attribute, so they must not contain double quotes.
     */
    private function fetchTokenJs(string $action): string
    {
        return "function () {
                    return new Promise(function (resolve) {
                        if (typeof grecaptcha === 'undefined') {
                            resolve('');
                            return;
                        }
                        setTimeout(function () { resolve(''); }, 10000);
                        grecaptcha.ready(function () {
                            grecaptcha.execute('".$this->sitekey."', {action: '".$action."'})
                                .then(function (token) { resolve(token || ''); }, function () { resolve(''); });
                        });
                    });
                }";
    }

    /**
     * Holds each submit of `form` back until every token on it is fresh, then repeats it.
     *
     * The state sits on the form: two snippets holding it back each on its own would repeat
     * each other's submit forever.
     */
    private function submitWithFreshTokenJs(string $element): string
    {
        return "let held = form.igRecaptcha;
                    if (!held) {
                        held = form.igRecaptcha = { fetching: false, repeating: false, sources: new Map() };
                        const repeat = function (submitter) {
                            const button = submitter && submitter.form === form ? submitter : null;
                            if (form.requestSubmit) {
                                form.requestSubmit(button);
                            } else if (form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))) {
                                if (button && button.name) {
                                    const field = document.createElement('input');
                                    field.type = 'hidden';
                                    field.name = button.name;
                                    field.value = button.value;
                                    form.appendChild(field);
                                }
                                HTMLFormElement.prototype.submit.call(form);
                            }
                        };
                        form.addEventListener('submit', function (event) {
                            if (held.repeating) {
                                return;
                            }
                            event.preventDefault();
                            event.stopImmediatePropagation();
                            if (held.fetching) {
                                return;
                            }
                            held.fetching = true;
                            form.setAttribute('aria-busy', 'true');
                            const submitter = event.submitter;
                            const pending = [];
                            held.sources.forEach(function (source, element) {
                                if (element.isConnected) {
                                    pending.push(source.fetchToken().then(source.store));
                                }
                            });
                            const release = function () {
                                held.fetching = false;
                                form.removeAttribute('aria-busy');
                                held.repeating = true;
                                try {
                                    repeat(submitter);
                                } finally {
                                    held.repeating = false;
                                }
                            };
                            // Browsers ignore a submit requested while the held one is still being dispatched
                            const releaseLater = function () { setTimeout(release, 0); };
                            Promise.all(pending).then(releaseLater, releaseLater);
                        }, true);
                    }
                    held.sources.set(".$element.', { fetchToken: fetchToken, store: store });';
    }

    /**
     * An outage at Google lets the visitor through: refusing would stop every guest form.
     *
     * @param  ?string  $action  the action the token must have been fetched for
     * @param  ?float  $minScore  asks for more than the configured score, never for less
     */
    public function verify(?string $token, ?string $ip = null, ?string $action = null, ?float $minScore = null): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        if (empty($token)) {
            return $this->refuse('missing-token');
        }

        // An oversized token could make Google fail on purpose, and an outage lets the visitor through
        if (strlen($token) > self::MAX_TOKEN_LENGTH) {
            return $this->refuse('oversized-token');
        }

        try {
            $response = $this->http->asForm()->connectTimeout(3)->timeout(5)->post($this->origin.'/api/siteverify', [
                'secret' => $this->secret,
                'response' => $token,
                'remoteip' => $ip ?? $this->request->ip(),
            ]);
        } catch (ConnectionException $e) {
            Log::warning('reCAPTCHA unavailable, visitor let through', ['error' => $e->getMessage()]);

            return true;
        }

        if ($response->serverError()) {
            Log::warning('reCAPTCHA unavailable, visitor let through', ['status' => $response->status()]);

            return true;
        }

        $data = $response->json();
        $data = is_array($data) ? $data : [];

        if (! ($data['success'] ?? false)) {
            return $this->refuse('rejected', $data);
        }

        if ($action !== null && ($data['action'] ?? null) !== $action) {
            return $this->refuse('wrong-action', $data);
        }

        if (isset($data['hostname']) && strcasecmp((string) $data['hostname'], request()->getHost()) !== 0) {
            return $this->refuse('wrong-hostname', $data);
        }

        if (isset($data['score']) && $data['score'] < max($this->score, $minScore ?? 0.0, $this->safeModeScore())) {
            return $this->refuse('low-score', $data);
        }
        $this->reportCheck(refused: false);

        return true;
    }

    // laravel-common is optional, and its versions before 15.1 have no safe mode
    private function safeModeScore(): float
    {
        return class_exists(SafeMode::class) && SafeMode::active() ? self::SAFE_SCORE : 0.0;
    }

    // Many refusals are a sign of an attack; laravel-common is optional, and its versions before 15.9 do not count them
    private function reportCheck(bool $refused): void
    {
        if (class_exists(AttackSignals::class)) {
            AttackSignals::recaptchaChecked($refused);
        }
    }

    /**
     * @param  array<mixed>  $data  Google's answer
     */
    private function refuse(string $reason, array $data = []): false
    {
        $errors = (array) ($data['error-codes'] ?? []);
        $wrongSecret = array_intersect($errors, ['missing-input-secret', 'invalid-input-secret']) !== [];

        // A wrong action or hostname points to a mistake in the setup, which would refuse every guest
        $level = match (true) {
            $wrongSecret => 'error',
            in_array($reason, ['wrong-action', 'wrong-hostname'], true) => 'warning',
            default => 'info',
        };

        Log::log($level, 'reCAPTCHA refused', [
            'reason' => $reason,
            'errors' => $errors,
            'score' => $data['score'] ?? null,
            'action' => $data['action'] ?? null,
            'hostname' => $data['hostname'] ?? null,
        ]);

        // Neither a mistake in the setup, an answer without a verdict nor a stricter score of one form marks a bot
        $marksBot = match ($reason) {
            'rejected' => isset($data['success']),
            'low-score' => $data['score'] < $this->score,
            default => true,
        };
        if ($level === 'info' && $marksBot) {
            $this->reportCheck(refused: true);
        }

        return false;
    }
}

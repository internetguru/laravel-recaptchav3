<?php

namespace InternetGuru\LaravelRecaptchaV3;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InternetGuru\LaravelCommon\Support\Helpers;

class RecaptchaV3
{
    private const MAX_TOKEN_LENGTH = 16384;

    private bool $missingKeysReported = false;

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
        if (config('app.demo', false)) {
            return false;
        }
        if (auth()->check()) {
            return false;
        }

        return $this->hasKeys();
    }

    /**
     * Without keys no token can be had, and refusing every guest would only hide the mistake.
     */
    private function hasKeys(): bool
    {
        if ($this->sitekey !== '' && $this->secret !== '') {
            return true;
        }

        if (! $this->missingKeysReported) {
            $this->missingKeysReported = true;
            Log::error('reCAPTCHA is off: set RECAPTCHAV3_SITEKEY and RECAPTCHAV3_SECRET');
        }

        return false;
    }

    /**
     * The sentence Google requires where its badge is hidden.
     */
    public function notice(): string
    {
        return $this->isEnabled() ? (string) __('recaptchav3::messages.notice') : '';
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
                        '.$this->submitWithFreshTokenJs().'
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
                    ".$this->submitWithFreshTokenJs()."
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
                        setTimeout(function () { resolve(''); }, 5000);
                        grecaptcha.ready(function () {
                            grecaptcha.execute('".$this->sitekey."', {action: '".$action."'})
                                .then(function (token) { resolve(token || ''); }, function () { resolve(''); });
                        });
                    });
                }";
    }

    /**
     * Holds each submit of `form` back until `store` has a token of its own, then repeats it.
     */
    private function submitWithFreshTokenJs(): string
    {
        return "let fetching = false;
                    let repeating = false;
                    form.addEventListener('submit', function (event) {
                        if (repeating) {
                            return;
                        }
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        if (fetching) {
                            return;
                        }
                        fetching = true;
                        const submitter = event.submitter;
                        fetchToken().then(function (token) {
                            store(token);
                            // Browsers ignore a submit requested while the held one is still being dispatched
                            setTimeout(function () {
                                fetching = false;
                                repeating = true;
                                try {
                                    form.requestSubmit(submitter && submitter.form === form ? submitter : null);
                                } finally {
                                    repeating = false;
                                }
                            }, 0);
                        });
                    }, true);";
    }

    /**
     * An outage at Google lets the visitor through: refusing would stop every guest form.
     *
     * @param  ?string  $action  the action the token must have been fetched for
     */
    public function verify(?string $token, ?string $ip = null, ?string $action = null): bool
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

        if (isset($data['score']) && $data['score'] < $this->score) {
            return $this->refuse('low-score', $data);
        }

        return true;
    }

    /**
     * @param  array<mixed>  $data  Google's answer
     */
    private function refuse(string $reason, array $data = []): false
    {
        $errors = (array) ($data['error-codes'] ?? []);
        $wrongSecret = array_intersect($errors, ['missing-input-secret', 'invalid-input-secret']) !== [];

        Log::log($wrongSecret ? 'error' : 'info', 'reCAPTCHA refused', [
            'reason' => $reason,
            'errors' => $errors,
            'score' => $data['score'] ?? null,
            'action' => $data['action'] ?? null,
            'hostname' => $data['hostname'] ?? null,
        ]);

        return false;
    }
}

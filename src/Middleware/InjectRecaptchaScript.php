<?php

namespace InternetGuru\LaravelRecaptchaV3\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;

class InjectRecaptchaScript
{
    private const HIDE_BADGE = '<style>.grecaptcha-badge { visibility: hidden; }</style>';

    /** @return \Symfony\Component\HttpFoundation\Response */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // Only inject if ReCaptcha is enabled and the response is HTML
        if (! app(RecaptchaV3::class)->isEnabled() || ! $this->isHtmlResponse($response)) {
            return $response;
        }

        $recaptcha = app(RecaptchaV3::class);
        $content = (string) $response->getContent();
        $head = '';

        if (! str_contains($content, $recaptcha->initJs())) {
            $head .= $recaptcha->initJs();
        }
        if ($this->showsNotice($content, $recaptcha->notice())) {
            $head .= self::HIDE_BADGE;
        }
        if ($head !== '') {
            $response->setContent(str_replace('</head>', $head.'</head>', $content));
        }

        return $response;
    }

    // Google allows hiding its badge only where the page shows the notice instead
    private function showsNotice(string $content, string $notice): bool
    {
        return $notice !== '' && str_contains($content, $notice);
    }

    /** @param  mixed  $response */
    protected function isHtmlResponse($response): bool
    {
        return $response instanceof Response &&
               ! $response->isRedirection() &&
               $response->headers->get('Content-Type') &&
               strpos($response->headers->get('Content-Type'), 'text/html') !== false;
    }
}

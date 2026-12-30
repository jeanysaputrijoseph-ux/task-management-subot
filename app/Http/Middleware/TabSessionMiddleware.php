<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class TabSessionMiddleware
{
    private const QUERY_PARAMETER = 'tab_id';

    private const ID_PATTERN = '/\A[a-f0-9]{32}\z/D';

    public function __construct(private Store $session) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tabId = $this->tabId($request);
        if ($tabId === null) {
            return response('Invalid tab context.', 400)
                ->header('Referrer-Policy', 'same-origin');
        }

        $isSsoCallback = $request->routeIs('sso.project-b.callback');
        $contextWasProvided = $request->query->has(self::QUERY_PARAMETER)
            || $request->routeIs('schedule.google.callback')
            || $isSsoCallback;
        $baseCookieName = $this->session->getName();
        $this->session->setName($baseCookieName.'-tab-'.hash('sha256', $tabId));
        $request->attributes->set('tab_session_id', $tabId);

        try {
            $response = $next($request);
            $response->headers->set('Referrer-Policy', $isSsoCallback ? 'no-referrer' : 'same-origin');

            if ($isSsoCallback) {
                $response->headers->set('Cache-Control', 'no-store, private');
            }

            if ($contextWasProvided && $response instanceof RedirectResponse) {
                $this->preserveTabContext($request, $response, $tabId);
            }

            return $response;
        } finally {
            $this->session->setName($baseCookieName);
        }
    }

    private function tabId(Request $request): ?string
    {
        if ($request->query->has(self::QUERY_PARAMETER)) {
            $tabId = $request->query(self::QUERY_PARAMETER);

            return is_string($tabId) && preg_match(self::ID_PATTERN, $tabId) === 1
                ? $tabId
                : null;
        }

        if ($request->routeIs('schedule.google.callback')) {
            $state = $request->query('state');

            if (is_string($state)
                && preg_match('/\A([a-f0-9]{32})\.([a-f0-9]{64})\z/D', $state, $matches) === 1) {
                return $matches[1];
            }
        }

        return bin2hex(random_bytes(16));
    }

    private function preserveTabContext(Request $request, RedirectResponse $response, string $tabId): void
    {
        $location = $response->getTargetUrl();
        if (! $this->isSameOrigin($request, $location)) {
            return;
        }

        $fragment = '';
        if (($fragmentPosition = strpos($location, '#')) !== false) {
            $fragment = substr($location, $fragmentPosition);
            $location = substr($location, 0, $fragmentPosition);
        }

        $query = parse_url($location, PHP_URL_QUERY);
        if (is_string($query) && preg_match('/(?:^|&)tab_id(?:=|&|$)/', $query) === 1) {
            return;
        }

        $response->setTargetUrl(
            $location.(str_contains($location, '?') ? '&' : '?')
                .self::QUERY_PARAMETER.'='.$tabId
                .$fragment,
        );
    }

    private function isSameOrigin(Request $request, string $location): bool
    {
        if (str_starts_with($location, '//')) {
            return false;
        }

        $parts = parse_url($location);
        if ($parts === false || isset($parts['scheme']) && ! isset($parts['host'])) {
            return false;
        }

        if (! isset($parts['host'])) {
            return ! isset($parts['scheme']);
        }

        $scheme = strtolower($parts['scheme'] ?? $request->getScheme());
        $requestScheme = strtolower($request->getScheme());
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $requestPort = $request->getPort();

        return strtolower($parts['host']) === strtolower($request->getHost())
            && $scheme === $requestScheme
            && $port === $requestPort;
    }
}

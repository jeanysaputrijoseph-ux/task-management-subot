<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleCalendarClient
{
    private const API_BASE_URL = 'https://www.googleapis.com/calendar/v3';

    private const OAUTH_BASE_URL = 'https://oauth2.googleapis.com';

    public function isConfigured(): bool
    {
        return filled(config('services.google_calendar.client_id'))
            && filled(config('services.google_calendar.client_secret'));
    }

    public function redirectUri(): string
    {
        return config('services.google_calendar.redirect_uri') ?: route('schedule.google.callback');
    }

    public function authorizationUrl(string $state): string
    {
        $this->ensureConfigured();

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google_calendar.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', [
                'openid',
                'email',
                'https://www.googleapis.com/auth/calendar.events',
            ]),
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'consent',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @return array<string, mixed>
     */
    public function exchangeCode(string $code): array
    {
        $this->ensureConfigured();

        return $this->tokenRequest([
            'code' => $code,
            'client_id' => config('services.google_calendar.client_id'),
            'client_secret' => config('services.google_calendar.client_secret'),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        $this->ensureConfigured();

        return $this->tokenRequest([
            'refresh_token' => $refreshToken,
            'client_id' => config('services.google_calendar.client_id'),
            'client_secret' => config('services.google_calendar.client_secret'),
            'grant_type' => 'refresh_token',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function userInfo(string $accessToken): array
    {
        return $this->authorizedRequest($accessToken)
            ->get('https://openidconnect.googleapis.com/v1/userinfo')
            ->throw()
            ->json();
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function listEvents(string $accessToken, array $parameters): array
    {
        return $this->authorizedRequest($accessToken)
            ->get(self::API_BASE_URL.'/calendars/primary/events', $parameters)
            ->throw()
            ->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function watchEvents(
        string $accessToken,
        string $channelId,
        string $address,
        string $token,
        int $expirationMilliseconds,
    ): array {
        return $this->authorizedRequest($accessToken)
            ->post(self::API_BASE_URL.'/calendars/primary/events/watch', [
                'id' => $channelId,
                'type' => 'web_hook',
                'address' => $address,
                'token' => $token,
                'expiration' => $expirationMilliseconds,
            ])
            ->throw()
            ->json();
    }

    public function stopChannel(string $accessToken, string $channelId, string $resourceId): void
    {
        $response = $this->authorizedRequest($accessToken)
            ->post(self::API_BASE_URL.'/channels/stop', [
                'id' => $channelId,
                'resourceId' => $resourceId,
            ]);

        if ($response->status() === 404 || $response->status() === 410) {
            return;
        }

        $response->throw();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getEvent(string $accessToken, string $eventId): ?array
    {
        $response = $this->authorizedRequest($accessToken)
            ->get(self::API_BASE_URL.'/calendars/primary/events/'.rawurlencode($eventId));

        if ($response->status() === 404 || $response->status() === 410) {
            return null;
        }

        return $response->throw()->json();
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    public function insertEvent(string $accessToken, array $event): array
    {
        $response = $this->authorizedRequest($accessToken)
            ->post(self::API_BASE_URL.'/calendars/primary/events', $event);

        if ($response->status() === 409 && isset($event['id'])) {
            $existing = $this->getEvent($accessToken, (string) $event['id']);
            if ($existing !== null) {
                return $existing;
            }
        }

        return $response->throw()->json();
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    public function patchEvent(string $accessToken, string $eventId, array $event, ?string $etag = null): array
    {
        $request = $this->authorizedRequest($accessToken);
        if ($etag !== null) {
            $request = $request->withHeaders(['If-Match' => $etag]);
        }

        return $request
            ->patch(self::API_BASE_URL.'/calendars/primary/events/'.rawurlencode($eventId), $event)
            ->throw()
            ->json();
    }

    public function deleteEvent(string $accessToken, string $eventId, ?string $etag = null): void
    {
        $request = $this->authorizedRequest($accessToken);
        if ($etag !== null) {
            $request = $request->withHeaders(['If-Match' => $etag]);
        }

        $response = $request->delete(self::API_BASE_URL.'/calendars/primary/events/'.rawurlencode($eventId));

        if ($response->status() === 404 || $response->status() === 410) {
            return;
        }

        $response->throw();
    }

    public function revokeAccessToken(string $token): void
    {
        $response = Http::asForm()
            ->connectTimeout(3)
            ->timeout(12)
            ->post(self::OAUTH_BASE_URL.'/revoke', ['token' => $token]);

        if ($response->status() === 400 && $response->json('error') === 'invalid_token') {
            return;
        }

        $response->throw();
    }

    /**
     * @param  array<string, string>  $parameters
     * @return array<string, mixed>
     */
    private function tokenRequest(array $parameters): array
    {
        $response = Http::asForm()
            ->connectTimeout(3)
            ->timeout(12)
            ->post(self::OAUTH_BASE_URL.'/token', $parameters)
            ->throw();
        $tokens = $response->json();

        if (! is_array($tokens) || ! is_string($tokens['access_token'] ?? null)) {
            throw new RuntimeException('Respons token Google OAuth tidak valid.');
        }

        return $tokens;
    }

    private function authorizedRequest(string $accessToken): PendingRequest
    {
        return Http::withToken($accessToken)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(12);
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Kredensial Google Calendar OAuth belum dikonfigurasi.');
        }
    }
}

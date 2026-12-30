<?php

namespace App\Services;

use InvalidArgumentException;
use JsonException;

class SsoProjectATokenVerifier
{
    public function __construct() {}

    /**
     * @return array<string, mixed>
     */
    public function verify(string $token): array
    {
        $secret = (string) config('sso.shared_secret');
        $issuer = (string) config('sso.issuer');
        $audience = (string) config('sso.audience');

        if (strlen($secret) < 32 || $issuer === '' || $audience === '') {
            throw new InvalidArgumentException('invalid_sso_configuration');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            throw new InvalidArgumentException('invalid_token_format');
        }

        [$payloadPart, $signaturePart] = $parts;
        if ($payloadPart === '' || $signaturePart === '' || strlen($payloadPart) > 65536) {
            throw new InvalidArgumentException('invalid_token_format');
        }

        $expectedSignature = rtrim(
            strtr(base64_encode(hash_hmac('sha256', $payloadPart, $secret, true)), '+/', '-_'),
            '=',
        );
        if (! hash_equals($expectedSignature, $signaturePart)) {
            throw new InvalidArgumentException('invalid_signature');
        }

        $payload = base64_decode(strtr($payloadPart, '-_', '+/'), true);
        if ($payload === false) {
            throw new InvalidArgumentException('invalid_payload');
        }

        try {
            $claims = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('invalid_payload');
        }

        if (! is_array($claims)) {
            throw new InvalidArgumentException('invalid_payload');
        }

        $requiredStrings = ['iss', 'aud', 'sub', 'email', 'role', 'jti'];
        foreach ($requiredStrings as $claim) {
            if (! isset($claims[$claim]) || ! is_string($claims[$claim]) || $claims[$claim] === '') {
                throw new InvalidArgumentException('missing_claim');
            }
        }

        if (! isset($claims['iat'], $claims['exp'])
            || ! is_int($claims['iat'])
            || ! is_int($claims['exp'])) {
            throw new InvalidArgumentException('missing_claim');
        }

        $now = time();
        $clockSkew = max(0, (int) config('sso.clock_skew_seconds', 30));
        $tokenLifetime = max(1, (int) config('sso.token_ttl_seconds', 300));

        if (! hash_equals($issuer, $claims['iss']) || ! hash_equals($audience, $claims['aud'])) {
            throw new InvalidArgumentException('invalid_claim');
        }

        if ($claims['exp'] <= $now) {
            throw new InvalidArgumentException('token_expired');
        }

        if ($claims['iat'] > $now + $clockSkew) {
            throw new InvalidArgumentException('invalid_claim');
        }

        if ($tokenLifetime < $claims['exp'] - $claims['iat']) {
            throw new InvalidArgumentException('invalid_claim');
        }

        $allowedRoles = (array) config('sso.allowed_roles', []);
        if (! in_array($claims['role'], $allowedRoles, true)) {
            throw new InvalidArgumentException('role_not_allowed');
        }

        if (isset($claims['cabang_id']) && $claims['cabang_id'] !== null && ! is_int($claims['cabang_id'])) {
            throw new InvalidArgumentException('invalid_claim');
        }

        if (isset($claims['name']) && (! is_string($claims['name']) || $claims['name'] === '')) {
            throw new InvalidArgumentException('invalid_claim');
        }

        if (! filter_var($claims['email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('invalid_claim');
        }

        return $claims;
    }
}

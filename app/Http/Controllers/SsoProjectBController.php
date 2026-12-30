<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\SsoIdentityMapping;
use App\Models\User;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SsoProjectBController extends Controller
{
    public function callback(Request $request): JsonResponse|RedirectResponse
    {
        $origin = $request->headers->get('Origin');
        $issuer = (string) config('sso.issuer');
        $verificationUrl = (string) config('sso.verification_url', $issuer);
        if ($origin !== null && $issuer !== '' && $origin !== $this->originFromUrl($issuer)) {
            $this->auditFailure($request, 'invalid_origin');

            return $this->failureResponse($request, 'Permintaan SSO tidak valid.', 401);
        }

        $token = $request->query('token');
        if (! is_string($token) || strlen($token) !== 64) {
            $this->auditFailure($request, 'missing_token');

            return $this->failureResponse($request, 'Token SSO diperlukan.', 401);
        }

        $sharedSecret = (string) config('sso.shared_secret');
        if ($issuer === '' || $sharedSecret === '') {
            $this->auditFailure($request, 'invalid_sso_configuration');

            return $this->failureResponse($request, 'Layanan SSO belum dikonfigurasi.', 503);
        }

        try {
            $verificationResponse = Http::acceptJson()
                ->withHeaders(['X-SSO-Secret' => $sharedSecret])
                ->timeout(5)
                ->post(rtrim($verificationUrl, '/').'/api/sso/verify', ['token' => $token]);
        } catch (ConnectionException) {
            $this->auditFailure($request, 'project_a_unavailable');

            return $this->failureResponse($request, 'Layanan SSO sementara tidak tersedia.', 502);
        }

        if ($verificationResponse->status() === 401) {
            $this->auditFailure($request, 'project_a_rejected_token');

            return $this->failureResponse($request, 'Token SSO tidak valid atau sudah digunakan.', 401);
        }

        if (! $verificationResponse->successful()) {
            $this->auditFailure($request, 'project_a_verification_failed');

            return $this->failureResponse($request, 'Layanan SSO sementara tidak tersedia.', 502);
        }

        $verifiedUser = $verificationResponse->json('user');
        $identityType = is_array($verifiedUser) ? ($verifiedUser['identity_type'] ?? null) : null;
        $externalId = is_array($verifiedUser) ? ($verifiedUser['id'] ?? null) : null;
        $email = is_array($verifiedUser) ? ($verifiedUser['email'] ?? null) : null;
        $role = is_array($verifiedUser) ? ($verifiedUser['role'] ?? null) : null;
        $allowedRoles = (array) config('sso.allowed_roles', ['admin', 'superadmin']);
        $validRole = $identityType === 'trainer'
            ? $role === 'trainer'
            : is_string($role) && in_array($role, $allowedRoles, true);

        if (! in_array($identityType, ['admin', 'trainer'], true)
            || (! is_int($externalId) && ! is_string($externalId))
            || (string) $externalId === ''
            || strlen((string) $externalId) > 255
            || ! is_string($email)
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($identityType === 'trainer'
                && (! is_string($verifiedUser['name'] ?? null) || trim($verifiedUser['name']) === ''))
            || ! $validRole) {
            $this->auditFailure($request, 'invalid_verification_response');

            return $this->failureResponse($request, 'Respons verifikasi SSO tidak valid.', 502);
        }

        $email = strtolower(trim($email));
        $subject = $identityType.':'.(string) $externalId;
        $roleMap = (array) config('sso.role_map', []);
        $expectedLocalRole = $roleMap[$role] ?? null;
        $branchId = null;

        if ($identityType === 'trainer') {
            $sourceBranchName = $verifiedUser['branch_name'] ?? null;
            if (! is_string($sourceBranchName) || trim($sourceBranchName) === '') {
                $this->auditFailure($request, 'trainer_branch_unassigned');

                return $this->failureResponse($request, 'Penempatan cabang Trainer belum dikonfigurasi di Project A.', 403);
            }

            $branchName = $this->normalizeBranchName($sourceBranchName);
            $branchId = Branch::query()
                ->whereRaw('LOWER(name) = ?', [$branchName])
                ->where('is_active', true)
                ->value('id');

            if ($branchId === null) {
                $this->auditFailure($request, 'trainer_branch_not_mapped');

                return $this->failureResponse($request, 'Cabang Trainer belum tersedia di Project B.', 403);
            }
        }

        if (! is_string($expectedLocalRole) || ! in_array($expectedLocalRole, ['super_admin', 'staff'], true)) {
            $this->auditFailure($request, 'unmapped_project_a_role');

            return $this->failureResponse($request, 'Role SSO belum memiliki pemetaan akses di Project B.', 403);
        }

        $mapping = SsoIdentityMapping::query()
            ->where('issuer', $issuer)
            ->where('subject', $subject)
            ->with('user')
            ->first();

        if ($mapping !== null) {
            if (strtolower($mapping->email) !== $email) {
                $this->auditFailure($request, 'identity_email_mismatch');

                return $this->failureResponse($request, 'Identitas SSO tidak cocok.', 401);
            }
            $user = $mapping->user;

            if ($identityType === 'trainer'
                && ($user === null
                    || $user->role !== 'staff'
                    || ! $user->is_active
                    || (int) $user->branch_id !== (int) $branchId)) {
                $this->auditFailure($request, 'trainer_mapping_target_mismatch');

                return $this->failureResponse($request, 'Akun staff untuk identitas Trainer tidak cocok.', 403);
            }
        } elseif ($identityType === 'trainer') {
            try {
                $user = $this->provisionTrainerUser($issuer, $subject, $email, $verifiedUser['name'], (int) $branchId);
            } catch (DomainException) {
                $this->auditFailure($request, 'trainer_local_account_conflict');

                return $this->failureResponse($request, 'Akun Trainer yang cocok tidak dapat dibuat dengan aman.', 409);
            } catch (QueryException) {
                $this->auditFailure($request, 'trainer_provisioning_failed');

                return $this->failureResponse($request, 'Provisioning akun Trainer gagal.', 409);
            }
        } else {
            $user = User::query()
                ->where('email', $email)
                ->whereNotNull('email_verified_at')
                ->where('is_active', true)
                ->first();

            if ($user === null) {
                $this->auditFailure($request, 'local_user_not_found');

                return $this->failureResponse($request, 'Akun lokal tidak ditemukan atau tidak aktif.', 401);
            }
            if ($user->role !== $expectedLocalRole) {
                $this->auditFailure($request, 'local_role_mismatch');

                return $this->failureResponse($request, 'Role akun lokal tidak cocok dengan role SSO.', 403);
            }

            try {
                $mapping = DB::transaction(function () use ($issuer, $subject, $email, $user): SsoIdentityMapping {
                    return SsoIdentityMapping::query()->firstOrCreate(
                        ['issuer' => $issuer, 'subject' => $subject],
                        ['user_id' => $user->id, 'email' => $email],
                    );
                });
            } catch (QueryException) {
                $this->auditFailure($request, 'identity_mapping_failed');

                return $this->failureResponse($request, 'Pemetaan identitas SSO gagal.', 401);
            }

            if ($mapping->user_id !== $user->id || strtolower($mapping->email) !== $email) {
                $this->auditFailure($request, 'identity_mapping_mismatch');

                return $this->failureResponse($request, 'Identitas SSO tidak cocok.', 401);
            }
        }

        if ($user === null || ! $user->is_active) {
            $this->auditFailure($request, 'local_user_inactive');

            return $this->failureResponse($request, 'Akun lokal tidak aktif.', 401);
        }

        if ($user->role !== $expectedLocalRole) {
            $this->auditFailure($request, 'local_role_mismatch');

            return $this->failureResponse($request, 'Role akun lokal tidak cocok dengan role SSO.', 403);
        }

        Auth::login($user);
        $request->session()->regenerate();

        ActivityLog::query()->create([
            'user_id' => $user->id,
            'branch_id' => $user->branch_id,
            'actor_role' => $user->role,
            'object_type' => 'authentication',
            'object_id' => $user->id,
            'action' => 'auth.sso_login_success',
            'description' => 'berhasil masuk melalui SSO Project A',
            'result' => 'success',
            'metadata' => [
                'ip_address' => $request->ip(),
                'issuer' => $issuer,
                'subject_hash' => hash('sha256', $subject),
            ],
        ]);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Masuk melalui SSO berhasil.']);
        }

        return redirect()->route('dashboard')
            ->with('show_dashboard_loader', true);
    }

    private function provisionTrainerUser(string $issuer, string $subject, string $email, string $name, int $branchId): User
    {
        return DB::transaction(function () use ($issuer, $subject, $email, $name, $branchId): User {
            $existingMapping = SsoIdentityMapping::query()
                ->where('issuer', $issuer)
                ->where('subject', $subject)
                ->lockForUpdate()
                ->first();

            if ($existingMapping !== null) {
                $mappedUser = $existingMapping->user;
                if (strtolower($existingMapping->email) !== $email
                    || $mappedUser === null
                    || $mappedUser->role !== 'staff'
                    || ! $mappedUser->is_active
                    || (int) $mappedUser->branch_id !== $branchId) {
                    throw new DomainException('trainer_mapping_conflict');
                }

                return $mappedUser;
            }

            $user = User::withTrashed()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            if ($user?->trashed()) {
                throw new DomainException('trainer_account_deleted');
            }

            if ($user === null) {
                $user = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'email_verified_at' => now(),
                    'password' => Str::random(64),
                    'role' => 'staff',
                    'branch_id' => $branchId,
                    'is_active' => true,
                ]);
            }

            if ($user->role !== 'staff'
                || ! $user->is_active
                || (int) $user->branch_id !== $branchId) {
                throw new DomainException('trainer_account_conflict');
            }

            SsoIdentityMapping::query()->create([
                'issuer' => $issuer,
                'subject' => $subject,
                'user_id' => $user->id,
                'email' => $email,
            ]);

            return $user;
        });
    }

    private function normalizeBranchName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/^cabang\s+/i', '', $name) ?? $name;

        return mb_strtolower(trim($name));
    }

    private function originFromUrl(string $url): ?string
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);

        if (! is_string($scheme) || ! is_string($host)) {
            return null;
        }

        $origin = $scheme.'://'.$host;

        return is_int($port) ? $origin.':'.$port : $origin;
    }

    private function auditFailure(Request $request, string $reason): void
    {
        ActivityLog::query()->create([
            'object_type' => 'authentication',
            'action' => 'auth.sso_login_failed',
            'description' => 'percobaan login melalui SSO Project A ditolak',
            'result' => 'failed',
            'metadata' => [
                'ip_address' => $request->ip(),
                'reason' => $reason,
            ],
        ]);
    }

    private function failureResponse(Request $request, string $message, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}

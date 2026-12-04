<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EmployeeApiService
{
    public function isEnabled(): bool
    {
        return (bool) config('employee_api.enabled', false)
            && trim((string) config('employee_api.login_url', '')) !== '';
    }

    /**
     * Verifikasi NIK karyawan ke API eksternal.
     *
     * @return array{ok: bool, unreachable: bool, employee: ?array<string, mixed>}
     */
    public function authenticateByNik(string $nik): array
    {
        $url = trim((string) config('employee_api.login_url', ''));
        $apiKey = (string) config('employee_api.api_key', '');
        $headerName = trim((string) config('employee_api.api_key_header', 'X-API-KEY')) ?: 'X-API-KEY';
        $timeout = max(1, (int) config('employee_api.timeout', 5));

        $body = ['id_number' => $nik];
        $headers = ['Accept' => 'application/json'];
        if ($apiKey !== '') {
            $body['key'] = $apiKey;
            $headers[$headerName] = $apiKey;
            $headers['key'] = $apiKey;
        }

        try {
            $response = Http::asForm()
                ->withHeaders($headers)
                ->timeout($timeout)
                ->post($url, $body);
        } catch (ConnectionException $e) {
            Log::warning('Employee API unreachable during login.', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'unreachable' => true, 'employee' => null];
        } catch (\Throwable $e) {
            Log::warning('Employee API request failed unexpectedly.', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'unreachable' => true, 'employee' => null];
        }

        if ($response->serverError()) {
            Log::warning('Employee API returned server error.', [
                'status' => $response->status(),
            ]);

            return ['ok' => false, 'unreachable' => true, 'employee' => null];
        }

        if (! $response->successful()) {
            return ['ok' => false, 'unreachable' => false, 'employee' => null];
        }

        $json = $this->decodeJsonBody($response);
        if (! is_array($json)) {
            Log::warning('Employee API returned non-JSON response.', [
                'status' => $response->status(),
            ]);

            return ['ok' => false, 'unreachable' => true, 'employee' => null];
        }

        if (! ($json['status'] ?? false)) {
            return ['ok' => false, 'unreachable' => false, 'employee' => null];
        }

        $employee = $json['data']['employee'] ?? null;
        if (! is_array($employee)) {
            return ['ok' => false, 'unreachable' => false, 'employee' => null];
        }

        $id = trim((string) ($employee['id'] ?? ''));
        $idNumber = trim((string) ($employee['id_number'] ?? ''));
        $fullName = trim((string) ($employee['full_name'] ?? ''));

        if ($id === '' || $idNumber === '' || $fullName === '') {
            return ['ok' => false, 'unreachable' => false, 'employee' => null];
        }

        return ['ok' => true, 'unreachable' => false, 'employee' => $employee];
    }

    /**
     * Sinkronkan data karyawan dari API ke tabel lokal ar_employee.
     * Role lokal yang sudah ada tetap dipertahankan.
     *
     * @param  array<string, mixed>  $payload
     */
    public function syncEmployee(array $payload): User
    {
        $id = trim((string) $payload['id']);
        $idNumber = trim((string) $payload['id_number']);
        $fullName = trim((string) $payload['full_name']);

        $existing = User::query()
            ->where('id', $id)
            ->orWhere('id_number', $idNumber)
            ->first();

        $profile = [
            'id_number' => $idNumber,
            'full_name' => $fullName,
            'company_id' => $this->nullableString($payload['company_id'] ?? null),
            'company_name' => $this->nullableString($payload['company_name'] ?? null),
            'position_id' => $this->nullableString($payload['position_id'] ?? null),
            'position_name' => $this->nullableString($payload['position_name'] ?? null),
            'email' => $this->nullableString($payload['email'] ?? null),
            'no_tlpn' => $this->nullableString($payload['no_tlpn'] ?? null),
            'ttd' => $this->nullableString($payload['ttd'] ?? null),
        ];

        if ($existing) {
            $dropdownChanged = $existing->full_name !== $fullName
                || $existing->position_name !== $profile['position_name'];
            $existing->update($profile);

            if ($dropdownChanged) {
                $this->clearDropdownCaches();
            }

            return $existing->fresh();
        }

        $created = User::create(array_merge($profile, [
            'id' => $id,
            'is_exit' => 1,
            'role' => null,
        ]));

        $defaultRole = trim((string) config('employee_api.default_role', 'pic')) ?: 'pic';
        $created->syncRoles([$defaultRole]);

        $this->clearDropdownCaches();

        return $created->fresh();
    }

    /**
     * Parse JSON response body, toleran terhadap PHP warning HTML yang
     * kadang muncul sebelum payload JSON dari server API eksternal.
     *
     * @return ?array<string, mixed>
     */
    private function decodeJsonBody(Response $response): ?array
    {
        $json = $response->json();
        if (is_array($json)) {
            return $json;
        }

        $body = (string) $response->body();
        $firstBrace = strpos($body, '{');
        if ($firstBrace === false) {
            return null;
        }

        $decoded = json_decode(substr($body, $firstBrace), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Ambil daftar seluruh karyawan dari endpoint list (jika EMPLOYEE_API_LIST_URL dikonfigurasi).
     *
     * @return ?array<int, array<string, mixed>>
     */
    public function fetchAllEmployees(): ?array
    {
        $url = trim((string) config('employee_api.list_url', ''));
        if ($url === '') {
            return null;
        }

        $apiKey = (string) config('employee_api.api_key', '');
        $headerName = trim((string) config('employee_api.api_key_header', 'X-API-KEY')) ?: 'X-API-KEY';
        $timeout = max(1, (int) config('employee_api.timeout', 5));

        $headers = ['Accept' => 'application/json'];
        $query = [];
        if ($apiKey !== '') {
            $headers[$headerName] = $apiKey;
            $headers['key'] = $apiKey;
            $query['key'] = $apiKey;
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->get($url, $query);
        } catch (\Throwable $e) {
            Log::warning('Employee API list request failed.', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Employee API list returned unsuccessful status.', [
                'status' => $response->status(),
            ]);

            return null;
        }

        $json = $this->decodeJsonBody($response);
        if (! is_array($json) || ! ($json['status'] ?? true)) {
            return null;
        }

        $candidates = $json['data']['employees']
            ?? $json['data']
            ?? $json['employees']
            ?? null;

        if (! is_array($candidates)) {
            return null;
        }

        return array_values(array_filter(
            $candidates,
            fn ($item) => is_array($item)
                && trim((string) ($item['id'] ?? '')) !== ''
                && trim((string) ($item['id_number'] ?? '')) !== ''
                && trim((string) ($item['full_name'] ?? '')) !== ''
        ));
    }

    /**
     * Sinkronkan data seluruh karyawan dari API (lewat list_url jika ada,
     * atau iterasi NIK yang ada di ar_employee via login_url).
     *
     * @return array{synced: int, failed: int, mode: 'list'|'nik'|'disabled'}
     */
    public function syncAllEmployees(): array
    {
        if (! $this->isEnabled()) {
            return ['synced' => 0, 'failed' => 0, 'mode' => 'disabled'];
        }

        $synced = 0;
        $failed = 0;

        $list = $this->fetchAllEmployees();
        if (is_array($list)) {
            foreach ($list as $payload) {
                try {
                    $this->syncEmployee($payload);
                    $synced++;
                } catch (\Throwable $e) {
                    $failed++;
                    Log::warning('Failed syncing employee from list payload.', [
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $this->clearDropdownCaches();

            return ['synced' => $synced, 'failed' => $failed, 'mode' => 'list'];
        }

        $niks = User::query()
            ->whereNotNull('id_number')
            ->where('id_number', '!=', '')
            ->pluck('id_number');

        foreach ($niks as $nik) {
            $result = $this->authenticateByNik((string) $nik);
            if ($result['ok'] && is_array($result['employee'])) {
                $this->syncEmployee($result['employee']);
                $synced++;
            } else {
                $failed++;
            }
        }

        $this->clearDropdownCaches();

        return ['synced' => $synced, 'failed' => $failed, 'mode' => 'nik'];
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    public function clearDropdownCaches(): void
    {
        Cache::forget(User::PIC_DROPDOWN_CACHE_KEY);
        Cache::forget(User::SIGNATORY_CACHE_KEY);
    }
}

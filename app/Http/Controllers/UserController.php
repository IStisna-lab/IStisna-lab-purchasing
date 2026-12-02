<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmployeeApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query()->with('userRoles');

        if ($request->filled('q')) {
            $searchTerm = $this->escapeLikeWildcard($request->q);
            $query->where(function ($sub) use ($searchTerm) {
                $sub->where('full_name', 'like', '%'.$searchTerm.'%')
                    ->orWhere('id_number', 'like', '%'.$searchTerm.'%')
                    ->orWhere('position_name', 'like', '%'.$searchTerm.'%')
                    ->orWhereHas('userRoles', fn ($rq) => $rq->where('role', 'like', '%'.$searchTerm.'%'));
            });
        }

        $query->orderBy('id', $request->filter === 'terlama' ? 'asc' : 'desc');

        $users = $query->paginate(15)->appends($request->all());

        return view('datamaster.user', compact('users'));
    }

    public function store(Request $request, EmployeeApiService $employeeApi)
    {
        $validated = $request->validate([
            'id_number' => ['required', 'string', 'max:255', Rule::unique('ar_employee', 'id_number')],
            'full_name' => ['nullable', 'string', 'max:255'],
            'position_name' => ['nullable', 'string', 'max:255'],
            'branch' => ['nullable', 'string', Rule::in([User::BRANCH_BANDUNG, User::BRANCH_JAKARTA])],
            'roles' => ['required_without:role', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(User::VALID_ROLES)],
            'role' => ['required_without:roles', 'string', Rule::in(User::VALID_ROLES)],
        ], [
            'id_number.required' => 'NIK wajib diisi.',
            'id_number.unique' => 'NIK tersebut sudah terdaftar di sistem.',
            'roles.required_without' => 'Minimal satu role wajib dipilih.',
            'roles.min' => 'Minimal satu role wajib dipilih.',
            'roles.*.in' => 'Role yang dipilih tidak valid.',
            'role.required_without' => 'Role wajib dipilih.',
            'role.in' => 'Role yang dipilih tidak valid.',
        ]);

        $roles = $this->extractRoles($validated);
        $nik = trim((string) $validated['id_number']);
        $inputName = trim((string) ($validated['full_name'] ?? ''));
        $inputPosition = trim((string) ($validated['position_name'] ?? ''));

        $syncedUser = null;
        if ($employeeApi->isEnabled()) {
            $apiResult = $employeeApi->authenticateByNik($nik);
            if ($apiResult['ok'] && is_array($apiResult['employee'])) {
                $syncedUser = $employeeApi->syncEmployee($apiResult['employee']);
            }
        }

        if ($syncedUser) {
            $updates = [];
            if ($inputName !== '') {
                $updates['full_name'] = $inputName;
            }
            if ($inputPosition !== '') {
                $updates['position_name'] = $inputPosition;
            }
            if ($updates !== []) {
                $syncedUser->update($updates);
            }
            $user = $syncedUser;
        } else {
            if ($inputName === '') {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['full_name' => 'Nama lengkap wajib diisi jika NIK tidak ditemukan di API.']);
            }

            $isBandung = ($validated['branch'] ?? User::BRANCH_BANDUNG) === User::BRANCH_BANDUNG;
            $user = User::create([
                'id' => $this->generateUniqueUserId(),
                'id_number' => $nik,
                'full_name' => $inputName,
                'position_name' => $inputPosition !== '' ? $inputPosition : null,
                'company_id' => $isBandung ? User::BANDUNG_COMPANY_ID : 'CM001',
                'company_name' => $isBandung ? 'PT. Techno Multi Utama' : 'PT. Aman Rejeki Indonesia',
                'is_exit' => 1,
                'role' => null,
            ]);
        }

        $user->syncRoles($roles);

        Cache::forget(User::PIC_DROPDOWN_CACHE_KEY);
        Cache::forget(User::SIGNATORY_CACHE_KEY);

        return redirect()->back()->with('success', 'User berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'roles' => ['required_without:role', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(User::VALID_ROLES)],
            'role' => ['required_without:roles', 'string', Rule::in(User::VALID_ROLES)],
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'id_number' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('ar_employee', 'id_number')->ignore($user->id, 'id')],
            'position_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch' => ['sometimes', 'nullable', 'string', Rule::in([User::BRANCH_BANDUNG, User::BRANCH_JAKARTA])],
        ], [
            'roles.required_without' => 'Minimal satu role wajib dipilih.',
            'roles.min' => 'Minimal satu role wajib dipilih.',
            'roles.*.in' => 'Role yang dipilih tidak valid.',
            'role.required_without' => 'Role wajib dipilih.',
            'role.in' => 'Role yang dipilih tidak valid.',
            'full_name.required' => 'Nama lengkap wajib diisi.',
            'id_number.required' => 'NIK wajib diisi.',
            'id_number.unique' => 'NIK tersebut sudah digunakan pengguna lain.',
        ]);

        $updates = [];
        if (array_key_exists('full_name', $validated)) {
            $updates['full_name'] = trim((string) $validated['full_name']);
        }
        if (array_key_exists('id_number', $validated)) {
            $updates['id_number'] = trim((string) $validated['id_number']);
        }
        if (array_key_exists('position_name', $validated)) {
            $pos = trim((string) ($validated['position_name'] ?? ''));
            $updates['position_name'] = $pos !== '' ? $pos : null;
        }
        if (! empty($validated['branch'])) {
            $isBandung = $validated['branch'] === User::BRANCH_BANDUNG;
            $updates['company_id'] = $isBandung ? User::BANDUNG_COMPANY_ID : 'CM001';
            $updates['company_name'] = $isBandung ? 'PT. Techno Multi Utama' : 'PT. Aman Rejeki Indonesia';
        }

        if ($updates !== []) {
            $user->update($updates);
        }

        $user->syncRoles($this->extractRoles($validated));

        Cache::forget(User::PIC_DROPDOWN_CACHE_KEY);
        Cache::forget(User::SIGNATORY_CACHE_KEY);

        return redirect()->back()->with('success', 'Data pengguna berhasil diperbarui.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<int, string>
     */
    private function extractRoles(array $validated): array
    {
        if (! empty($validated['roles']) && is_array($validated['roles'])) {
            return array_values($validated['roles']);
        }

        return [(string) $validated['role']];
    }

    private function generateUniqueUserId(): string
    {
        do {
            $candidate = 'USR'.strtoupper(Str::random(6));
        } while (User::where('id', $candidate)->exists());

        return $candidate;
    }
}

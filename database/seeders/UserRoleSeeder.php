<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UserRoleSeeder extends Seeder
{
    /**
     * Daftar penugasan role tetap berdasarkan nama karyawan (multi-role didukung penuh).
     *
     * @var array<string, array<int, string>>
     */
    private const ASSIGNMENTS = [
        // Admin
        'aulivia tandau saksono' => ['admin'],
        'hengkie gozali' => ['admin'],
        'donny saksono' => ['admin'],
        'nur fuadah' => ['admin'],

        // Finance + Purchasing (Endang memiliki 2 role: keuangan & purchase)
        'nanang somantri' => ['keuangan'],
        'endang sulistiani' => ['keuangan', 'purchase'],
        'felicia eve laurens' => ['keuangan'],

        // Gudang + Purchasing (Calvin memiliki 2 role: gudang & purchase)
        'calvin salindeho' => ['gudang', 'purchase'],
        'zaenal aripin' => ['gudang'],
        'huda nasnur tajali' => ['gudang'],

        // Purchasing
        'yudha wangsamenggalla' => ['purchase'],
    ];

    public function run(): void
    {
        // Hapus akun dummy ADMIN001 bila masih tersisa dari versi sebelumnya.
        UserRole::where('user_id', 'ADMIN001')->delete();
        User::where('id', 'ADMIN001')->orWhere('id_number', 'ADMIN001')->delete();

        $users = User::query()->get();

        foreach ($users as $user) {
            $normalizedName = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $user->full_name) ?? ''));
            $roles = self::ASSIGNMENTS[$normalizedName] ?? ['pic'];
            $user->syncRoles($roles);
        }

        // Pastikan tidak ada role tersisa di kolom ar_employee.role (hanya pakai user_roles).
        if (Schema::hasColumn('ar_employee', 'role')) {
            DB::table('ar_employee')->update(['role' => null]);
        }

        // Bersihkan row user_roles yatim jika ada.
        $validIds = $users->pluck('id')->all();
        if ($validIds !== []) {
            UserRole::whereNotIn('user_id', $validIds)->delete();
        }

        Cache::forget(User::PIC_DROPDOWN_CACHE_KEY);
        Cache::forget(User::SIGNATORY_CACHE_KEY);
    }
}

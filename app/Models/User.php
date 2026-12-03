<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;

/**
 * @property string $role
 * @property string $full_name
 *
 * @mixin Builder
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Key cache dropdown PIC pada form order. */
    public const PIC_DROPDOWN_CACHE_KEY = 'dropdown.pic_users.v4';

    /** Key cache dropdown penandatangan pada modul serah terima. */
    public const SIGNATORY_CACHE_KEY = 'dropdown.serahterima_signatories.v2';

    /** Daftar role valid aplikasi. */
    public const VALID_ROLES = ['admin', 'pic', 'purchase', 'keuangan', 'gudang'];

    /** Urutan prioritas saat menentukan role utama / label gabungan. */
    public const ROLE_PRIORITY = ['admin', 'purchase', 'keuangan', 'gudang', 'pic'];

    /** Label tampilan role untuk UI. */
    public const ROLE_LABELS = [
        'admin' => 'Admin',
        'purchase' => 'Purchasing',
        'keuangan' => 'Keuangan',
        'gudang' => 'Gudang',
        'pic' => 'PIC',
    ];

    /** Cabang operasional berdasarkan perusahaan karyawan. */
    public const BRANCH_BANDUNG = 'bandung';

    public const BRANCH_JAKARTA = 'jakarta';

    public const BANDUNG_COMPANY_ID = 'CM003';

    public const BANDUNG_COMPANY_KEYWORD = 'techno multi utama';

    public const BRANCH_LABELS = [
        self::BRANCH_BANDUNG => 'Bandung',
        self::BRANCH_JAKARTA => 'Jakarta',
    ];

    protected $table = 'ar_employee';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'id_number', 'full_name', 'email', 'company_id', 'company_name', 'position_id', 'position_name', 'no_tlpn', 'is_exit', 'role', 'ttd'];

    protected $with = ['userRoles'];

    public $timestamps = false;

    /** @var ?array<int, string> */
    protected ?array $cachedRoleList = null;

    protected static function booted(): void
    {
        static::created(function (User $user): void {
            $rawRole = trim((string) ($user->getAttributes()['role'] ?? ''));
            if ($rawRole === '' || ! in_array($rawRole, self::VALID_ROLES, true)) {
                return;
            }
            if (! Schema::hasTable('user_roles')) {
                return;
            }

            UserRole::firstOrCreate([
                'user_id' => $user->id,
                'role' => $rawRole,
            ]);
            $user->cachedRoleList = null;
            $user->unsetRelation('userRoles');
        });
    }

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class, 'user_id', 'id');
    }

    /**
     * Daftar seluruh role aktif user dari tabel `user_roles`, diurutkan sesuai prioritas.
     *
     * @return array<int, string>
     */
    public function roleList(): array
    {
        if ($this->cachedRoleList !== null) {
            return $this->cachedRoleList;
        }

        $roles = [];
        if (Schema::hasTable('user_roles')) {
            $rows = $this->relationLoaded('userRoles')
                ? $this->userRoles
                : $this->userRoles()->get();
            $roles = $rows->pluck('role')
                ->filter(fn ($r) => in_array((string) $r, self::VALID_ROLES, true))
                ->unique()
                ->values()
                ->all();
        }

        if ($roles === []) {
            $rawRole = trim((string) ($this->getAttributes()['role'] ?? ''));
            $roles = $rawRole !== '' ? [$rawRole] : ['pic'];
        }

        usort($roles, function (string $a, string $b): int {
            $posA = array_search($a, self::ROLE_PRIORITY, true);
            $posB = array_search($b, self::ROLE_PRIORITY, true);
            $posA = $posA === false ? 999 : $posA;
            $posB = $posB === false ? 999 : $posB;

            return $posA <=> $posB;
        });

        return $this->cachedRoleList = $roles;
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roleList(), true);
    }

    /**
     * @param  array<int, string>  $roles
     */
    public function hasAnyRole(array $roles): bool
    {
        return count(array_intersect($this->roleList(), $roles)) > 0;
    }

    public function primaryRole(): string
    {
        return $this->roleList()[0] ?? 'pic';
    }

    public function roleLabels(): string
    {
        return collect($this->roleList())
            ->map(fn (string $r) => self::ROLE_LABELS[$r] ?? ucfirst($r))
            ->implode(' · ');
    }

    /**
     * Simpan daftar role user ke `user_roles` dan bersihkan ketergantungan pada `ar_employee.role`.
     *
     * @param  array<int, string>  $roles
     */
    public function syncRoles(array $roles): void
    {
        $clean = array_values(array_unique(array_filter(
            array_map(fn ($r) => trim((string) $r), $roles),
            fn (string $r) => in_array($r, self::VALID_ROLES, true)
        )));

        if ($clean === []) {
            $clean = ['pic'];
        }

        UserRole::where('user_id', $this->id)
            ->whereNotIn('role', $clean)
            ->delete();

        foreach ($clean as $roleName) {
            UserRole::firstOrCreate([
                'user_id' => $this->id,
                'role' => $roleName,
            ]);
        }

        if (Schema::hasColumn($this->table, 'role')) {
            self::withoutEvents(function () {
                self::whereKey($this->id)->update(['role' => null]);
            });
            $this->attributes['role'] = null;
        }

        $this->cachedRoleList = null;
        $this->unsetRelation('userRoles');
    }

    protected function role(): Attribute
    {
        return Attribute::get(fn () => $this->primaryRole());
    }

    public function scopeWithRole(Builder $query, string $role): Builder
    {
        return $query->whereHas('userRoles', fn (Builder $q) => $q->where('role', $role));
    }

    /**
     * @param  array<int, string>  $roles
     */
    public function scopeWithAnyRole(Builder $query, array $roles): Builder
    {
        if ($roles === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('userRoles', fn (Builder $q) => $q->whereIn('role', $roles));
    }

    public function scopeWithoutRole(Builder $query, string $role): Builder
    {
        return $query->whereDoesntHave('userRoles', fn (Builder $q) => $q->where('role', $role));
    }

    /**
     * Tentukan cabang user: PT. Techno Multi Utama (CM003) = Bandung, selain itu = Jakarta.
     */
    public function branch(): string
    {
        $companyName = trim((string) ($this->company_name ?? ''));
        if ($companyName !== '') {
            return str_contains(mb_strtolower($companyName), self::BANDUNG_COMPANY_KEYWORD)
                ? self::BRANCH_BANDUNG
                : self::BRANCH_JAKARTA;
        }

        return mb_strtoupper(trim((string) ($this->company_id ?? ''))) === self::BANDUNG_COMPANY_ID
            ? self::BRANCH_BANDUNG
            : self::BRANCH_JAKARTA;
    }

    public function branchLabel(): string
    {
        return self::BRANCH_LABELS[$this->branch()] ?? 'Jakarta';
    }

    /**
     * Admin lintas cabang; role lain harus sesuai cabang target (atau bebas bila targetBranch null/kosong).
     */
    public function matchesBranch(?string $targetBranch): bool
    {
        if ($targetBranch === null || trim($targetBranch) === '') {
            return true;
        }

        if ($this->hasRole('admin')) {
            return true;
        }

        return $this->branch() === mb_strtolower(trim($targetBranch));
    }

    /**
     * Filter query user berdasarkan cabang perusahaan.
     */
    public function scopeInBranch(Builder $query, string $branch): Builder
    {
        $normalized = mb_strtolower(trim($branch));
        $hasCompanyColumn = Schema::hasColumn($this->table, 'company_name');

        if ($normalized === self::BRANCH_BANDUNG) {
            return $query->where(function (Builder $q) use ($hasCompanyColumn) {
                if ($hasCompanyColumn) {
                    $q->whereRaw("LOWER(COALESCE(company_name, '')) LIKE ?", ['%'.self::BANDUNG_COMPANY_KEYWORD.'%'])
                        ->orWhere(function (Builder $sub) {
                            $sub->where(function (Builder $empty) {
                                $empty->whereNull('company_name')->orWhere('company_name', '');
                            })->whereRaw("UPPER(COALESCE(company_id, '')) = ?", [self::BANDUNG_COMPANY_ID]);
                        });
                } else {
                    $q->whereRaw("UPPER(COALESCE(company_id, '')) = ?", [self::BANDUNG_COMPANY_ID]);
                }
            });
        }

        return $query->where(function (Builder $q) use ($hasCompanyColumn) {
            if ($hasCompanyColumn) {
                $q->where(function (Builder $hasName) {
                    $hasName->whereNotNull('company_name')
                        ->where('company_name', '!=', '')
                        ->whereRaw('LOWER(company_name) NOT LIKE ?', ['%'.self::BANDUNG_COMPANY_KEYWORD.'%']);
                })->orWhere(function (Builder $noName) {
                    $noName->where(function (Builder $empty) {
                        $empty->whereNull('company_name')->orWhere('company_name', '');
                    })->whereRaw("UPPER(COALESCE(company_id, '')) != ?", [self::BANDUNG_COMPANY_ID]);
                });
            } else {
                $q->whereRaw("UPPER(COALESCE(company_id, '')) != ?", [self::BANDUNG_COMPANY_ID]);
            }
        });
    }

    /**
     * Kembalikan URL gambar tanda tangan (atau data URI base64) jika tersedia.
     */
    public function ttdUrl(): ?string
    {
        $raw = trim((string) ($this->ttd ?? ''));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^(https?:\/\/|data:image\/)/i', $raw) === 1) {
            return $raw;
        }

        $baseUrl = rtrim((string) config('employee_api.ttd_base_url', ''), '/');
        $path = ltrim($raw, '/');

        return $baseUrl !== '' ? "{$baseUrl}/{$path}" : "/{$path}";
    }
}

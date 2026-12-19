<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'assigned_district_id',
        'name',
        'email',
        'phone',
        'nip',
        'mitra_code',
        'institution',
        'password',
        'is_active',
        'must_change_password',
        'theme_preference',
        'created_by',
        'deleted_by',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'assigned_district_id' => 'integer',
        ];
    }

    /** Role yang membaca laporan semua orang. */
    public const ROLES_VIEW_ALL_REPORTS = ['superadmin', 'admin', 'operator', 'statistisi'];

    /** Role yang boleh membaca data harga, iklim, dan data strategis BPS (bukan admin/viewer). */
    public const BPS_DATA_ROLES = 'superadmin|operator|statistisi';

    public const INSTITUTION_BPS = 'bps';

    public const INSTITUTION_DINAS_TPHP = 'dinas_tphp';

    public const INSTITUTIONS = [self::INSTITUTION_BPS, self::INSTITUTION_DINAS_TPHP];

    /**
     * Petugas lapangan murni: datanya dibatasi ke laporan miliknya sendiri.
     * Pengawas KSA memegang petugas + operator, sehingga TIDAK dibatasi.
     */
    public function isFieldOfficerOnly(): bool
    {
        return $this->hasRole('petugas') && ! $this->hasRole('viewer') && ! $this->hasAnyRole(self::ROLES_VIEW_ALL_REPORTS);
    }

    /** Petugas yang juga viewer (tanpa hak baca semua laporan) — butuh privasi viewer. */
    public function isOfficerAndViewer(): bool
    {
        return $this->hasRole('petugas') && $this->hasRole('viewer') && ! $this->hasAnyRole(self::ROLES_VIEW_ALL_REPORTS);
    }

    /** Viewer murni (tanpa hak baca semua laporan) — butuh privasi viewer. */
    public function requiresViewerPrivacy(): bool
    {
        return $this->hasRole('viewer') && ! $this->hasAnyRole(self::ROLES_VIEW_ALL_REPORTS);
    }

    /** @return BelongsTo<District, $this> */
    public function assignedDistrict(): BelongsTo
    {
        return $this->belongsTo(District::class, 'assigned_district_id');
    }
}

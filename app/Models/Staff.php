<?php

namespace App\Models;

use Database\Factories\StaffFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Staff extends Model
{
    /** @use HasFactory<StaffFactory> */
    use HasFactory;

    protected $table = 'staff';

    protected $primaryKey = 'staff_id';

    public $timestamps = false;

    protected $guarded = [];

    public const DESK = 'desk';

    public const DOCTOR = 'doctor';

    public const SUPPORT = 'support';

    public const PHARMACY = 'pharmacy';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function doctor(): BelongsTo
    {
        // Termasuk dokter yang diarsipkan, agar riwayat tetap menyebut dokternya.
        return $this->belongsTo(Doctor::class, 'doctor_id', 'doctor_id')->withTrashed();
    }

    /**
     * Ruangan tempat akun ini bekerja (sidebar Figma 47:2: Ruang petugas, dokter, penunjang,
     * farmasi). Akun dokter terhubung ke data dokternya; ruangan lain mengikuti unit kerja.
     */
    /** Petugas farmasi, atau petugas pendaftaran yang ikut memproses resep di rumah sakit kecil. */
    public function handlesPharmacy(): bool
    {
        return in_array($this->room(), [self::PHARMACY, self::DESK], true);
    }

    public function room(): string
    {
        $unit = mb_strtolower($this->work_unit);

        return match (true) {
            $this->doctor_id !== null => self::DOCTOR,
            str_starts_with($unit, 'farmasi') => self::PHARMACY,
            collect(config('hytrack.support_units'))->contains(fn (string $label) => str_starts_with($unit, mb_strtolower($label))) => self::SUPPORT,
            default => self::DESK,
        };
    }
}

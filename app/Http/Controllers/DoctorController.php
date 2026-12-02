<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Menambah dokter dari dasbor petugas ("Data poliklinik"). Dokter baru langsung bisa dipilih
 * pasien saat booking di poliklinik yang dipilih; route ini dilindungi auth + role:staff.
 */
class DoctorController extends Controller
{
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:100'],
            // Hanya poliklinik yang masih aktif (belum diarsipkan).
            'polyclinic_id' => ['required', 'integer', Rule::exists('polyclinics', 'polyclinic_id')->whereNull('archived_at')],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i', 'after:start'],
        ], [
            'end.after' => 'Jam selesai harus setelah jam mulai.',
        ], [
            'name' => 'nama dokter',
            'polyclinic_id' => 'poliklinik',
            'start' => 'jam mulai',
            'end' => 'jam selesai',
        ]);

        $doctor = Doctor::create([
            'polyclinic_id' => $data['polyclinic_id'],
            'doctor_name' => $data['name'],
            'schedule_start' => $data['start'].':00',
            'schedule_end' => $data['end'].':00',
            'availability_status' => Doctor::AVAILABLE,
        ]);

        return $this->done("Dokter {$doctor->doctor_name} ditambahkan ke Poliklinik {$doctor->polyclinic->polyclinic_name}.");
    }
}

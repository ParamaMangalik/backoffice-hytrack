<?php

namespace App\Http\Controllers;

use App\Exceptions\QueueRuleException;
use App\Models\Doctor;
use App\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CRUD data master dokter di dasbor petugas ("Data dokter"). Bagian Read adalah daftar di
 * StaffController@index; route ini dilindungi auth + role:staff.
 */
class DoctorController extends Controller
{
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $doctor = Doctor::create([...$this->validated($request), 'availability_status' => Doctor::AVAILABLE]);

        return $this->done("Dokter {$doctor->doctor_name} ditambahkan ke Poliklinik {$doctor->polyclinic->polyclinic_name}.");
    }

    public function update(Request $request, Doctor $doctor): RedirectResponse|JsonResponse
    {
        $data = $this->validated($request);
        // Antrean menyimpan poliklinik saat booking, jadi dokter baru boleh pindah poli setelah antreannya selesai.
        if ($data['polyclinic_id'] !== $doctor->polyclinic_id && ($ongoing = $doctor->queues()->ongoing()->count())) {
            throw new QueueRuleException("Dokter ini masih punya {$ongoing} antrean berjalan. Pindahkan poliklinik setelah antreannya selesai.");
        }
        $doctor->update($data);

        return $this->done("Data dokter {$doctor->doctor_name} diperbarui.");
    }

    /**
     * Mengarsipkan dokter: hilang dari daftar dan pemesanan, riwayat antreannya tetap.
     * Ditolak selama masih ada antrean berjalan atau akun dokter yang memakainya.
     */
    public function destroy(Doctor $doctor): RedirectResponse|JsonResponse
    {
        if ($ongoing = $doctor->queues()->ongoing()->count()) {
            throw new QueueRuleException("Dokter ini masih punya {$ongoing} antrean berjalan. Selesaikan atau batalkan dulu antreannya.");
        }
        if (Staff::where('doctor_id', $doctor->doctor_id)->exists()) {
            throw new QueueRuleException('Dokter ini masih terhubung ke akun petugas dokter.');
        }
        $doctor->delete();

        return $this->done("Dokter {$doctor->doctor_name} dihapus dari daftar. Riwayat antreannya tetap tersimpan.");
    }

    /** @return array{doctor_name: string, polyclinic_id: int, schedule_start: string, schedule_end: string} */
    private function validated(Request $request): array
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

        return [
            'doctor_name' => $data['name'],
            'polyclinic_id' => (int) $data['polyclinic_id'],
            'schedule_start' => $data['start'].':00',
            'schedule_end' => $data['end'].':00',
        ];
    }
}

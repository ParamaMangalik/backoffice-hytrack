<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Polyclinic;
use App\Models\Staff;
use App\Models\User;
use App\Services\QueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PolyclinicCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_create_read_update_and_delete_a_polyclinic(): void
    {
        $staff = Staff::factory()->create();
        $this->actingAs($staff->user)->from('/petugas');

        $this->post('/petugas/poliklinik', ['name' => '  Mata Uji ', 'room' => 'Ruang C-101'])->assertRedirect('/petugas');
        $clinic = Polyclinic::where('polyclinic_name', 'Mata Uji')->firstOrFail();
        $this->assertSame('Ruang C-101', $clinic->room_location);

        $this->get('/petugas')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('clinicAdmin.0.name', 'Mata Uji')
            ->where('clinicAdmin.0.doctors', 0));

        $this->put("/petugas/poliklinik/{$clinic->polyclinic_id}", ['name' => 'Mata Uji 2', 'room' => ''])->assertRedirect();
        $clinic->refresh();
        $this->assertSame('Mata Uji 2', $clinic->polyclinic_name);
        $this->assertNull($clinic->room_location);

        $this->delete("/petugas/poliklinik/{$clinic->polyclinic_id}")->assertRedirect();
        $this->assertSoftDeleted($clinic);
        $this->get('/petugas')->assertInertia(fn (AssertableInertia $page) => $page->where('clinicAdmin', []));
    }

    public function test_names_are_validated_and_an_archived_name_can_be_used_again(): void
    {
        $staff = Staff::factory()->create();
        $doctor = Doctor::factory()->create();
        $clinic = $doctor->polyclinic;
        $this->actingAs($staff->user)->from('/petugas');

        $this->post('/petugas/poliklinik', ['name' => 'ab'])->assertSessionHasErrors('name');
        $this->post('/petugas/poliklinik', ['name' => $clinic->polyclinic_name])->assertSessionHasErrors('name');
        // Menyimpan poliklinik dengan namanya sendiri bukan duplikat.
        $this->put("/petugas/poliklinik/{$clinic->polyclinic_id}", ['name' => $clinic->polyclinic_name])->assertSessionHasNoErrors();

        // Poliklinik yang punya dokter juga bisa dihapus; dokternya tetap menunjuk ke sana.
        $this->delete("/petugas/poliklinik/{$clinic->polyclinic_id}")->assertRedirect();
        $this->assertSoftDeleted($clinic);
        $this->assertSame($clinic->polyclinic_name, $doctor->fresh()->polyclinic->polyclinic_name);
        $this->post('/petugas/poliklinik', ['name' => $clinic->polyclinic_name])->assertSessionHasNoErrors();
    }

    public function test_deleting_a_clinic_in_use_keeps_its_queues_and_lets_staff_finish_them(): void
    {
        $this->travelTo(Carbon::parse('2026-11-04 08:00', 'Asia/Jakarta'));
        $staff = Staff::factory()->create();
        $doctor = Doctor::factory()->create();
        $clinic = $doctor->polyclinic;
        $patient = Patient::factory()->create();
        $queue = app(QueueService::class)->book($patient, $doctor, '2026-11-04');

        $this->actingAs($staff->user)->from('/petugas')
            ->delete("/petugas/poliklinik/{$clinic->polyclinic_id}")->assertRedirect('/petugas')
            ->assertInertiaFlash('status', "Poliklinik {$clinic->polyclinic_name} dihapus dari daftar. Riwayat antreannya tetap tersimpan. "
                .'1 antrean yang masih berjalan tetap bisa diselesaikan di dashboard.');
        $this->assertSoftDeleted($clinic);
        $this->assertModelExists($queue);
        $this->assertSame($clinic->polyclinic_name, $queue->fresh()->polyclinic->polyclinic_name);

        // Hilang dari daftar master dan booking pasien datang langsung, tetapi tetap di dasbor live untuk antrean yang masih berjalan.
        $this->get('/petugas')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('clinicAdmin', [])
            ->where('clinics.0.name', "{$clinic->polyclinic_name} (dihapus)"));
        $this->getJson('/petugas/jadwal?tanggal=2026-11-04')->assertJsonPath('clinics', []);

        // Pasien tidak lagi melihatnya, dan dokternya tidak menerima booking baru.
        $other = Patient::factory()->create();
        $this->actingAs($other->user)->get('/poliklinik')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('clinics', []));
        $this->post('/kunjungan', ['doctor_id' => $doctor->doctor_id, 'date' => '2026-11-04']);
        $this->assertSame(0, $other->queues()->count());

        // Pasien yang sudah punya tiket tetap tahu harus ke mana.
        $this->actingAs($patient->user)->get('/kunjungan')->assertOk();
    }

    public function test_only_active_staff_manage_polyclinics(): void
    {
        $clinic = Polyclinic::factory()->create();
        $patient = Patient::factory()->create();

        $this->post('/petugas/poliklinik', ['name' => 'Kulit'])->assertRedirect('/masuk/internal');
        $this->actingAs($patient->user)->post('/petugas/poliklinik', ['name' => 'Kulit'])->assertForbidden();
        $this->actingAs($patient->user)->delete("/petugas/poliklinik/{$clinic->polyclinic_id}")->assertForbidden();
        $manager = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($manager)->put("/petugas/poliklinik/{$clinic->polyclinic_id}", ['name' => 'Kulit'])->assertForbidden();

        $this->assertModelExists($clinic);
        $this->assertSame(0, Polyclinic::where('polyclinic_name', 'Kulit')->count());
    }

    public function test_setup_adds_reference_data_and_a_staff_account_once(): void
    {
        $this->artisan('hytrack:setup', ['--staff' => 'petugas.rama', '--name' => 'Rama'])
            ->expectsQuestion('Kata sandi petugas (min. 10 karakter, tidak ditampilkan)', 'sandi-rahasia-123')
            ->expectsQuestion('Ulangi kata sandi', 'sandi-rahasia-123')
            ->assertSuccessful();

        $this->assertSame(3, Polyclinic::count());
        $this->assertSame(4, Doctor::count());
        $user = User::where('username', 'petugas.rama')->firstOrFail();
        $this->assertSame(UserRole::Staff, $user->role);
        $this->assertNotSame('sandi-rahasia-123', $user->password_hash);
        $this->assertSame('Rama', $user->staff->full_name);
        $this->assertSame(0, User::where('role', UserRole::Patient)->count()); // tidak ada akun demo

        // Menjalankannya lagi tidak mengubah apa pun.
        $this->artisan('hytrack:setup', ['--staff' => 'petugas.rama'])->assertSuccessful();
        $this->assertSame(3, Polyclinic::count());
        $this->assertSame(1, User::count());

        $this->post('/masuk/internal', ['username' => 'petugas.rama', 'password' => 'sandi-rahasia-123', 'as' => 'staff'])->assertRedirect('/petugas');
    }

    public function test_setup_creates_a_manager_account_that_signs_in_only_internally(): void
    {
        putenv('HYTRACK_STAFF_PASSWORD=sandi-manajer-123');
        try {
            $this->artisan('hytrack:setup', ['--manager' => 'Manajemen.Rama', '--name' => 'Rama'])->assertSuccessful();
        } finally {
            putenv('HYTRACK_STAFF_PASSWORD');
        }

        $user = User::where('username', 'manajemen.rama')->firstOrFail();
        $this->assertSame(UserRole::Manager, $user->role);
        $this->assertSame('Manajemen operasional', $user->staff->work_unit);

        // Tidak lewat login pasien, tidak juga sebagai petugas; hanya sebagai Manajemen di /masuk/internal.
        $this->post('/masuk', ['username' => 'manajemen.rama', 'password' => 'sandi-manajer-123'])
            ->assertSessionHasErrors(['username' => 'Akun petugas dan manajemen masuk melalui halaman masuk internal.']);
        $this->assertGuest();
        $this->post('/masuk/internal', ['username' => 'manajemen.rama', 'password' => 'sandi-manajer-123', 'as' => 'staff'])
            ->assertSessionHasErrors('as');
        $this->post('/masuk/internal', ['username' => 'manajemen.rama', 'password' => 'sandi-manajer-123', 'as' => 'manager'])
            ->assertRedirect('/manajemen');
        $this->get('/manajemen')->assertOk();
    }

    public function test_setup_takes_the_password_from_the_environment_without_prompting(): void
    {
        putenv('HYTRACK_STAFF_PASSWORD=pendek');
        try {
            $this->artisan('hytrack:setup', ['--staff' => 'petugas2', '--name' => 'Dua'])->assertFailed();
            $this->assertSame(0, User::count());

            putenv('HYTRACK_STAFF_PASSWORD=sandi-dari-env-123');
            $this->artisan('hytrack:setup', ['--staff' => 'petugas2', '--name' => 'Dua'])->assertSuccessful();
        } finally {
            putenv('HYTRACK_STAFF_PASSWORD');
        }

        $this->post('/masuk/internal', ['username' => 'petugas2', 'password' => 'sandi-dari-env-123', 'as' => 'staff'])->assertRedirect('/petugas');
    }

    public function test_staff_add_a_doctor_who_patients_can_book(): void
    {
        $staff = Staff::factory()->create();
        $clinic = Polyclinic::factory()->create(['polyclinic_name' => 'Mata']);
        $this->actingAs($staff->user)->from('/petugas');

        $this->post('/petugas/dokter', ['name' => '  dr. Sari, Sp.M ', 'polyclinic_id' => $clinic->polyclinic_id, 'start' => '08:00', 'end' => '12:30'])
            ->assertRedirect('/petugas');
        $doctor = Doctor::where('doctor_name', 'dr. Sari, Sp.M')->firstOrFail();
        $this->assertSame($clinic->polyclinic_id, $doctor->polyclinic_id);
        $this->assertSame('08.00–12.30', $doctor->scheduleLabel());
        $this->assertSame(Doctor::AVAILABLE, $doctor->availability_status);
        $this->get('/petugas')->assertInertia(fn (AssertableInertia $page) => $page
            ->hasFlash('status', 'Dokter dr. Sari, Sp.M ditambahkan ke Poliklinik Mata.')
            ->where('clinicAdmin.0.doctors', 1));

        // Pasien langsung bisa memilih dokter ini saat booking.
        $patient = Patient::factory()->create();
        $this->travelTo(Carbon::now('Asia/Jakarta')->setTime(7, 0));
        $queue = app(QueueService::class)->book($patient, $doctor, now('Asia/Jakarta')->toDateString());
        $this->assertSame($doctor->doctor_id, $queue->doctor_id);
    }

    public function test_a_new_doctor_is_validated(): void
    {
        $staff = Staff::factory()->create();
        $archived = Polyclinic::factory()->create();
        $archived->delete();
        $this->actingAs($staff->user)->from('/petugas');

        $this->post('/petugas/dokter', ['name' => 'dr', 'polyclinic_id' => 999, 'start' => '12:00', 'end' => '08:00'])
            ->assertSessionHasErrors(['name', 'polyclinic_id', 'end']);
        $this->post('/petugas/dokter', ['name' => 'dr. Budi', 'polyclinic_id' => $archived->polyclinic_id, 'start' => '08:00', 'end' => '12:00'])
            ->assertSessionHasErrors('polyclinic_id');
        $this->assertSame(0, Doctor::count());
        $this->post('/petugas/dokter', ['name' => 'dr. Budi'])->assertSessionHasErrors(['polyclinic_id', 'start', 'end']);

        // Pasien tidak bisa menambah dokter.
        $this->actingAs(Patient::factory()->create()->user)->post('/petugas/dokter', ['name' => 'dr. X'])->assertForbidden();
    }

    public function test_staff_list_update_and_archive_a_doctor(): void
    {
        $staff = Staff::factory()->create();
        $doctor = Doctor::factory()->create(['doctor_name' => 'dr. Lama']);
        $other = Polyclinic::factory()->create(['polyclinic_name' => 'Kulit']);
        $this->actingAs($staff->user)->from('/petugas');

        $this->get('/petugas')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('doctorAdmin.0.name', 'dr. Lama')
            ->where('doctorAdmin.0.start', '09:00')
            ->where('doctorAdmin.0.queues', 0));

        $this->put("/petugas/dokter/{$doctor->doctor_id}", ['name' => 'dr. Baru', 'polyclinic_id' => $other->polyclinic_id, 'start' => '13:00', 'end' => '16:00'])
            ->assertRedirect('/petugas');
        $doctor->refresh();
        $this->assertSame('dr. Baru', $doctor->doctor_name);
        $this->assertSame($other->polyclinic_id, $doctor->polyclinic_id);
        $this->assertSame('13.00–16.00', $doctor->scheduleLabel());

        $this->delete("/petugas/dokter/{$doctor->doctor_id}")->assertRedirect();
        $this->assertSoftDeleted($doctor);
        $this->get('/petugas')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('doctorAdmin', [])
            ->where('clinicAdmin.0.doctors', 0));
        // Dokter yang diarsipkan tidak bisa diubah atau dipesan lagi.
        $this->put("/petugas/dokter/{$doctor->doctor_id}", ['name' => 'dr. X', 'polyclinic_id' => $other->polyclinic_id, 'start' => '08:00', 'end' => '09:00'])->assertNotFound();
    }

    public function test_a_doctor_with_ongoing_queues_keeps_its_place_and_history(): void
    {
        $this->travelTo(Carbon::parse('2026-11-04 07:00', 'Asia/Jakarta'));
        $staff = Staff::factory()->create();
        $first = Doctor::factory()->create();
        $second = Doctor::factory()->create(['polyclinic_id' => $first->polyclinic_id]);
        $queues = app(QueueService::class);
        $queue = $queues->book(Patient::factory()->create(), $first, '2026-11-04');
        $this->actingAs($staff->user)->from('/petugas');

        // Antrean yang masih berjalan menahan penghapusan dan perpindahan poliklinik.
        $this->delete("/petugas/dokter/{$first->doctor_id}");
        $this->get('/petugas')->assertInertia(fn (AssertableInertia $page) => $page
            ->hasFlash('error', 'Dokter ini masih punya 1 antrean berjalan. Selesaikan atau batalkan dulu antreannya.'));
        $this->assertNotSoftDeleted($first);
        $this->put("/petugas/dokter/{$first->doctor_id}", ['name' => $first->doctor_name, 'polyclinic_id' => Polyclinic::factory()->create()->polyclinic_id, 'start' => '09:00', 'end' => '12:00']);
        $this->assertSame($queue->polyclinic_id, $first->fresh()->polyclinic_id);

        // Setelah antreannya selesai, dokter bisa diarsipkan; riwayat dan huruf tiket dokter lain tetap.
        $queues->cancel($queue, true);
        $this->assertSame('B', $second->ticketPrefix());
        $this->delete("/petugas/dokter/{$first->doctor_id}")->assertSessionHasNoErrors();
        $this->assertSoftDeleted($first);
        $this->assertSame($first->doctor_name, $queue->fresh()->doctor->doctor_name);
        $this->assertSame('B', $second->fresh()->ticketPrefix());

        // Dokter yang punya akun petugas dokter tidak bisa dihapus.
        Staff::factory()->create(['doctor_id' => $second->doctor_id]);
        $this->delete("/petugas/dokter/{$second->doctor_id}");
        $this->assertNotSoftDeleted($second);
    }
}

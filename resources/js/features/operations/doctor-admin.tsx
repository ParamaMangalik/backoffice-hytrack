import { usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { DeleteDialog } from '@/components/delete-dialog';
import { Notice } from '@/components/ui';
import { useAction } from '@/lib/live';
import type { ClinicRow } from './clinic-admin';

export const DOCTORS = 'Data dokter';

export interface DoctorRow {
  id: number;
  name: string;
  clinicId: number;
  clinic: string;
  clinicArchived: boolean;
  start: string;
  end: string;
  queues: number;
}

/** CRUD tabel master dokter, berpasangan dengan "Data poliklinik". Semua aturan dicek server. */
export function DoctorAdmin({ doctors, clinics }: { doctors: DoctorRow[]; clinics: ClinicRow[] }) {
  const [editingId, setEditingId] = useState<number | null>(null);
  // Dicari ulang setiap kali, jadi formulir tertutup begitu dokter itu dihapus.
  const editing = doctors.find((doctor) => doctor.id === editingId);
  const [removing, setRemoving] = useState<DoctorRow | null>(null);
  const { flash } = usePage();
  return (
    <div className="booking-layout">
      <section className="card stack booking-list">
        {flash.status && (
          <Notice tone="green" role="status">
            {flash.status}
          </Notice>
        )}
        <div className="table-scroll">
          <table>
            <thead>
              <tr>
                <th>Nama dokter</th>
                <th>Poliklinik</th>
                <th>Jam praktik</th>
                <th>Antrean</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              {doctors.map((doctor) => (
                <tr key={doctor.id} className={editing?.id === doctor.id ? 'next-row' : ''}>
                  <td>
                    <strong>{doctor.name}</strong>
                  </td>
                  <td>
                    {doctor.clinic}
                    {doctor.clinicArchived && <span className="muted"> · diarsipkan</span>}
                  </td>
                  <td>
                    {doctor.start.replace(':', '.')}–{doctor.end.replace(':', '.')}
                  </td>
                  <td>{doctor.queues}</td>
                  <td className="row-actions">
                    <button
                      className="text-button"
                      aria-pressed={editing?.id === doctor.id}
                      onClick={() => setEditingId(editingId === doctor.id ? null : doctor.id)}
                    >
                      Ubah
                    </button>
                    <button className="text-button danger" onClick={() => setRemoving(doctor)}>
                      Hapus
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {!doctors.length && (
          <p className="empty muted" role="status">
            Belum ada dokter. Tambahkan lewat formulir.
          </p>
        )}
        <div className="table-footer">
          <span>{doctors.length} dokter</span>
          <span>Dokter yang dihapus hilang dari daftar dan booking; riwayat antreannya tetap.</span>
        </div>
      </section>
      <div className="stack">
        {editing ? (
          <DoctorForm
            key={editing.id}
            doctor={editing}
            clinics={clinics}
            onDone={() => setEditingId(null)}
          />
        ) : (
          <DoctorForm key="new" clinics={clinics} />
        )}
      </div>
      {removing && (
        <DeleteDialog
          url={`/petugas/dokter/${removing.id}`}
          title="Hapus dokter?"
          description="Dokter berikut akan dihapus dari daftar."
          name={removing.name}
          details={[
            `Poliklinik ${removing.clinic}`,
            `${removing.start.replace(':', '.')}–${removing.end.replace(':', '.')} · ${removing.queues} antrean terkait`,
          ]}
          note={[
            'Dokter tidak lagi muncul di daftar dan pilihan booking.',
            'Riwayat antrean dan pemeriksaan dokter ini tetap tersimpan.',
            'Dokter yang masih punya antrean berjalan tidak bisa dihapus.',
          ]}
          onClose={() => setRemoving(null)}
        />
      )}
    </div>
  );
}

function DoctorForm({
  doctor,
  clinics,
  onDone,
}: {
  doctor?: DoctorRow;
  clinics: ClinicRow[];
  onDone?: () => void;
}) {
  const { busy, error, send } = useAction();
  const [name, setName] = useState(doctor?.name ?? '');
  // Dokter di poliklinik yang diarsipkan harus dipindah ke poliklinik aktif saat diubah.
  const [clinicId, setClinicId] = useState(
    doctor && !doctor.clinicArchived ? String(doctor.clinicId) : '',
  );
  const [start, setStart] = useState(doctor?.start ?? '08:00');
  const [end, setEnd] = useState(doctor?.end ?? '12:00');
  function submit(event: FormEvent) {
    event.preventDefault();
    const data = { name, polyclinic_id: clinicId, start, end };
    if (doctor) send('put', `/petugas/dokter/${doctor.id}`, data, onDone);
    else send('post', '/petugas/dokter', data, () => setName(''));
  }
  return (
    <section className="card stack walk-in" aria-label={doctor ? 'Ubah dokter' : 'Tambah dokter'}>
      <h3>{doctor ? `Ubah ${doctor.name}` : 'Tambah dokter'}</h3>
      <form className="stack" onSubmit={submit}>
        <label>
          <span>Nama dokter</span>
          <input
            required
            minLength={3}
            maxLength={100}
            value={name}
            placeholder="Contoh: dr. Sari Wulandari, Sp.M"
            onChange={(e) => setName(e.target.value)}
          />
        </label>
        <label>
          <span>Poliklinik</span>
          <select required value={clinicId} onChange={(e) => setClinicId(e.target.value)}>
            <option value="" disabled>
              Pilih poliklinik
            </option>
            {clinics.map((clinic) => (
              <option key={clinic.id} value={clinic.id}>
                {clinic.name}
              </option>
            ))}
          </select>
        </label>
        <div className="doctor-hours">
          <label>
            <span>Jam mulai</span>
            <input type="time" required value={start} onChange={(e) => setStart(e.target.value)} />
          </label>
          <label>
            <span>Jam selesai</span>
            <input type="time" required value={end} onChange={(e) => setEnd(e.target.value)} />
          </label>
        </div>
        {error && (
          <Notice tone="warning" role="alert">
            {error}
          </Notice>
        )}
        <div className="booking-filter-actions">
          <button className="button" disabled={busy || !clinics.length}>
            {doctor ? 'Simpan perubahan' : 'Tambah dokter'}
          </button>
          {doctor && (
            <button type="button" className="text-button" onClick={onDone}>
              Batal
            </button>
          )}
        </div>
      </form>
    </section>
  );
}

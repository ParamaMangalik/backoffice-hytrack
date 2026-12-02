<?php

namespace App\Enums;

enum PrescriptionStatus: string
{
    case Received = 'received';
    case Preparing = 'preparing';
    // Pemeriksaan akhir: obat sudah disiapkan dan dicek ulang sebelum pasien dipanggil (Figma 43:2 frame 08).
    case Checking = 'checking';
    case Ready = 'ready';
    case Completed = 'completed';
    // Resep dikembalikan ke dokter penulis resep; konfirmasi baru dari dokter membukanya kembali.
    case Returned = 'returned';

    /** Resep diterima → obat disiapkan → pemeriksaan akhir → siap diambil → diserahkan (oleh petugas). */
    public function next(): ?self
    {
        return match ($this) {
            self::Received => self::Preparing,
            self::Preparing => self::Checking,
            self::Checking => self::Ready,
            self::Ready => self::Completed,
            self::Completed, self::Returned => null,
        };
    }

    /** Teks yang dibaca pasien (Figma 43:2 frame 08). */
    public function label(): string
    {
        return match ($this) {
            self::Received => 'Resep diterima',
            self::Preparing => 'Obat disiapkan',
            self::Checking => 'Pemeriksaan akhir',
            self::Ready => 'Siap diambil',
            self::Completed => 'Sudah diserahkan',
            self::Returned => 'Resep ditinjau ulang dokter',
        };
    }

    /** Teks yang dibaca petugas farmasi (Figma 47:2 frame 22). */
    public function staffLabel(): string
    {
        return match ($this) {
            self::Received => 'Belum diproses',
            self::Preparing => 'Diproses',
            self::Checking => 'Pemeriksaan akhir',
            self::Ready => 'Siap diambil',
            self::Completed => 'Diserahkan',
            self::Returned => 'Dikembalikan ke dokter',
        };
    }
}

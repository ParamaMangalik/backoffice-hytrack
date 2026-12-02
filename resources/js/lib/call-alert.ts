import type { CallAlert } from '@/types';

/** Panggilan yang lebih tua dari ini tidak dibunyikan saat halaman baru dibuka. */
export const FRESH_SECONDS = 180;

/** Bunyikan hanya panggilan baru yang belum terdengar dan masih segar. */
export function shouldAlert(alert: CallAlert | null | undefined, lastSeen: number): boolean {
  return !!alert && alert.id > lastSeen && alert.age <= FRESH_SECONDS;
}

import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { shouldAlert } from '@/lib/call-alert';
import { isActive, useLightPoll } from '@/lib/live';
import type { CallAlert } from '@/types';

/**
 * Suara, getar, dan notifikasi sistem saat pasien dipanggil (ke dokter, panggil ulang, ambil obat)
 * atau gilirannya sudah dekat. Hanya bekerja selama halaman HyTrack terbuka: datanya datang dari
 * polling, bukan push. Browser baru mengizinkan suara setelah pasien menekan "Nyalakan".
 */

const SEEN = 'hytrack.callAlert.seen';
const ENABLED = 'hytrack.callAlert.enabled';

// localStorage bisa tidak tersedia (mode privat, data situs diblokir): fitur tetap jalan tanpa ingatan.
function read(key: string): string | null {
  try {
    return window.localStorage.getItem(key);
  } catch {
    return null;
  }
}
function write(key: string, value: string) {
  try {
    window.localStorage.setItem(key, value);
  } catch {
    // diabaikan
  }
}
// Cadangan bila localStorage tidak tersedia, supaya panggilan yang sama tidak berbunyi berulang.
let seenInMemory = 0;
const lastSeen = () => Math.max(Number(read(SEEN) ?? 0), seenInMemory);

let audio: AudioContext | null = null;
function unlockAudio() {
  const Context =
    window.AudioContext ??
    (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
  if (!Context) return;
  audio ??= new Context();
  void audio.resume();
}

/** "Ding-dong" dua kali, dibuat dengan Web Audio tanpa file suara. */
function chime() {
  if (!audio) return;
  void audio.resume();
  const start = audio.currentTime + 0.05;
  [0, 0.9].forEach((offset) => {
    [
      [880, 0],
      [660, 0.35],
    ].forEach(([frequency, delay]) => {
      const at = start + offset + delay;
      const osc = audio!.createOscillator();
      const gain = audio!.createGain();
      osc.type = 'sine';
      osc.frequency.value = frequency;
      gain.gain.setValueAtTime(0.0001, at);
      gain.gain.exponentialRampToValueAtTime(0.35, at + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, at + 0.5);
      osc.connect(gain).connect(audio!.destination);
      osc.start(at);
      osc.stop(at + 0.55);
    });
  });
}

/** Notifikasi sistem. Chrome Android hanya menerimanya lewat service worker. */
async function systemNotify(alert: CallAlert) {
  if (!('Notification' in window) || Notification.permission !== 'granted') return;
  const body = alert.action ? `${alert.message} ${alert.action}` : alert.message;
  const options = {
    body,
    tag: 'hytrack-call',
    renotify: true,
    icon: '/assets/logo-hytrack.png',
    vibrate: [300, 150, 300],
  } as NotificationOptions;
  try {
    const registration =
      'serviceWorker' in navigator ? await navigator.serviceWorker.getRegistration('/') : undefined;
    if (registration) await registration.showNotification('HyTrack', options);
    else new Notification('HyTrack', options);
  } catch {
    // Notifikasi sistem ditolak perangkat: suara dan kartu di layar tetap tampil.
  }
}

async function enableNotifications() {
  unlockAudio();
  chime(); // contoh bunyi, sekaligus membuka izin suara di browser
  navigator.vibrate?.(200);
  try {
    if ('serviceWorker' in navigator) await navigator.serviceWorker.register('/sw.js');
    if ('Notification' in window && Notification.permission === 'default') {
      await Notification.requestPermission();
    }
  } catch {
    // Tanpa izin notifikasi sistem, suara dan getar tetap bekerja selama halaman terbuka.
  }
}

export function CallAlerts() {
  const { props } = usePage();
  const alert = props.callAlert;
  const watching = isActive(props.visit) || !!alert;
  const [enabled, setEnabled] = useState(() => read(ENABLED) === '1');
  const [later, setLater] = useState(false);
  const [shown, setShown] = useState<CallAlert | null>(null);
  const [checkedId, setCheckedId] = useState<number | null>(null);
  // Panggilan baru dari server: tampilkan kartunya bila belum pernah terdengar dan masih segar.
  if (alert && alert.id !== checkedId) {
    setCheckedId(alert.id);
    if (shouldAlert(alert, lastSeen())) setShown(alert);
  }
  // Halaman tanpa polling (mis. Beranda) tetap menerima panggilan.
  useLightPoll(['callAlert', 'unread', 'visit'], watching);

  // Browser butuh satu sentuhan setelah halaman dibuka sebelum suara boleh diputar.
  useEffect(() => {
    if (!enabled) return;
    const unlock = () => unlockAudio();
    window.addEventListener('pointerdown', unlock, { once: true });
    window.addEventListener('keydown', unlock, { once: true });
    return () => {
      window.removeEventListener('pointerdown', unlock);
      window.removeEventListener('keydown', unlock);
    };
  }, [enabled]);

  // Bunyi, getar, dan notifikasi sekali per panggilan, lalu ingat agar tidak berulang.
  useEffect(() => {
    if (!shown || shown.id <= lastSeen()) return;
    seenInMemory = shown.id;
    write(SEEN, String(shown.id));
    if (read(ENABLED) === '1') {
      chime();
      navigator.vibrate?.([300, 150, 300, 150, 300]);
      void systemNotify(shown);
    }
  }, [shown]);

  return (
    <>
      {shown && (
        <div className="call-alert" role="alert">
          <span className="call-alert-icon" aria-hidden="true">
            🔔
          </span>
          <div>
            <strong>{shown.message}</strong>
            {shown.action && <p>{shown.action}</p>}
          </div>
          <button type="button" className="button solid" onClick={() => setShown(null)}>
            Oke
          </button>
        </div>
      )}
      {watching && !enabled && !later && (
        <div className="call-alert-setup" role="region" aria-label="Suara panggilan">
          <p>
            <strong>Nyalakan suara panggilan</strong>
            HP berbunyi dan bergetar saat nomor Anda dipanggil, selama HyTrack terbuka.
          </p>
          <div>
            <button type="button" className="text-button" onClick={() => setLater(true)}>
              Nanti
            </button>
            <button
              type="button"
              className="button solid"
              onClick={() => {
                void enableNotifications();
                write(ENABLED, '1');
                setEnabled(true);
              }}
            >
              Nyalakan
            </button>
          </div>
        </div>
      )}
    </>
  );
}

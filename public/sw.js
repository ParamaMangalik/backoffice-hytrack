// Service worker kecil untuk notifikasi panggilan HyTrack (Chrome Android hanya menampilkan
// notifikasi sistem lewat service worker). Tidak menyimpan cache dan tidak menerima push.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

// Ketuk notifikasi: buka (atau fokuskan) halaman kunjungan.
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
      const open = windows.find((client) => new URL(client.url).origin === self.location.origin);
      if (open) return open.focus();
      return self.clients.openWindow('/kunjungan');
    }),
  );
});

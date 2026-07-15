/**
 * Service Worker untuk Arthakara Admin — Web Push Notifications
 * File ini harus berada di root public/ agar scope-nya mencakup seluruh halaman admin.
 */

self.addEventListener('install', (event) => {
    // Langsung aktif tanpa menunggu halaman lama tertutup
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(clients.claim());
});

/**
 * Handle push event dari server.
 * Payload berisi JSON: { title, body, icon, badge, url, tag }
 */
self.addEventListener('push', (event) => {
    if (!event.data) return;

    let data;
    try {
        data = event.data.json();
    } catch (e) {
        data = {
            title: '🛍️ Arthakara Admin',
            body:  event.data.text(),
        };
    }

    const title = data.title || '🛍️ Arthakara Admin';
    const options = {
        body:              data.body    || 'Ada notifikasi baru.',
        icon:              data.icon    || '/assets/Logo.png',
        badge:             data.badge   || '/assets/Logo.png',
        tag:               data.tag     || 'arthakara-admin',
        data:              { url: data.url || '/admin/orders' },
        requireInteraction: true,       // Notifikasi tidak hilang otomatis di mobile
        vibrate:           [200, 100, 200],
        actions: [
            { action: 'view', title: 'Lihat Order' },
            { action: 'close', title: 'Tutup' },
        ],
    };

    event.waitUntil(
        self.registration.showNotification(title, options)
    );
});

/**
 * Handle klik notifikasi — buka halaman order di browser.
 */
self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    if (event.action === 'close') return;

    const targetUrl = event.notification.data?.url || '/admin/orders';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            // Jika sudah ada tab admin terbuka, fokus ke sana
            for (const client of clientList) {
                if (client.url.includes('/admin') && 'focus' in client) {
                    client.navigate(targetUrl);
                    return client.focus();
                }
            }
            // Jika tidak ada, buka tab baru
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
        })
    );
});

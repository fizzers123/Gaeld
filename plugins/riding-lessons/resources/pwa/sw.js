// Service worker for the Reitstunde review PWA.
// Scope: /lessons/ (served from /lessons/sw.js without auth).

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('push', (event) => {
    let data = { title: 'Reitstunde', body: 'Es git öppis z tue! 🐴', url: '/lessons/app' };
    try {
        data = { ...data, ...event.data.json() };
    } catch {
        // keep defaults
    }

    event.waitUntil(
        self.registration.showNotification(data.title, {
            body: data.body,
            icon: '/lessons/icon.svg',
            badge: '/lessons/icon.svg',
            data: { url: data.url },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data?.url ?? '/lessons/app';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            const existing = clients.find((c) => c.url.includes('/lessons/app'));
            if (existing) {
                existing.focus();
                return undefined;
            }
            return self.clients.openWindow(url);
        }),
    );
});

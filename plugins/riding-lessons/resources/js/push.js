import { api } from './api.js';

/**
 * Web Push subscribe/unsubscribe helpers. All functions are safe to call in
 * unsupported browsers — they resolve to an 'unsupported' state instead of
 * throwing.
 */

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = window.atob(base64);
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}

function supported() {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

/** @returns {'unsupported'|'denied'|'subscribed'|'unsubscribed'} */
export async function getPushState() {
    if (!supported()) return 'unsupported';
    if (Notification.permission === 'denied') return 'denied';

    const registration = await navigator.serviceWorker.ready;
    const subscription = await registration.pushManager.getSubscription();
    return subscription ? 'subscribed' : 'unsubscribed';
}

export async function subscribeToPush(vapidPublicKey) {
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return 'denied';

    const registration = await navigator.serviceWorker.ready;
    const subscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
    });

    await api.post('/lessons/api/push/subscribe', subscription.toJSON());
    return 'subscribed';
}

export async function unsubscribeFromPush() {
    const registration = await navigator.serviceWorker.ready;
    const subscription = await registration.pushManager.getSubscription();
    if (subscription) {
        await api.post('/lessons/api/push/unsubscribe', { endpoint: subscription.endpoint });
        await subscription.unsubscribe();
    }
    return 'unsubscribed';
}

/**
 * Minimal fetch wrapper for the plugin's session-authenticated JSON API.
 * Adds the CSRF token from the Blade shell's meta tag; expired sessions
 * (401/419) bounce back to the login page.
 */
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export class ApiError extends Error {
    constructor(message, status, errors = null) {
        super(message);
        this.status = status;
        this.errors = errors;
    }
}

async function request(method, url, body = null) {
    const response = await fetch(url, {
        method,
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: body === null ? undefined : JSON.stringify(body),
    });

    if (response.status === 401 || response.status === 419) {
        window.location.href = '/login';
        throw new ApiError('Session expired', response.status);
    }

    const data = await response.json().catch(() => null);

    if (!response.ok) {
        throw new ApiError(data?.message ?? `Request failed (${response.status})`, response.status, data?.errors ?? null);
    }

    return data;
}

export const api = {
    get: (url) => request('GET', url),
    post: (url, body = {}) => request('POST', url, body),
    patch: (url, body = {}) => request('PATCH', url, body),
    delete: (url) => request('DELETE', url),
};

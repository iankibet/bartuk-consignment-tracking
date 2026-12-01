// Laravel Echo over Reverb (Pusher protocol), created on first use.
// Live updates are optional: with no VITE_REVERB_APP_KEY, getEcho() returns null
// and pages simply don't update live. Channel auth hits POST /broadcasting/auth
// with the same bearer token the API uses (see bootstrap/app.php).
import { getApiClient, getAuthStrategy } from '@iankibetsh/sh-core';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

let echo = null;

export function getEcho() {
    const key = import.meta.env.VITE_REVERB_APP_KEY;
    if (!key) return null;
    if (echo) return echo;

    const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'https';
    window.Pusher = Pusher;
    echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: import.meta.env.VITE_REVERB_HOST ?? window.location.hostname,
        wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authorizer: (channel) => ({
            authorize(socketId, callback) {
                const token = getAuthStrategy()?.getToken?.();
                fetch('/broadcasting/auth', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
                    body: JSON.stringify({ socket_id: socketId, channel_name: channel.name }),
                })
                    .then((res) => (res.ok ? res.json() : Promise.reject(new Error(`auth ${res.status}`))))
                    .then((data) => callback(null, data))
                    .catch((error) => callback(error, null));
            },
        }),
    });

    // Tag API calls with our socket id so the server's toOthers() skips this tab:
    // it already reloads after its own actions.
    echo.connector.pusher.connection.bind('connected', () => {
        getApiClient().defaults.headers.common['X-Socket-ID'] = echo.socketId();
    });

    return echo;
}

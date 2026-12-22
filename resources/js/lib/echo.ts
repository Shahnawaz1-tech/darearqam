import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

let client: Echo<'reverb'> | null = null;

/**
 * The live-update (Reverb) connection. It opens on first use, so only signed-in
 * screens that listen for something connect; public visitors never do.
 */
export function getEcho(): Echo<'reverb'> | null {
    if (client || !import.meta.env.VITE_REVERB_APP_KEY) {
        return client;
    }

    (window as Window & { Pusher?: typeof Pusher }).Pusher = Pusher;
    client = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
        wsPort: Number(import.meta.env.VITE_REVERB_PORT || 8080),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT || 443),
        forceTLS:
            (import.meta.env.VITE_REVERB_SCHEME ||
                window.location.protocol.replace(':', '')) === 'https',
        enabledTransports: ['ws', 'wss'],
    });

    return client;
}

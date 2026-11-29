import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

// ─── Laravel Echo / Reverb setup ─────────────────────────────────────────────

window.Pusher = Pusher;

// When the VITE_REVERB_* vars are left empty at build time (as in the
// published Docker image), connect back to whatever host served the page.
// The image's nginx proxies /app to Reverb on that same host and port.
const reverbScheme = import.meta.env.VITE_REVERB_SCHEME || window.location.protocol.replace(':', '');
const reverbPort = parseInt(
    import.meta.env.VITE_REVERB_PORT || window.location.port || (reverbScheme === 'https' ? '443' : '80'),
);

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
    wsPort: reverbPort,
    wssPort: reverbPort,
    forceTLS: reverbScheme === 'https',
    enabledTransports: ['ws', 'wss'],
});

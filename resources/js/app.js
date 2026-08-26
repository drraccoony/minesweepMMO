import './bootstrap';
import './game/main.js';

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js');
}

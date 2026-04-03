import './bootstrap';
import './game';

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js');
}

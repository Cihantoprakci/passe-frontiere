import './stimulus_bootstrap.js';
import './styles/base.css';
import './styles/layout.css';
import './styles/components.css';
import './styles/scene.css';
import './styles/pages.css';
import './styles/trip.css';

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js');
}

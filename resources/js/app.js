import * as Turbo from '@hotwired/turbo';
import { initSidebar, syncSidebarActive } from './modules/sidebar.js';
import { initNotifications } from './modules/notifications.js';

// Link dinavigasi secara parsial, tetapi form tetap submit normal (full reload).
Turbo.config.forms.mode = 'optin';

initSidebar();
initNotifications();
syncSidebarActive();

document.addEventListener('turbo:load', syncSidebarActive);

/**
 * Elemen `data-turbo-permanent` (sidebar & navbar) memang tidak dimuat ulang,
 * tetapi Turbo tetap meng-clone-nya di setiap navigasi. Clone = node baru,
 * sehingga animasi masuk sidebar ikut main lagi (terlihat seperti refresh).
 * Tandai <html> agar animasi masuk hanya berjalan pada load pertama.
 */
document.addEventListener('turbo:before-render', () => {
    document.documentElement.classList.add('turbo-navigated');
});

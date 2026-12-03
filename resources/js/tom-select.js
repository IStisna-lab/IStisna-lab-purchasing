import TomSelect from 'tom-select';
import 'tom-select/dist/css/tom-select.default.min.css';

/**
 * Bersihkan markup TomSelect yang tertinggal saat halaman dipulihkan
 * dari cache Turbo (instance JS-nya hilang, tetapi wrapper tetap ada).
 */
function removeStaleWrapper(el) {
    const wrapper = el.nextElementSibling;
    if (wrapper && wrapper.classList.contains('ts-wrapper')) {
        wrapper.remove();
        el.classList.remove('tomselected', 'ts-hidden-accessible');
    }
}

/**
 * TomSelect menyalin seluruh class elemen asli (termasuk "searchable-select")
 * ke wrapper-nya. Selector `.searchable-select` karena itu juga menemukan
 * wrapper, dan init kedua (mis. saat event turbo:load) akan membungkus wrapper
 * sekali lagi. Wrapper hasil bungkus kedua memakai style `ts-hidden-accessible`
 * (lebar 1px + ter-clip), sehingga field PIC dan dropdown-nya seolah hilang.
 * Jadi init hanya boleh dijalankan untuk elemen form asli.
 */
function isTomSelectHost(el) {
    return (
        (el instanceof HTMLSelectElement || el instanceof HTMLInputElement) &&
        !el.classList.contains('ts-wrapper')
    );
}

function initTomSelect() {
    document.querySelectorAll('.searchable-select').forEach((el) => {
        if (!isTomSelectHost(el) || el.tomselect) return;
        removeStaleWrapper(el);
        const allowCreate = el.dataset.create === 'true';

        new TomSelect(el, {
            create: allowCreate,
            createOnBlur: allowCreate,
            openOnFocus: true,
            // Opsi PIC membawa data-search berisi nama + NIK + inisial,
            // supaya pencarian seperti "ASH" atau "041.6" tetap menemukan orangnya.
            searchField: ['text', 'search'],
            sortField: {
                field: 'text',
                direction: 'asc',
            },
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initTomSelect);
} else {
    initTomSelect();
}

document.addEventListener('turbo:load', initTomSelect);

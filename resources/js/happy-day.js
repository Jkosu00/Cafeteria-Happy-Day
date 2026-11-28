import './tema';
import './jornada';
if (document.querySelector('[data-pos]')) import('./mostrador');
import 'bootstrap/js/dist/collapse';

const passwordToggle = document.querySelector('[data-toggle-password]');
if (passwordToggle) {
    const password = document.getElementById(passwordToggle.getAttribute('aria-controls'));
    const updatePasswordVisibility = visible => {
        password.type = visible ? 'text' : 'password';
        passwordToggle.textContent = visible ? 'Ocultar' : 'Mostrar';
        passwordToggle.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
    };
    updatePasswordVisibility(false);
    passwordToggle.hidden = false;
    passwordToggle.addEventListener('click', () => updatePasswordVisibility(password.type === 'password'));
    password.form.addEventListener('submit', () => updatePasswordVisibility(false));
    window.addEventListener('pageshow', () => updatePasswordVisibility(false));
}


const lineEditor = document.querySelector('[data-line-editor]');
if (lineEditor) {
    const template = document.querySelector('#line-template');
    const display = new Intl.NumberFormat('es-SV', {minimumFractionDigits:2, maximumFractionDigits:2});
    let index = lineEditor.querySelectorAll('[data-row]').length;
    const update = () => {
        let debit = 0, credit = 0;
        for (const row of lineEditor.querySelectorAll('[data-row]')) {
            debit += Math.round(Number(row.querySelector('[data-debit]').value || 0) * 100);
            credit += Math.round(Number(row.querySelector('[data-credit]').value || 0) * 100);
        }
        for (const [field, value] of Object.entries({debit, credit, difference:debit-credit})) {
            document.querySelector('[data-total="'+field+'"]').textContent = display.format(value/100);
        }
    };
    document.querySelector('[data-add-line]').addEventListener('click', () => {
        const clone = template.content.cloneNode(true);
        for (const control of clone.querySelectorAll('[name]')) control.name = control.name.replace('INDEX',String(index));
        index++;
        const select = clone.querySelector('select');
        lineEditor.append(clone);
        select.focus();
    });
    lineEditor.addEventListener('click', event => {
        const remove = event.target.closest('[data-remove]');
        if (!remove || lineEditor.querySelectorAll('[data-row]').length <= 2) return;
        remove.closest('[data-row]').remove();
        document.querySelector('[data-add-line]').focus();
        update();
    });
    lineEditor.addEventListener('input', update);
    update();
}

for (const form of document.querySelectorAll('[data-busy]')) {
    form.addEventListener('submit', event => {
        const button = event.submitter;
        if (!button) return;
        button.disabled = true;
        button.textContent = button.dataset.busyLabel || 'Guardando…';
    });
}

const photo = document.querySelector('[data-gallery]');
if (photo) {
    const images = JSON.parse(photo.dataset.gallery);
    let selection = 0;
    const img = photo.querySelector('img');
    const caption = photo.querySelector('figcaption');
    photo.querySelector('button').addEventListener('click', () => {
        selection = (selection + 1) % images.length;
        [img.src, img.alt, caption.textContent] = images[selection];
        if (!matchMedia('(prefers-reduced-motion: reduce)').matches) img.animate([{opacity:.4},{opacity:1}],220);
    });
}


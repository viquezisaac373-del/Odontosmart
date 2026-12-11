/* Ventanas unificadas OdontoSmart. Sin dependencia de CDN.
 * Fondo desenfocado; únicamente el botón X puede cancelar o cerrar el modal.
 * Los botones de confirmar ejecutan la acción expresamente elegida.
 */
(function () {
    'use strict';
    let dialog = null;
    let previousFocus = null;

    function construir() {
        if (dialog) return dialog;
        dialog = document.createElement('dialog');
        dialog.className = 'od-dialog';
        dialog.setAttribute('aria-labelledby', 'od-dialog-title');
        dialog.setAttribute('aria-describedby', 'od-dialog-message');
        const card = document.createElement('div');
        card.className = 'od-dialog-card';
        const header = document.createElement('div');
        header.className = 'od-dialog-header';
        const headings = document.createElement('div');
        const eyebrow = document.createElement('span');
        eyebrow.className = 'od-dialog-eyebrow';
        eyebrow.textContent = 'OdontoSmart · Clínica Dental';
        const h = document.createElement('h2');
        h.id = 'od-dialog-title';
        headings.append(eyebrow, h);
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'od-dialog-close';
        close.textContent = '×';
        close.setAttribute('aria-label', 'Cerrar ventana');
        header.append(headings, close);
        const message = document.createElement('p');
        message.id = 'od-dialog-message';
        const footer = document.createElement('div');
        footer.className = 'od-dialog-footer';
        const accept = document.createElement('button');
        accept.type = 'button';
        accept.className = 'od-dialog-accept';
        footer.append(accept);
        card.append(header, message, footer);
        dialog.append(card);
        document.body.append(dialog);

        // Un cierre accidental mediante Escape o clic fuera no está permitido.
        dialog.addEventListener('cancel', function (event) { event.preventDefault(); });
        close.addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('close', function () {
            const onCancel = dialog._odOnCancel;
            dialog._odOnCancel = null;
            if (typeof onCancel === 'function') onCancel();
            if (previousFocus && document.contains(previousFocus)) previousFocus.focus();
            previousFocus = null;
        });
        return dialog;
    }

    function abrir({ title, message, kind, confirmLabel, onConfirm, onCancel }) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded',
                () => abrir({ title, message, kind, confirmLabel, onConfirm, onCancel }),
                { once: true });
            return;
        }
        const dlg = construir();
        if (dlg.open) return;
        previousFocus = document.activeElement;
        dlg.dataset.kind = kind || 'info';
        dlg.querySelector('#od-dialog-title').textContent = title || 'Aviso';
        dlg.querySelector('#od-dialog-message').textContent = message || '';
        const footer = dlg.querySelector('.od-dialog-footer');
        const accept = dlg.querySelector('.od-dialog-accept');
        const old = accept.cloneNode(true);
        accept.replaceWith(old);
        old.textContent = confirmLabel || 'Continuar';
        old.hidden = typeof onConfirm !== 'function';
        footer.hidden = old.hidden;
        dlg._odOnCancel = onCancel || null;
        if (typeof onConfirm === 'function') {
            old.addEventListener('click', function () {
                dlg._odOnCancel = null;
                dlg.close();
                onConfirm();
            }, { once: true });
        }
        dlg.showModal();
        dlg.querySelector('.od-dialog-close').focus();
    }

    window.OdontoDialog = {
        mostrar: function (mensaje, titulo, tipo) {
            abrir({ title: titulo || 'Aviso', message: mensaje, kind: tipo || 'info' });
        },
        confirmarFormulario: function (evento, formulario, mensaje) {
            if (evento) evento.preventDefault();
            abrir({
                title: 'Confirmar acción',
                message: mensaje || '¿Querés continuar con esta operación?',
                kind: 'warning',
                confirmLabel: 'Sí, continuar',
                onConfirm: function () { HTMLFormElement.prototype.submit.call(formulario); }
            });
            return false;
        },
        confirmarEnlace: function (evento, enlace, mensaje) {
            if (evento) evento.preventDefault();
            abrir({
                title: 'Confirmar acción',
                message: mensaje || '¿Querés continuar?',
                kind: 'warning',
                confirmLabel: 'Sí, continuar',
                onConfirm: function () {
                    const url = new URL(enlace.href, location.href);
                    if (url.origin === location.origin) window.location.assign(url.href);
                }
            });
            return false;
        }
    };

    document.addEventListener('submit', function (event) {
        const form = event.target.closest('form[data-odonto-confirm]');
        if (!form || form.dataset.odontoConfirmed === 'true') return;
        event.preventDefault();
        const submitter = event.submitter || null;
        abrir({
            title: 'Confirmar operación',
            message: form.dataset.odontoConfirm || '¿Querés continuar?',
            kind: 'warning',
            confirmLabel: 'Sí, eliminar',
            onConfirm: function () {
                form.dataset.odontoConfirmed = 'true';
                if (typeof form.requestSubmit === 'function') form.requestSubmit(submitter);
                else HTMLFormElement.prototype.submit.call(form);
            }
        });
    }, true);

    document.addEventListener('DOMContentLoaded', function () {
        const element = document.getElementById('odonto-flash');
        if (!element) return;
        try {
            const f = JSON.parse(element.textContent || '{}');
            if (f && typeof f.mensaje === 'string' && f.mensaje) {
                window.OdontoDialog.mostrar(f.mensaje, f.titulo || 'Aviso', f.tipo || 'info');
            }
        } catch (err) { console.warn('No se pudo mostrar el mensaje del sistema.'); }
    });
})();

// Keep the model and its controls mounted while the submitted values are locked.
export function lockConfirm(form, locked) {
    if (locked) form.querySelector('[data-error-summary]').textContent = '';
    const body = form.querySelector('[data-confirm-body]');
    body.setAttribute('aria-busy', String(locked));
    form.querySelector('[data-money-fields]').inert = locked;
    for (const input of body.querySelectorAll('input:not([type=hidden]), textarea')) input.readOnly = locked;
    for (const choice of body.querySelectorAll('[data-choice]')) {
        const text = choice.parentElement.querySelector('[data-selection]');
        const selected = choice.querySelector('option:checked, [aria-checked=true], [data-checked]');
        const toggle = choice.querySelector('[role=checkbox], [role=switch]');
        const value = toggle ? (toggle.ariaChecked === 'true' ? 'เลือกแล้ว' : 'ไม่ได้เลือก') : selected?.textContent.trim();
        text.textContent = locked ? value || '—' : '';
        choice.hidden = locked;
        text.hidden = !locked;
    }
    for (const button of body.querySelectorAll('[data-cancel], [type=submit]')) {
        button.setAttribute('aria-disabled', String(locked || button.dataset.unavailable === '1'));
    }
}

export function focusError(form) {
    requestAnimationFrame(() => {
        if (!form.closest('dialog')?.open || form.querySelector('[aria-busy=true]')) return;
        const invalid = form.querySelectorAll('[aria-invalid=true]');
        const first = invalid[0] || form.querySelector('[data-confirm-error]');
        if (!first) return;
        if (invalid.length > 1) {
            const summary = form.querySelector('[data-error-summary]');
            summary.textContent = `มี ${invalid.length} ช่องที่ต้องแก้`;
            first.setAttribute('aria-describedby', `${summary.id} ${first.getAttribute('aria-describedby') || ''}`.trim());
        }
        first.focus();
        first.scrollIntoView({block: 'nearest'});
    });
}

export async function confirmAction(form, wire) {
    const status = form.querySelector('[data-saving]');
    if (!status.hidden) return;
    lockConfirm(form, true);
    status.hidden = false;
    status.focus();
    try {
        await wire.$call(form.dataset.confirm);
    } catch {
        // The workspace interceptor handles expired sessions and transport failures.
    } finally {
        status.hidden = true;
        lockConfirm(form, false);
        focusError(form);
    }
}

document.addEventListener('click', event => {
    const cancel = event.target.closest('[data-cancel]');
    if (cancel && cancel.getAttribute('aria-disabled') !== 'true') cancel.closest('dialog').close();
});

document.addEventListener('cancel', event => {
    const form = event.target.querySelector?.('form[data-confirm]');
    if (form?.querySelector('[aria-busy=true]') && !form.querySelector('[data-outcome-action=hide]')) event.preventDefault();
}, true);

import { initMoneyWrites, moneyCalls } from './write-outcome.js';

/*
 * E01-S6 workspace switcher client guards (ux-spec-workspace-switcher §4–§6, §9).
 *
 * - Captures a form baseline only after the form holds its hydrated server
 *   values, so prefilled defaults (today's date, current account name) never
 *   count as unsaved changes.
 * - Intercepts [data-ws-switch-form] submissions: blocks while a Livewire save
 *   is in flight, asks before discarding unsaved form state, then submits the
 *   real POST form (full-page reload). "อยู่ต่อ" restores the exact draft and
 *   reopens the form modal.
 * - Shows a 4-second role="status" toast after a successful switch.
 * - Shows the stale-tab modal when Livewire answers HTTP 409 +
 *   X-Workspace-Stale (preserving typed values for copying, no auto-switch,
 *   no auto-resubmit). "รายการนี้ยังไม่ถูกบันทึก" only on rejected writes.
 * - Wires "ลองอีกครั้ง" retry after a failed server-side switch.
 */

// The topmost open dialog, or null. A message put anywhere else sits behind the modal backdrop and
// cannot be seen (E01-S11 TEA P1).
const activeDialog = () => {
    const dialogs = Array.from(document.querySelectorAll('dialog[open]')).reverse();

    // Document order is not stacking order: with one dialog over another, the one on top is the one
    // that receives a hit at its own centre.
    const onTop = dialogs.find((dialog) => {
        const box = dialog.getBoundingClientRect();
        const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);

        return hit !== null && dialog.contains(hit);
    });

    return onTop || dialogs[0] || null;
};

// The form of the topmost open dialog (or the dialog itself). Null when no dialog is open.
const activeDialogBody = () => {
    const dialog = activeDialog();

    return dialog ? (dialog.querySelector('form') || dialog) : null;
};

// E01-S11: a 503 from the central store is shown in place on every page, the login page included.
// It is registered before the workspace guard below, so pages without a workspace get it too.
(() => {
    if (!window.Livewire || typeof window.Livewire.interceptRequest !== 'function') {
        return;
    }

    const payloadOf = (request) => {
        try {
            return JSON.parse(request.options.body || '{}');
        } catch (e) {
            return {};
        }
    };

    // The lazy placeholder has its own recovery action.
    const isLazyLoad = (payload) => {
        const calls = (payload.components || []).flatMap((component) => (Array.isArray(component?.calls) ? component.calls : []));

        return calls.length > 0 && calls.every((call) => String(call?.method || '') === '__lazyLoad');
    };

    const clearStoreBusy = () => {
        document.querySelectorAll('[data-store-busy]').forEach((old) => old.remove());
    };

    // Writes the message as a role="alert" line above the component that sent the
    // request, so the form stays as it is. The 503 page carries the message and its outcome.
    const showStoreBusy = (request, html) => {
        let text = 'ระบบไม่ว่างชั่วคราว ลองใหม่อีกครั้ง';
        let outcome = 'unknown';

        try {
            const doc = new DOMParser().parseFromString(String(html || ''), 'text/html');
            const message = doc.querySelector('[data-testid="error-503-message"]');

            if (message) {
                text = message.textContent.trim() || text;
                outcome = message.dataset.outcome || outcome;
            }
        } catch (e) {
            // Keep the generic line when the page cannot be read.
        }

        let componentId = '';

        try {
            const snapshot = JSON.parse(payloadOf(request).components?.[0]?.snapshot || '{}');
            componentId = String(snapshot?.memo?.id || '');
        } catch (e) {
            componentId = '';
        }

        const host = componentId ? document.querySelector(`[wire\\:id="${CSS.escape(componentId)}"]`) : null;

        clearStoreBusy();

        // A workspace page may replace this message when a money command is unresolved.
        const event = new CustomEvent('samian:store-busy', { cancelable: true, detail: { outcome, request } });

        if (!document.dispatchEvent(event)) {
            return;
        }

        const note = document.createElement('p');
        note.setAttribute('role', 'alert');
        note.dataset.storeBusy = outcome;
        // The same caution palette as the uncertain-save callout in the workspace script.
        note.className = 'mb-3 rounded-md border border-caution bg-surface-raised px-3 py-2 text-sm text-caution';
        note.textContent = text;
        const dialog = activeDialog();

        // In a dialog the message starts below the close button.
        if (dialog) {
            note.classList.add('mt-8');
            dialog.addEventListener('close', () => note.classList.remove('mt-8'), { once: true });
        }

        (activeDialogBody() || host || document.body).prepend(note);

        if (dialog) {
            // When the dialog closes, the note goes back to the page, where it stays visible.
            // #main-content is the page's own column. The workspace panel sits outside it, so a note
            // prepended there would become a narrow column of its own and push the page aside.
            const pageHost = document.querySelector('#main-content') || (host && !host.closest('dialog') ? host : document.body);
            dialog.addEventListener('close', () => {
                if (note.isConnected) {
                    pageHost.prepend(note);
                }
            }, { once: true });
        }

        // A modal or a long page can hide the note; bring it into view.
        note.classList.add('scroll-mt-32');
        note.scrollIntoView({ block: 'center' });
    };

    // Only the store's own 503 page is handled here. Maintenance mode and abort(503) keep Livewire's default.
    const isStoreBusyPage = (html) => {
        try {
            const doc = new DOMParser().parseFromString(String(html || ''), 'text/html');

            return doc.querySelector('[data-testid="error-503-message"]') !== null;
        } catch (e) {
            return false;
        }
    };

    window.Livewire.interceptRequest(({ request, onSuccess, onError }) => {
        // The note describes the last refused request. The next success of a write or a page action makes it stale.
        onSuccess(() => {
            if (!isLazyLoad(payloadOf(request))) {
                clearStoreBusy();
            }
        });

        onError(({ response, body: responseBody, preventDefault }) => {
            if (!response || response.status !== 503 || !isStoreBusyPage(responseBody)) {
                return;
            }

            preventDefault();

            if (isLazyLoad(payloadOf(request))) {
                return;
            }

            if (moneyCalls(request).length) return;
            showStoreBusy(request, responseBody);
        });
    });
})();

(() => {
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
    const body = document.body;

    if (!body || body.dataset.workspaceActive !== '1' || window.__samianWorkspaceInit) {
        return;
    }
    window.__samianWorkspaceInit = true;
    window.moneyWrites = initMoneyWrites(body, activeDialog);

    const pendingTarget = body.dataset.workspaceTarget || '';

    const showModal = (name) => document.dispatchEvent(new CustomEvent('modal-show', { detail: { name } }));
    const closeModal = (name) => document.dispatchEvent(new CustomEvent('modal-close', { detail: { name } }));

    // ----- §9 visible role="status" toast (4s) -----
    const showToast = (message, variant = 'info') => {
        if (!message) {
            return;
        }
        const existing = $('[data-samian-toast]');
        if (existing) {
            existing.remove();
        }
        const el = document.createElement('div');
        el.setAttribute('data-samian-toast', '');
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        el.setAttribute('data-testid', 'workspace-toast');
        const palette = variant === 'info'
            ? 'border-border-subtle bg-text-primary text-surface-raised'
            : 'border-caution bg-surface-raised text-caution';
        el.className = `fixed inset-x-0 bottom-20 z-[80] mx-auto w-max max-w-[92vw] rounded-xl border px-4 py-2.5 text-center text-sm lg:bottom-8 ${palette}`;
        el.textContent = message;
        document.body.appendChild(el);
        window.setTimeout(() => el.remove(), 4000);
    };

    const switchedToast = body.dataset.workspaceSwitched || '';
    if (switchedToast !== '') {
        try {
            const url = new URL(window.location.href);
            url.searchParams.delete('switched');
            window.history.replaceState({}, '', url.toString());
        } catch (e) {
            // ignore
        }
        // The visible toast is the single role="status" announcement; the
        // server-rendered sr-only copy would duplicate it for screen readers.
        $('[data-testid="workspace-switched-toast"]')?.remove();
        window.setTimeout(() => showToast(switchedToast), 80);
    }

    // ----- §5 unsaved-form guard -----
    const ownModalSelector = '[data-testid="ws-unsaved-modal"], [data-testid="ws-stale-modal"], [data-testid="ws-mobile-sheet"], [data-testid="ws-add-modal"]';

    const isIgnoredControl = (el) => el.disabled
        || el.type === 'hidden'
        || el.type === 'submit'
        || el.type === 'button'
        || el.type === 'file'
        || el.dataset.wsIgnoreDirty !== undefined;

    const controlKey = (el) => {
        const modelAttr = Array.from(el.attributes).map((a) => a.name).find((n) => n.startsWith('wire:model'));
        const model = modelAttr ? `${modelAttr}:${el.getAttribute(modelAttr)}` : '';
        const choice = el.type === 'checkbox' || el.type === 'radio' ? `:${el.value}` : '';
        return `${model || el.name || el.id || el.tagName}:${el.type || ''}${choice}`;
    };

    // Draftable = a real form that submits a draft (has wire:submit) and is
    // not a switcher/add-workspace control form.
    const isDraftableForm = (form) => form instanceof HTMLFormElement
        && (form.hasAttribute('wire:submit') || form.hasAttribute('data-ws-draft'))
        && !form.hasAttribute('data-ws-switch-form')
        && !form.hasAttribute('data-ws-add-form');

    const controlsOf = (form) => $$('input, textarea, select', form).filter((el) => !isIgnoredControl(el));

    const snapshotForm = (form) => {
        if (!isDraftableForm(form)) {
            return;
        }
        const base = new Map();
        controlsOf(form).forEach((el) => {
            base.set(controlKey(el), {
                value: el.value ?? '',
                checked: !!el.checked,
                selected: el.tagName === 'SELECT' && el.multiple ? Array.from(el.selectedOptions).map((o) => o.value) : null,
            });
        });
        form.__wsBaseline = base;
        form.__wsReady = true;
    };

    const formDirty = (form) => {
        if (!form.__wsReady || !isDraftableForm(form)) {
            return false;
        }
        const base = form.__wsBaseline || new Map();
        let dirty = false;

        controlsOf(form).forEach((el) => {
            if (dirty) {
                return;
            }
            const b = base.get(controlKey(el));
            if (!b) {
                dirty = true;
                return;
            }
            if (el.type === 'checkbox' || el.type === 'radio') {
                if (!!el.checked !== b.checked) {
                    dirty = true;
                }
                return;
            }
            if (el.tagName === 'SELECT' && el.multiple) {
                const cur = Array.from(el.selectedOptions).map((o) => o.value);
                if (cur.join('\u0000') !== (b.selected || []).join('\u0000')) {
                    dirty = true;
                }
                return;
            }
            if ((el.value ?? '') !== b.value) {
                dirty = true;
            }
        });

        return dirty;
    };

    // Re-take the baseline after a modal form finishes hydrating: wait until
    // its field values stay unchanged for a short quiet window.
    const armForm = (form, delay = 60) => {
        if (!isDraftableForm(form)) {
            return;
        }
        const controls = controlsOf(form);
        const fingerprint = () => controls.map((el) => `${el.value ?? ''}:${el.checked ? 1 : 0}`).join('|')
            + `:${controls.length}`;

        window.clearTimeout(form.__wsReadyTimer);
        form.__wsReady = false;
        form.__wsFingerprint = fingerprint();

        const tick = (remaining) => {
            form.__wsReadyTimer = window.setTimeout(() => {
                if (!form.isConnected) {
                    return;
                }
                const now = fingerprint();
                if (now !== form.__wsFingerprint) {
                    form.__wsFingerprint = now;
                    tick(60);
                    return;
                }
                snapshotForm(form);
            }, remaining);
        };

        tick(delay);
    };

    const armOpenModalForms = (delay = 60) => {
        $$('dialog[open]').forEach((dialog) => {
            const form = $('form', dialog);
            if (form && !form.closest(ownModalSelector)) {
                armForm(form, delay);
            }
        });
    };

    const baselinePageForms = () => {
        $$('form').forEach((form) => {
            if (!isDraftableForm(form) || form.closest('dialog') || form.closest(ownModalSelector)) {
                return;
            }
            armForm(form, 40);
        });
    };

    const draftOf = (form) => controlsOf(form).map((el) => ({
        el,
        value: el.value ?? '',
        checked: !!el.checked,
        selected: el.tagName === 'SELECT' && el.multiple ? Array.from(el.selectedOptions).map((o) => o.value) : null,
    }));

    const restoreDraft = (draft) => {
        (draft || []).forEach(({ el, value, checked, selected }) => {
            if (!el || !el.isConnected) {
                return;
            }
            if (el.type === 'checkbox' || el.type === 'radio') {
                el.checked = checked;
            } else if (el.tagName === 'SELECT' && el.multiple) {
                Array.from(el.options).forEach((o) => {
                    o.selected = (selected || []).includes(o.value);
                });
            } else {
                el.value = value ?? '';
            }
        });
    };

    const findDirtyDraftForm = () => {
        const forms = $$('form').filter((form) => !form.closest(ownModalSelector) && formDirty(form));
        return forms[forms.length - 1] || null;
    };

    document.addEventListener('modal-show', (event) => {
        const name = event?.detail?.name;
        if (!name) {
            return;
        }
        if (name === 'ws-unsaved') {
            window.setTimeout(() => $('[data-testid="ws-unsaved-title"]')?.focus?.(), 30);
            return;
        }
        if (name === 'ws-stale' || name === 'ws-mobile' || name === 'ws-add') {
            return;
        }
        const dialog = $(`dialog[data-modal="${name}"]`);
        const form = dialog ? $('form', dialog) : null;
        if (form) {
            if (form.__wsSkipArmOnce) {
                form.__wsSkipArmOnce = false;
                return;
            }
            armForm(form, 60);
        }
    });

    // ----- in-flight save lock -----
    let livewireInFlight = 0;
    const showUncertainCallout = () => {
        const text = 'เชื่อมต่อไม่ได้ โหลดหน้านี้ใหม่ดูก่อนลองอีกครั้ง';
        const dialog = activeDialogBody();
        if (!dialog || dialog.querySelector('[data-write-notices]')) return window.moneyWrites.note(text);
        if (dialog.querySelector('[data-connection-error]')) return;
        const alert = document.createElement('p');
        alert.dataset.connectionError = '';
        alert.setAttribute('role', 'alert');
        alert.className = 'mt-8 text-sm text-caution';
        alert.textContent = text;
        dialog.prepend(alert);
        activeDialog().addEventListener('close', () => alert.remove(), {once: true});
    };

    const isSaving = () => livewireInFlight > 0 || $$('[data-loading="true"]').length > 0;

    const blockingReason = () => {
        if (window.moneyWrites.blockSwitch() || isSaving()) {
            return 'รอผลบันทึกก่อนสลับ';
        }
        return null;
    };


    const focusInsideDialog = (name) => {
        const dialog = $(`dialog[data-modal="${name}"]`);
        if (!dialog || !dialog.open) {
            return;
        }
        const target = $('input:not([type="hidden"]):not([disabled]), textarea:not([disabled]), select:not([disabled])', dialog)
            || $('[data-flux-heading], h1, h2, h3, h4', dialog)
            || dialog;
        if (target === dialog) {
            dialog.setAttribute('tabindex', '-1');
        } else if (target.matches('[data-flux-heading], h1, h2, h3, h4') && !target.hasAttribute('tabindex')) {
            target.setAttribute('tabindex', '-1');
        }
        target.focus({ preventScroll: false });
    };

    // "อยู่ต่อ": keep the tab, restore the draft exactly as it was, reopen the
    // form modal that was open before switching was attempted, and return
    // keyboard focus inside that form.
    const stayPending = () => {
        const pending = window.__samianPendingSwitch;
        window.__samianPendingSwitch = null;
        if (!pending) {
            return;
        }
        closeModal('ws-unsaved');
        restoreDraft(pending.draft);
        if (pending.dialogName) {
            const dialog = $(`dialog[data-modal="${pending.dialogName}"]`);
            const draftForm = dialog ? $('form', dialog) : null;
            if (draftForm) {
                draftForm.__wsSkipArmOnce = true;
            }
            window.setTimeout(() => {
                showModal(pending.dialogName);
                window.setTimeout(() => focusInsideDialog(pending.dialogName), 80);
            }, 60);
        }
    };
    window.samianStayOnWorkspace = stayPending;

    document.addEventListener('mousedown', (event) => {
        const el = event.target instanceof Element ? event.target : null;
        if (!el) {
            return;
        }
        if (el.closest('[data-testid="ws-unsaved-stay"]')) {
            event.preventDefault();
            stayPending();
        } else if (el.closest('[data-testid="ws-unsaved-discard"]')) {
            event.preventDefault();
            window.samianDiscardAndSwitch();
        }
    });

    // Escape / close on ws-unsaved behaves like "อยู่ต่อ" (§5).
    document.addEventListener('cancel', (event) => {
        const dialog = event.target;
        if (dialog instanceof HTMLDialogElement && dialog.dataset.modal === 'ws-unsaved' && window.__samianPendingSwitch) {
            event.preventDefault();
            event.stopPropagation();
            stayPending();
        }
    }, true);
    document.addEventListener('close', (event) => {
        const dialog = event.target;
        if (dialog instanceof HTMLDialogElement && dialog.dataset.modal === 'ws-unsaved' && window.__samianPendingSwitch) {
            stayPending();
        }
    }, true);

    const setSwitching = (form) => {
        const submit = form.querySelector('button[type="submit"]');
        if (!submit || submit.dataset.wsSwitching === '1') {
            return;
        }
        submit.dataset.wsSwitching = '1';
        submit.disabled = true;
        submit.setAttribute('data-loading', 'true');
        submit.setAttribute('aria-busy', 'true');
        const label = submit.querySelector('[data-testid="ws-switch-label"]') || submit;
        label.textContent = 'กำลังสลับ…';
    };

    const submitSwitch = (form) => {
        if (window.moneyWrites.blockSwitch()) {
            showToast('รอผลบันทึกก่อนสลับ', 'info');
            return;
        }
        if (window.moneyWrites.parked()) {
            location.assign('/choose-workspace');
            return;
        }
        HTMLFormElement.prototype.submit.call(form);
    };

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-ws-switch-form')) {
            return;
        }

        const blocked = blockingReason();
        if (blocked !== null) {
            event.preventDefault();
            if (blocked !== '') {
                showToast(blocked, 'info');
            }
            return;
        }

        const draftForm = findDirtyDraftForm();
        if (draftForm) {
            event.preventDefault();
            const dialog = draftForm.closest('dialog');
            window.__samianPendingSwitch = {
                form,
                draft: draftOf(draftForm),
                dialogName: dialog?.dataset.modal || null,
            };
            const targetLabel = form.querySelector('button[aria-label]')?.getAttribute('aria-label') || '';
            const labelEl = $('[data-testid="ws-unsaved-target"]');
            if (labelEl) {
                labelEl.textContent = targetLabel.replace(/^สลับไป\s*/u, '');
            }
            if (dialog && dialog.dataset.modal) {
                closeModal(dialog.dataset.modal);
            }
            closeModal('ws-mobile');
            showModal('ws-unsaved');
            return;
        }

        // Show the in-flight "กำลังสลับ…" state first, then submit the real
        // POST form natively (full-page reload into the target workspace).
        event.preventDefault();
        setSwitching(form);
        window.setTimeout(() => submitSwitch(form), 0);
    });

    // "ทิ้งแล้วสลับ": close the guard modal and submit the same real POST form
    // once with the switch indicator already showing.
    window.samianDiscardAndSwitch = () => {
        const pending = window.__samianPendingSwitch;
        window.__samianPendingSwitch = null;
        if (!pending) {
            return;
        }
        closeModal('ws-unsaved');
        setSwitching(pending.form);
        window.setTimeout(() => submitSwitch(pending.form), 0);
    };

    // ----- §6 stale-tab lock -----
    const showStaleModal = (wasWrite) => {
        const sentence = $('[data-testid="ws-stale-unsaved-sentence"]');
        if (sentence) {
            sentence.hidden = !wasWrite;
        }
        showModal('ws-stale');
        window.setTimeout(() => $('[data-testid="ws-stale-title"]')?.focus?.(), 30);
    };

    const isReadOnlyPayload = (payload) => {
        const components = payload?.components;
        if (!Array.isArray(components) || components.length === 0) {
            return true;
        }
        let allRead = true;
        components.forEach((component) => {
            const calls = Array.isArray(component?.calls) ? component.calls : [];
            calls.forEach((call) => {
                const method = String(call?.method || '');
                // __lazyLoad only fills in content that is already on the page. It
                // is not an unsaved write, so a failed load must not block switching
                // (E01-S9 TEA P2). Keep this list in step with ResolveTenant::isReadAction.
                const read = method === ''
                    || ['$commit', '$refresh', '$dispatch', '$toggle', '$set', '__lazyLoad'].includes(method)
                    || /^(updated[A-Z]|clearFilters|goToPage|closeDetail|closeMoneyForm|recordAgain|open[A-Z])/.test(method);
                if (!read) {
                    allRead = false;
                }
            });
        });
        return allRead;
    };

    // True when every call in the payload is a lazy load of content already on the page.
    const isLazyLoadPayload = (payload) => {
        const components = Array.isArray(payload?.components) ? payload.components : [];
        const calls = components.flatMap((component) => (Array.isArray(component?.calls) ? component.calls : []));
        return calls.length > 0 && calls.every((call) => String(call?.method || '') === '__lazyLoad');
    };

    const loadFailed = () => {
        const placeholder = document.querySelector('[data-lazy-content]');
        if (!placeholder) return;
        placeholder.querySelector('[data-load-wait]').hidden = true;
        placeholder.querySelector('[data-load-error]').hidden = false;
    };

    // A 503 from the central store (E01-REQ-40) ends in the store-busy listener below.
    document.addEventListener('samian:store-busy', (event) => {
        const { detail } = event;
        // Only a write whose outcome is unknown needs the uncertain callout (the same rule as a 5xx write).
        let readOnly = true;

        try {
            readOnly = isReadOnlyPayload(JSON.parse(detail.request.options.body || '{}'));
        } catch (e) {
            readOnly = false;
        }

        if (readOnly && window.moneyWrites.blocked()) {
            event.preventDefault();
            window.moneyWrites.note('โหลดรายการไม่สำเร็จ ลองอีกครั้ง');
            return;
        }
        if (detail.outcome === 'unknown' && !readOnly) {
            event.preventDefault();
            showUncertainCallout();
        }
    });

    if (window.Livewire && typeof window.Livewire.interceptRequest === 'function') {
        window.Livewire.interceptRequest(({ request, onSend, onFinish, onFailure, onError }) => {
            let money = false;
            let counted = false;
            let readOnly = true;
            let lazy = false;
            onSend(() => {
                try {
                    const payload = JSON.parse(request.options.body || '{}');
                    money = moneyCalls(request).length > 0;
                    readOnly = money || isReadOnlyPayload(payload);
                    lazy = isLazyLoadPayload(payload);
                } catch (e) {
                    readOnly = false;
                    lazy = false;
                }
                if (!readOnly) {
                    counted = true;
                    livewireInFlight += 1;
                }
            });
            const done = () => {
                if (counted) {
                    counted = false;
                    livewireInFlight = Math.max(0, livewireInFlight - 1);
                }
            };
            onFinish(done);
            onFailure(() => {
                done();
                if (lazy) loadFailed();
                if (!readOnly) {
                    showUncertainCallout();
                }
            });
            onError(({ response, body: responseBody, preventDefault }) => {
                done();
                if (money) {
                    preventDefault();
                    return;
                }
                if (lazy && response?.status >= 500) {
                    preventDefault();
                    loadFailed();
                    return;
                }
                if (readOnly && window.moneyWrites.blocked() && response?.status >= 400) {
                    preventDefault();
                    window.moneyWrites.note('โหลดรายการไม่สำเร็จ ลองอีกครั้ง');
                    return;
                }
                if (response && response.status === 409) {
                    preventDefault();
                    let wasWrite = true;
                    try {
                        const json = JSON.parse(responseBody || '{}');
                        wasWrite = json.write !== false;
                    } catch (e) {
                        // default to the write variant when the server does not say
                    }
                    showStaleModal(wasWrite);
                    return;
                }
                if (response && response.status >= 500 && response.status !== 503 && !readOnly) {
                    showUncertainCallout();
                }
            });
        });
    }

    // ----- accessible dialog names + stale URL cleanup -----
    const labelDialog = (dialog) => {
        if (!(dialog instanceof HTMLDialogElement) || !dialog.hasAttribute('data-modal')) {
            return;
        }
        const heading = $('h1, h2, h3, h4, [data-flux-heading]', dialog);
        if (!heading) {
            return;
        }
        if (!heading.id) {
            heading.id = `${dialog.dataset.modal}-title`;
        }
        dialog.setAttribute('aria-labelledby', heading.id);
        dialog.setAttribute('aria-label', heading.textContent.trim());
    };

    const labelDialogs = () => {
        $$('dialog[data-modal]').forEach((dialog) => labelDialog(dialog));
    };

    const clearStaleFlags = () => {
        body.dataset.workspaceStaleOnLoad = '0';
        body.dataset.workspaceStaleWrite = '0';
        try {
            const url = new URL(window.location.href);
            let changed = false;
            ['stale', 'stale_write'].forEach((key) => {
                if (url.searchParams.has(key)) {
                    url.searchParams.delete(key);
                    changed = true;
                }
            });
            if (changed) {
                window.history.replaceState({}, '', url.toString());
            }
        } catch (e) {
            // ignore
        }
    };

    if (body.dataset.workspaceStaleOnLoad === '1') {
        window.setTimeout(() => {
            showStaleModal(body.dataset.workspaceStaleWrite === '1');
            clearStaleFlags();
        }, 120);
    } else {
        try {
            const url = new URL(window.location.href);
            if (url.searchParams.has('stale') || url.searchParams.has('stale_write')) {
                clearStaleFlags();
            }
        } catch (e) {
            // ignore
        }
    }
    labelDialogs();
    document.addEventListener('livewire:navigated', labelDialogs);
    document.addEventListener('focusin', e => labelDialog(e.target.closest('dialog')), true);

    // ----- §9 retry after failed switch -----
    window.addEventListener('workspace-retry', () => {
        if (window.moneyWrites.blockSwitch() || pendingTarget === '') {
            return;
        }
        const token = $('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const currentId = body.dataset.workspaceCurrentId || '';
        if (!currentId) {
            return;
        }
        const retryForm = document.createElement('form');
        retryForm.method = 'POST';
        retryForm.action = `/t/${currentId}/switch`;
        retryForm.dataset.wsSwitchForm = '';
        retryForm.dataset.wsBypassGuard = '1';
        const tokenInput = document.createElement('input');
        tokenInput.type = 'hidden';
        tokenInput.name = '_token';
        tokenInput.value = token;
        const target = document.createElement('input');
        target.type = 'hidden';
        target.name = 'target';
        target.value = pendingTarget;
        retryForm.append(tokenInput, target);
        document.body.appendChild(retryForm);
        submitSwitch(retryForm);
    });

    // ----- successful save: clear dirty state and recapture every baseline -----
    // A Livewire save dispatches modal-close on the component element after
    // the DOM morph (record entry/reverse, account create/rename/close,
    // bucket create/rename/archive/funding/move, counterparty form/archive).
    // Reset all draft baselines so fields the server keeps or auto-fills after
    // a save (e.g. selected money account, dated defaults) are not mistaken
    // for unsaved edits. Our own switch-guard close dispatches on `document`
    // instead, so it is skipped.
    const resetDirtyAfterSave = () => {
        window.__samianPendingSwitch = null;
        $$('form').forEach((form) => {
            if (!isDraftableForm(form)) {
                return;
            }
            window.clearTimeout(form.__wsReadyTimer);
            form.__wsReady = false;
            form.__wsBaseline = null;
            form.__wsSkipArmOnce = false;
        });
        // Let the morph settle before capturing fresh baselines.
        window.setTimeout(() => {
            $$('form').forEach((form) => {
                if (!isDraftableForm(form)) {
                    return;
                }
                const dialog = form.closest('dialog');
                if (dialog && dialog.open && !form.closest(ownModalSelector)) {
                    armForm(form, 60);
                } else {
                    snapshotForm(form);
                }
            });
            $$('dialog[open]').forEach((dialog) => labelDialog(dialog));
        }, 60);
    };

    document.addEventListener('modal-close', (event) => {
        if (event.target === document) {
            return;
        }
        const name = event?.detail?.name;
        if (!name || name === 'ws-unsaved' || name === 'ws-stale' || name === 'ws-mobile' || name === 'ws-add') {
            return;
        }
        resetDirtyAfterSave();
    }, true);

    // Baseline page forms once hydration finished; re-arm forms when modal
    // dialogs open through Livewire responses (handled by modal-show above).
    baselinePageForms();
    document.addEventListener('livewire:initialized', () => {
        window.setTimeout(baselinePageForms, 120);
        window.setTimeout(armOpenModalForms, 350);
    });
    window.setTimeout(baselinePageForms, 500);
})();

// Flux owns the breakpoint and the backdrop. Follow its state, not window width.
let boundSidebar;
function bindDrawer() {
    const sidebar = document.querySelector('ui-sidebar');
    if (!sidebar || sidebar === boundSidebar) return;
    boundSidebar = sidebar;
    const events = new AbortController();
    const listen = (type, fn) => document.addEventListener(type, fn, {capture: true, signal: events.signal});
    const opener = document.querySelector('[data-flux-sidebar-toggle]');
    const closer = sidebar.querySelector('[data-flux-sidebar-collapse] button');
    closer.setAttribute('aria-label', 'ปิดเมนู');
    const visible = el => el?.isConnected && el.getClientRects().length && !el.closest('[inert], :disabled, [aria-disabled=true]');
    const badge = () => [...document.querySelectorAll('[data-account-badge]')].find(visible);
    const restore = el => (visible(el) ? el : badge())?.focus({preventScroll: true});
    const returns = new WeakMap();
    let last, open = false;
    const mobile = () => sidebar.hasAttribute('data-flux-sidebar-on-mobile');
    const toggle = () => document.dispatchEvent(new CustomEvent('flux-sidebar-toggle'));
    let desktop = sidebar.hasAttribute('data-flux-sidebar-on-desktop');
    function sync() {
        const next = mobile() && !sidebar.hasAttribute('data-flux-sidebar-collapsed-mobile');
        const enteringMobile = desktop && mobile();
        desktop = sidebar.hasAttribute('data-flux-sidebar-on-desktop');
        if (enteringMobile && next) {
            toggle();
            return;
        }
        const changed = next !== open;
        open = next;
        opener.setAttribute('aria-expanded', String(open));
        document.querySelectorAll('[data-behind-drawer]').forEach(el => el.inert = open);
        if (activeDialog()) return;
        if (open && changed) closer.focus({preventScroll: true});
        else if (!open && changed && mobile()) restore(opener);
        else if (!open && last && (!visible(last) || (mobile() && sidebar.contains(last)))) restore(null);
    }
    const watcher = new MutationObserver(sync);
    watcher.observe(sidebar, {attributes: true, attributeFilter: ['data-flux-sidebar-on-mobile','data-flux-sidebar-collapsed-mobile','data-flux-sidebar-on-desktop']});
    sync();
    document.addEventListener('livewire:navigating', () => {
        watcher.disconnect();
        boundSidebar = null;
        events.abort();
        document.querySelectorAll('[data-behind-drawer]').forEach(el => el.inert = false);
    }, {once: true});
    function remember(e) {
        const el = e.target;
        const dialog = el.closest('dialog');
        if (dialog) {
            if (e.type === 'focusin' && !returns.has(dialog)) returns.set(dialog, {last, before: e.relatedTarget});
            return;
        }
        const trigger = el.closest('ui-dropdown')?.querySelector('button');
        last = trigger || el.closest('button,a,input,select,textarea,[tabindex],ui-radio') || el.closest('tr')?.querySelector('[data-row-open]');
    }
    listen('pointerdown', remember);
    listen('focusin', remember);
    listen('focusout', e => {
        if (!e.relatedTarget && e.target === last && visible(last) && !activeDialog()) last = null;
    });
    listen('close', e => {
        const entry = returns.get(e.target);
        returns.delete(e.target);
        if (!entry?.last) return;
        setTimeout(() => {
            if (events.signal.aborted || activeDialog() || open) return;
            const now = document.activeElement;
            if (now !== document.body && now !== entry.before && now !== entry.last && visible(now)) return;
            restore(entry.last);
        }, 50);
    });
    listen('click', e => {
        if (e.target.closest('[data-drawer-switch]')) {
            last = document.querySelector('header [data-account-badge]');
            toggle();
            document.querySelector('dialog[data-modal=ws-mobile]').showModal();
            return;
        }
        if (e.target.closest('a,button,input,select,textarea,ui-radio,[role=menuitem]') || window.getSelection()?.toString()) return;
        const row = e.target.closest('tr')?.querySelector('[data-row-open]');
        if (row) {
            last = row;
            row.click();
        }
    });
    listen('keydown', e => {
        if (!open || activeDialog() || sidebar.querySelector('ui-menu:popover-open')) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            toggle();
        } else if (e.key === 'Tab') {
            const controls = [...sidebar.querySelectorAll('button,a[href],[tabindex]')].filter(el => el.tabIndex >= 0 && visible(el));
            const index = controls.indexOf(document.activeElement);
            if (index === -1 || index === (e.shiftKey ? 0 : controls.length - 1)) {
                e.preventDefault();
                controls.at(e.shiftKey ? -1 : 0)?.focus();
            }
        }
    });
}

document.addEventListener('livewire:navigated', bindDrawer);
if (window.Livewire) bindDrawer();
else document.addEventListener('livewire:init', bindDrawer, {once: true});
window.addEventListener('pageshow', () => {
    for (const form of document.querySelectorAll('[data-choosing]')) {
        form.removeAttribute('data-choosing');
        form.querySelector('[data-testid=ws-choose-label]').textContent = form.dataset.label;
        form.querySelector('button').removeAttribute('aria-disabled');
    }
});
document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.closest('[data-testid=ws-choose-list]')) return;
    if (document.querySelector('[data-choosing]')) return event.preventDefault();
    const label = form.querySelector('[data-testid=ws-choose-label]');
    form.dataset.choosing = '';
    form.dataset.label = label.textContent;
    label.textContent = 'กำลังสลับ…';
    form.querySelector('button').setAttribute('aria-disabled', 'true');
});

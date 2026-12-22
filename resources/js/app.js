/*
 * E01-S6 workspace switcher client guards (ux-spec-workspace-switcher §4–§6, §9).
 *
 * - Intercepts [data-ws-switch-form] submissions: blocks while a Livewire save
 *   is in flight, asks before discarding unsaved form state, then submits the
 *   real POST form (full-page reload).
 * - Shows a 4-second role="status" toast after a successful switch.
 * - Shows the stale-tab modal when Livewire answers HTTP 409 +
 *   X-Workspace-Stale (preserving typed values for copying, no auto-switch,
 *   no auto-resubmit).
 * - Wires "ลองอีกครั้ง" retry after a failed server-side switch.
 */
(() => {
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
    const body = document.body;

    if (!body || body.dataset.workspaceActive !== '1' || window.__samianWorkspaceInit) {
        return;
    }
    window.__samianWorkspaceInit = true;

    const currentLabel = body.dataset.workspaceCurrent || '';
    const pendingTarget = body.dataset.workspaceTarget || '';

    const showModal = (name) => document.dispatchEvent(new CustomEvent('modal-show', { detail: { name } }));
    const closeModal = (name) => document.dispatchEvent(new CustomEvent('modal-close', { detail: { name } }));

    // ----- §9 visible role="status" toast (4s) -----
    const showToast = (message) => {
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
        el.className = 'fixed inset-x-0 bottom-20 z-[80] mx-auto w-max max-w-[92vw] rounded-xl border border-[#e5e2dd] bg-[#141414] px-4 py-2.5 text-sm text-[#f9fafb] shadow-lg md:bottom-8 dark:border-[#333333] dark:bg-[#f9fafb] dark:text-[#141414]';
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
        window.setTimeout(() => showToast(switchedToast), 80);
    }

    // ----- §5 unsaved-form guard -----
    const ownModalSelector = '[data-testid="ws-unsaved-modal"], [data-testid="ws-stale-modal"], [data-testid="ws-mobile-sheet"], [data-testid="ws-add-modal"]';

    const controlKey = (el, index) => {
        const model = el.getAttribute('wire:model') || el.getAttribute('wire:model.live') || el.getAttribute('wire:model.live.debounce.300ms') || '';
        return `${model || el.name || el.id || el.tagName}:${el.type || ''}:${el.value === undefined ? '' : (el.name ? '' : index)}`;
    };

    const formBaseline = (form) => {
        if (!form.__wsBaseline) {
            form.__wsBaseline = new Map();
        }
        return form.__wsBaseline;
    };

    const snapshotForm = (form) => {
        if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-ws-switch-form') || form.hasAttribute('data-ws-add-form')) {
            return;
        }
        const base = formBaseline(form);
        let i = 0;
        $$('input, textarea, select', form).forEach((el) => {
            if (el.disabled || el.type === 'hidden' || el.type === 'submit' || el.type === 'button' || el.type === 'file') {
                return;
            }
            const key = controlKey(el, i++);
            if (!base.has(key)) {
                base.set(key, { value: el.value ?? '', checked: !!el.checked, name: el.name || '' });
            }
        });
        form.__wsReady = true;
    };

    const snapshotAll = () => {
        $$('form').forEach((form) => {
            if (form.__wsReady) {
                return;
            }
            snapshotForm(form);
        });
    };

    const formIsDirty = (form) => {
        if (!form.__wsReady) {
            return false;
        }
        const base = formBaseline(form);
        let i = 0;
        let dirty = false;
        $$('input, textarea, select', form).forEach((el) => {
            if (el.disabled || el.type === 'hidden' || el.type === 'submit' || el.type === 'button' || el.type === 'file') {
                return;
            }
            const key = controlKey(el, i++);
            const b = base.get(key);
            if (!b) {
                return;
            }
            if (el.type === 'checkbox' || el.type === 'radio') {
                if (!!el.checked !== b.checked) {
                    dirty = true;
                }
                return;
            }
            if ((el.value ?? '') !== b.value) {
                // Checkbox-group hidden inputs exist too; plain comparison suffices.
                dirty = true;
            }
        });
        return dirty;
    };

    const anyDirtyForm = () => {
        snapshotAll();
        return $$('form').some((form) => !form.closest(ownModalSelector) && formIsDirty(form));
    };

    document.addEventListener('focusin', (event) => {
        const el = event.target;
        if (!(el instanceof Element)) {
            return;
        }
        const form = el.closest('form');
        if (form && !form.hasAttribute('data-ws-switch-form') && !form.hasAttribute('data-ws-add-form') && !form.__wsReady) {
            snapshotForm(form);
        }
    }, true);

    document.addEventListener('modal-show', (event) => {
        const name = event?.detail?.name;
        if (name && name !== 'ws-unsaved' && name !== 'ws-stale' && name !== 'ws-mobile' && name !== 'ws-add') {
            snapshotAll();
        }
        if (name === 'ws-unsaved') {
            // ensure focus target heading
            window.setTimeout(() => $('[data-testid="ws-unsaved-title"]')?.focus?.(), 30);
        }
    });

    document.addEventListener('modal-close', (event) => {
        if (event?.detail?.name === 'ws-unsaved') {
            window.__samianPendingSwitch = null;
        }
        if (event?.detail?.name === 'ws-stale' || event?.detail?.name === 'ws-unsaved') {
            window.setTimeout(snapshotAll, 50);
        }
    });

    // ----- in-flight save lock -----
    let livewireInFlight = 0;
    let saveUncertain = false;

    const showUncertainCallout = () => {
        if ($('[data-testid="ws-uncertain-callout"]')) {
            return;
        }
        const main = $('#main-content');
        if (!main) {
            return;
        }
        const box = document.createElement('div');
        box.setAttribute('data-testid', 'ws-uncertain-callout');
        box.setAttribute('role', 'alert');
        box.className = 'mb-6 rounded-xl border border-[#e5cfa0] bg-[#fbf5e8] px-3 py-2.5 text-sm text-[#7a6420] dark:border-[#5a4d2a] dark:bg-[#221e14] dark:text-[#e5cfa0]';
        const text = document.createElement('span');
        text.textContent = 'ยังไม่รู้ผลบันทึกล่าสุด ตรวจผลก่อนสลับบัญชี';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.setAttribute('data-testid', 'ws-uncertain-check');
        btn.className = 'ms-3 underline';
        btn.textContent = 'ตรวจผล';
        btn.addEventListener('click', () => window.location.reload());
        box.append(text, ' ', btn);
        main.prepend(box);
    };

    const isSaving = () => {
        if (livewireInFlight > 0) {
            return true;
        }
        return $$('[data-loading="true"]').length > 0;
    };

    const blockingReason = () => {
        if (isSaving()) {
            return 'รอผลบันทึกก่อนสลับ';
        }
        if (saveUncertain) {
            showUncertainCallout();
            return '';
        }
        return null;
    };

    const discardPending = () => {
        const pending = window.__samianPendingSwitch;
        window.__samianPendingSwitch = null;
        if (!pending) {
            return;
        }
        closeModal('ws-unsaved');
        pending.form.dataset.wsBypassGuard = '1';
        pending.form.submit();
    };
    window.samianDiscardAndSwitch = discardPending;

    document.addEventListener('click', (event) => {
        const el = event.target instanceof Element ? event.target : null;
        if (el && el.closest('[data-testid="ws-unsaved-stay"]')) {
            window.__samianPendingSwitch = null;
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-ws-switch-form')) {
            return;
        }
        if (form.dataset.wsBypassGuard === '1') {
            form.dataset.wsBypassGuard = '0';
            return;
        }

        const blocked = blockingReason();
        if (blocked !== null) {
            event.preventDefault();
            if (blocked !== '') {
                showToast(blocked);
            }
            return;
        }

        if (anyDirtyForm()) {
            event.preventDefault();
            window.__samianPendingSwitch = { form };
            const targetLabel = form.querySelector('button[aria-label]')?.getAttribute('aria-label') || '';
            const labelEl = $('[data-testid="ws-unsaved-target"]');
            if (labelEl) {
                labelEl.textContent = targetLabel.replace(/^สลับไป\s*/, '');
            }
            closeModal('ws-mobile');
            showModal('ws-unsaved');
            return;
        }

        const submit = form.querySelector('button[type="submit"]');
        if (submit) {
            submit.disabled = true;
            submit.setAttribute('data-loading', 'true');
        }
    });

    // ----- §6 stale-tab lock -----
    const staleBody = () => $('[data-testid="ws-stale-body"]');

    const showStaleModal = (wasWrite) => {
        const sentence = $('[data-testid="ws-stale-unsaved-sentence"]');
        if (sentence) {
            sentence.hidden = !wasWrite;
        }
        const oldLabel = $('[data-testid="ws-stale-old-label"]');
        const origLabel = body.dataset.workspaceStaleOldLabel || '';
        if (oldLabel && origLabel && oldLabel.textContent.trim() !== origLabel) {
            oldLabel.textContent = origLabel;
        }
        showModal('ws-stale');
        window.setTimeout(() => $('[data-testid="ws-stale-title"]')?.focus?.(), 30);
    };

    window.addEventListener('workspace-stale', (event) => {
        showStaleModal(event?.detail?.write !== false);
    });

    if (window.Livewire && typeof window.Livewire.interceptRequest === 'function') {
        window.Livewire.interceptRequest(({ onSend, onFinish, onFailure, onError }) => {
            let counted = false;
            onSend(() => {
                counted = true;
                livewireInFlight += 1;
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
                saveUncertain = true;
                showUncertainCallout();
            });
            onError(({ response, preventDefault }) => {
                done();
                if (response && response.status === 409) {
                    preventDefault && preventDefault();
                    showStaleModal(true);
                    return;
                }
                if (response && response.status >= 500) {
                    saveUncertain = true;
                    showUncertainCallout();
                }
            });
        });
    }

    if (body.dataset.workspaceStaleOnLoad === '1') {
        window.setTimeout(() => showStaleModal(body.dataset.workspaceStaleWrite === '1'), 120);
    }

    // ----- §9 retry after failed switch -----
    window.addEventListener('workspace-retry', () => {
        if (pendingTarget === '') {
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
        retryForm.submit();
    });

    // Livewire morphs swap modal fields; resnapshot untouched forms lazily.
    document.addEventListener('livewire:initialized', snapshotAll);
    window.setTimeout(snapshotAll, 200);
    window.setTimeout(snapshotAll, 900);
})();

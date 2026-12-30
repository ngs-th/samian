import {confirmAction, focusError, lockConfirm} from './confirm.js';
import {store, validId, operations, terminal, sameAttempt} from './write-store.js';
import {notice, warning, clock, cannotStore, resultText, pendingNotice} from './write-messages.js';

const commands = ['submitRecord','submitReverse','submitFunding','submitMove'];
const openers = ['openRecord','openReverse','recordAgain','openFunding','openMove'];
const buttons = ['[data-testid=header-record-btn]', '[data-testid=bottom-record-btn]', ...openers.map(name => `[wire\\:click^="${name}"]`)].join(',');
const forms = () => [...document.querySelectorAll('form[data-money]')];
const wireFor = form => window.Livewire.find(form.closest('[wire\\:id]').getAttribute('wire:id'));
const emit = (type, detail) => window.dispatchEvent(new CustomEvent(type, {detail}));
const delay = 30000;
export function moneyCalls(request) {
    try { return JSON.parse(request.options.body).components.flatMap(c => c.calls || []).filter(c => commands.includes(c.method)); }
    catch { return []; }
}

export function initMoneyWrites(body, activeDialog) {
    const {moneyOwner: owner, workspaceCurrentId: tenant, workspaceCurrent: badge, moneyTenants, moneyWritable, moneyRecent} = body.dataset;
    const db = store(owner, tenant, moneyTenants.split(',').filter(Boolean));
    const states = new Map(), active = new Map(), remembered = new Map(), seen = new Set(), damage = new Map();
    const state = key => { if (!states.has(key)) states.set(key, {}); return states.get(key); };
    const here = row => !row.tenant || row.tenant === tenant;
    const blocks = row => here(row) && !terminal(row);
    const byKey = key => rows.find(r => r.key === key);
    const oldEnough = r => !!active.get(r.key) || Date.now() - r.sent >= delay || performance.now() - state(r.key).found >= delay;
    const parked = () => rows.some(r => here(r) && r.parked);
    const blocked = () => rows.some(blocks) || [...active.values()].some(a => !a.done && !a.released);
    const blockSwitch = () => !!waiting || (moneyWritable === '1' && [...active.values()].some(a => !a.done && !a.released && !state(a.key).exit && !byKey(a.key)?.parked));
    let rows = [], waiting = null, prompt = null, info = '', accepted, panelRun = 0, timer, shown = new Map();
    const formOf = id => forms().find(f => f.dataset.request === id);
    function note(text) { info = text; paint(true); }
    function paint(focus = false) {
        const notices = [];
        if (waiting) notices.push(notice('waiting', 'กำลังเตรียมส่ง…', ['hide']));
        shown = new Map();
        if (info) notices.push(notice('note', info, info.startsWith('ยังไม่ได้ส่ง') ? ['previous','close'] : ['close']));
        if (prompt) notices.push(notice('warning', warning(prompt.marker), ['recent','proceed','edit']));
        const visible = rows.filter(here);
        const more = visible.filter(blocks).length - 1;
        for (const row of visible) {
            const s = state(row.key), a = active.get(row.key);
            shown.set(row.key, row);
            if (s.unsaved) continue;
            if (terminal(row)) {
                const actions = ['recent','close'];
                if (s.editId && formOf(s.editId)) actions.unshift('edit');
                if (s.stale) actions.unshift('reload');
                notices.push(notice(row.key, resultText(row, s, badge), actions, row.status));
            } else if (row.status === 'damaged') {
                const bad = damage.get(row.key);
                const actions = ['recent','hide'];
                let text = row.tenant ? 'ตรวจคำขอนี้ไม่ได้ และยังไม่รู้ผล ดูรายการล่าสุดก่อนกรอกใหม่' : 'ข้อมูลที่จดไว้ในเครื่องนี้เสีย ไม่รู้ว่าเป็นบัญชีใด ตรวจรายการล่าสุดทีละบัญชีก่อนบันทึก';
                if (bad?.loaded) {
                    text += ' คำขอเดิมอาจมาถึงทีหลัง ถ้าไม่แน่ใจ รอแล้วดูอีกครั้ง';
                    actions.unshift('unlock');
                } else text += ' รอ 30 วินาที แล้วระบบจะโหลดรายการให้ดูอีกครั้งก่อนปลดล็อก';
                notices.push(notice(row.key, text, actions, 'damaged'));
            } else if (row.warned || s.warned || a || row.parked) {
                const canRetry = !!a && !a.done && !s.cancelled && !s.stale && !s.exit && moneyWritable === '1' && !!formOf(row.id);
                const n = pendingNotice(row, s, oldEnough(row), canRetry);
                if (more > 0) n.text = `ส่งเมื่อ ${clock(row.sent)} · ${n.text} · เหลืออีก ${more} คำขอ`;
                notices.push(n);
            }
        }
        for (const [key, s] of states) {
            if (!s.unsaved || !here(s.unsaved.row)) continue;
            const {row, outcome} = s.unsaved;
            notices.push(notice(key, resultText({...row, ...outcome}, s, badge) + ' เบราว์เซอร์นี้จดผลไม่ได้ ' + (blocked() ? 'บัญชีนี้จึงยังล็อกอยู่ ' : '') + 'ลองตรวจอีกครั้ง', ['retryCheck','hide']));
        }
        for (const form of forms()) {
            const id = form.dataset.request, current = active.get(db.keyFor(id));
            lockConfirm(form, !!(waiting?.form === form || current || (id && seen.has(db.keyFor(id)))));
        }
        const locked = blocked() || !!waiting;
        document.querySelectorAll(buttons).forEach(el => el.setAttribute('aria-disabled', String(locked)));
        const lost = document.activeElement?.closest('[data-outcome-action]');
        emit('money-display', notices);
        if (!focus && !lost) return;
        const dialog = activeDialog();
        requestAnimationFrame(() => {
            if (dialog !== activeDialog() || (!focus && lost?.isConnected)) return;
            const root = dialog || document.getElementById('main-content');
            const target = typeof focus === 'string' ? `[data-notice-key="${CSS.escape(focus)}"]` : '[role=status]';
            const status = root?.querySelector(`[data-write-notices] ${target}`);
            status?.focus({preventScroll: true});
            status?.scrollIntoView({block: 'nearest'});
        });
    }
    function remember(form) {
        const id = form.dataset.request;
        if (!id || remembered.has(id)) return;
        try {
            const marker = db.marker();
            const unacknowledged = db.rows().some(r => here(r) && r.status === 'recorded') && marker.raw !== accepted;
            remembered.set(id, {marker: unacknowledged || marker.source === 'unreadable' ? undefined : marker.raw, previous: null});
        } catch { remembered.set(id, {marker: null, previous: null}); }
    }
    function stopAttempt(a, direct = false) {
        if (!a || a.done) return;
        a.done = true;
        clearTimeout(a.timer);
        if (!direct) {
            a.request?.cancel();
            a.action?.cancel();
            formOf(a.id)?.closest('dialog')?.close();
        }
    }
    function refresh(initial = false, focus = false) {
        try { rows = db.rows(); } catch { paint(focus); return; }
        if (!blocked() && (info.startsWith('มีรายการที่ยังไม่รู้ผล') || info.startsWith('ยังไม่ได้ส่ง'))) info = '';
        clearTimeout(timer);
        let next = Infinity;
        const now = performance.now();
        for (const [key, bad] of damage) {
            const row = byKey(key);
            if (row?.status !== 'damaged' || row.raw !== bad.raw) damage.delete(key);
        }
        for (const row of rows) {
            const s = state(row.key);
            if (terminal(row)) {
                seen.add(row.key);
                stopAttempt(active.get(row.key));
                continue;
            }
            if (row.status === 'damaged') {
                if (!here(row)) continue;
                if (!damage.has(row.key)) damage.set(row.key, {raw: row.raw, since: now});
                const bad = damage.get(row.key);
                const left = delay - (now - bad.since);
                if (left > 0) next = Math.min(next, left);
                else if (!bad.requested) { bad.requested = true; void recent(row, false, true); }
                continue;
            }
            s.found ??= now;
            if (row.parked && !(initial && here(row))) continue;
            if (initial) enqueue(row);
            if (!active.has(row.key) && !s.checkedAtDeadline) {
                const left = Math.min(delay - (now - s.found), delay - (Date.now() - row.sent));
                if (left > 0) next = Math.min(next, left);
                else { s.checkedAtDeadline = true; if (!initial) enqueue(row); }
            }
        }
        if (next < Infinity) timer = setTimeout(refresh, Math.max(1, next));
        forms().forEach(remember);
        paint(focus);
    }
    let queue = Promise.resolve();
    function enqueue(row) {
        queue = queue.then(() => investigate(row)).catch(() => note('ตรวจผลไม่ได้ ลองอีกครั้ง'));
    }
    async function restore() {
        for (const a of active.values()) {
            if (a.done || a.released || state(a.key).unsaved) continue;
            if (a.restored || a.invalid) {
                try {
                    if (!db.rows().some(r => r.key === a.key)) {
                        a.released = true;
                        a.form.closest('dialog')?.close();
                    }
                } catch { /* Keep the lock if storage cannot be inspected. */ }
                continue;
            }
            try {
                const restored = await db.locked(() => {
                    const row = db.read(a.key);
                    if (a.done || a.invalid || a.restored || (row && row.status !== 'damaged')) return false;
                    db.put({...a.row, warned: true});
                    a.restored = true;
                    db.clearAcks(a.key);
                    return true;
                });
                if (restored) {
                    state(a.key).phase = 'restored';
                    refresh();
                    enqueue(a.row);
                }
            } catch { note('เบราว์เซอร์นี้จดผลไม่ได้ ลองตรวจอีกครั้ง'); }
        }
        refresh();
    }
    async function settle(row, outcome, direct = false) {
        const s = state(row.key), a = active.get(row.key);
        if (s.unsaved && s.unsaved.outcome !== outcome && outcome.source !== 'different') return;
        const normal = direct && !s.cancelled && !s.warned && !a?.hidden && outcome.source !== 'different' && (outcome.status !== 'recorded' || outcome.actual === row.operation);
        stopAttempt(a, direct);
        s.busy = null;
        s.seq = (s.seq || 0) + 1;
        if (direct && outcome.status === 'closed' && !s.cancelled && a && !a.released) {
            // A refusal rotates only this form's ID. Carry its original warning marker through morph.
            a.replacement = true;
        }
        if (direct && s.cancelled) formOf(row.id)?.closest('dialog')?.close();
        try {
            await db.locked(() => {
                db.finish(row, outcome, seen.has(row.key), normal);
                seen.add(row.key);
            });
            s.unsaved = null;
        } catch { s.unsaved = {row, outcome}; }
        refresh(false, a && !a.hidden && row.key);
    }
    async function warn(row) {
        try { await db.locked(() => db.warn(row.key)); }
        catch { state(row.key).warned = true; }
    }
    async function investigate(row, close = false) {
        const key = row.key, s = state(key);
        if (s.unsaved) return settle(s.unsaved.row, s.unsaved.outcome);
        if (seen.has(key) || (s.busy && !close) || !validId(row.id)) return;
        const seq = s.seq = (s.seq || 0) + 1;
        s.busy = close ? 'close' : 'check';
        s.message = '';
        if (close) {
            s.cancelled = true;
            paint(key);
            await warn(row);
        }
        let current;
        try { current = db.read(key); } catch { current = active.get(key)?.row; }
        if (!current || current.status !== 'pending' || s.seq !== seq) { if (s.seq === seq) s.busy = null; refresh(); return; }
        row = current;
        paint(formOf(row.id)?.closest('dialog')?.open && key);
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), delay);
        try {
            const token = document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='))?.slice(11);
            const res = await fetch('/write-requests/' + s.busy, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token || '')},
                body: JSON.stringify({tenant_id: row.tenant, request_id: row.id}),
            });
            const data = await res.json().catch(() => null);
            if (res.status === 200 && !res.redirected && (data?.status === 'closed' || (data?.status === 'recorded' && operations.includes(data.operation) && Number.isFinite(Date.parse(data.recorded_at))))) {
                return await settle(row, {status: data.status, actual: data.operation ?? null, at: data.recorded_at ?? null, source: close ? 'close' : 'check'});
            }
            if (s.seq !== seq || seen.has(key)) return;
            if (res.redirected || [401,419].includes(res.status)) s.phase = 'login';
            else if (res.status === 403) s.phase = data?.code === 'TENANT_NOT_WRITABLE' ? 'noClose' : 'forbidden';
            else if (res.status === 404) s.phase = 'missing';
            else if (res.status === 422) s.phase = 'damaged';
            else if (!close && res.status === 200 && data?.status === 'not_found' && typeof data.can_write === 'boolean') {
                await restore();
                if (s.seq !== seq || seen.has(key)) return;
                s.phase = data.can_write && (row.tenant !== tenant || moneyWritable === '1') ? 'not_found' : 'readonly';
            } else s.phase = close ? 'cancelUnknown' : 'failed';
            if (['missing','readonly','noClose'].includes(s.phase)) s.exit = true;
            if (s.phase === 'not_found') s.exit = false;
        } catch { if (s.seq === seq) s.phase = close ? 'cancelUnknown' : controller.signal.aborted ? 'timeout' : 'failed'; }
        finally { clearTimeout(timeout); }
        if (s.seq !== seq || seen.has(key)) return;
        try {
            await db.locked(() => {
                const live = db.read(key);
                if (live?.status !== 'pending' || !sameAttempt(live, row) || s.seq !== seq) return;
                const invalid = s.phase === 'damaged';
                if (invalid && active.has(key)) active.get(key).invalid = true;
                db.put({...live, status: invalid ? 'damaged' : 'pending', warned: true, parked: s.phase === 'missing'});
            });
        } catch { s.warned = true; }
        if (s.seq === seq) s.busy = null;
        refresh(false, formOf(row.id)?.closest('dialog')?.open && key);
    }
    async function recent(row, dismiss = false, automatic = false) {
        const generation = ++panelRun;
        const panel = document.querySelector('dialog[data-modal=recent-writes]');
        const display = (message, entries = [], changes = []) => emit('recent-writes', {message, entries, changes});
        const opened = performance.now();
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), delay);
        if (!automatic || panel.open) {
            if (!panel.open) panel.showModal();
            display('กำลังโหลดรายการ…');
        }
        try {
            const response = await fetch(moneyRecent, {signal: controller.signal, cache: 'no-store', headers: {Accept:'application/json'}});
            if (response.redirected || !response.ok) throw Error();
            const data = await response.json();
            if (generation !== panelRun || data.tenant_id !== tenant || !Array.isArray(data.entries) || !Array.isArray(data.changes)) throw Error();
            const format = list => list.map(r => ({...r, at: clock(r.at)}));
            display('', format(data.entries), format(data.changes));
            if (automatic && !panel.open && damage.size && document.visibilityState === 'visible') panel.showModal();
            if (!panel.open || document.hidden) return;
            const operation = row?.actual ?? row?.operation;
            if (['allocate','withdraw','move'].includes(operation)) {
                requestAnimationFrame(() => panel.querySelector('[data-changes]')?.focus());
            }
            for (const bad of damage.values()) if (opened - bad.since >= delay) bad.loaded = true;
            if (row && dismiss) await db.locked(() => db.dismiss(row));
            refresh();
        } catch {
            if (generation !== panelRun) return;
            const text = controller.signal.aborted ? 'โหลดรายการไม่สำเร็จ โหลดหน้านี้ใหม่แล้วลองอีกครั้ง' : 'โหลดรายการไม่สำเร็จ ลองอีกครั้ง';
            display(text);
            if (!panel.open) note(text);
        } finally { clearTimeout(timeout); }
    }
    async function unknown(a, status) {
        if (a.done || active.get(a.key) !== a) return;
        clearTimeout(a.timer);
        const s = state(a.key);
        if (status === 409 || status === 419) {
            if (s.stale) return;
            s.stale = status;
            return investigate(a.row, true);
        }
        if (a.checkStarted) return;
        a.checkStarted = true;
        await warn(a.row);
        if (a.done) return;
        s.phase = 'unknown';
        refresh(false, !a.hidden && a.key);
        await investigate(a.row);
    }
    function canOpen() {
        if (moneyWritable !== '1') return false;
        if (waiting) return false;
        if (!blocked()) return true;
        const first = rows.find(blocks);
        if (first) warn(first).then(() => {
            info = 'มีรายการที่ยังไม่รู้ผล ตรวจผลก่อนบันทึกรายการใหม่';
            refresh();
            paint(true);
        });
        return false;
    }
    async function submit(form, retry = false) {
        const id = form.dataset.request, key = db.keyFor(id), last = active.get(key), s = state(key);
        const dialog = form.closest('dialog');
        if (waiting || !dialog.open || moneyWritable !== '1' || seen.has(key) || s.cancelled || s.unsaved || last?.done || (last && !retry)) return;
        if (!validId(id)) return note('รหัสคำขอไม่ถูกต้อง เปิดฟอร์มใหม่เพื่อกรอกอีกครั้ง');
        if (retry && (!last || s.phase !== 'not_found' || s.exit)) return;
        const controller = new AbortController();
        waiting = {form, controller};
        info = '';
        prompt = null;
        remember(form);
        paint(true);
        let a;
        try {
            const wire = wireFor(form);
            const method = form.dataset.money;
            const operation = {submitRecord: wire.entry_type === 'transfer' ? 'transfer' : 'income_expense', submitReverse:'reversal', submitFunding:wire.funding_direction, submitMove:'move'}[method];
            if (!operations.includes(operation)) throw Error('operation');
            const memory = remembered.get(id);
            const row = await db.locked(() => {
                if (!dialog.open || !form.isConnected || id !== form.dataset.request || s.cancelled || seen.has(key) || last?.done) return;
                const all = db.rows(), current = db.read(key);
                if (terminal(current) || current?.parked || (retry && current && !sameAttempt(current, last.row))) return;
                const blocker = all.find(r => blocks(r) && (r.key !== key || !retry || r.status === 'damaged'));
                if (blocker) {
                    db.warn(blocker.key);
                    info = 'ยังไม่ได้ส่ง มีรายการก่อนหน้าที่ยังไม่รู้ผล ข้อมูลที่กรอกยังอยู่';
                    return;
                }
                const marker = db.marker();
                if (memory.marker !== marker.raw) { prompt = {marker, form, id, retry}; return; }
                const previous = memory.previous && db.read(db.keyFor(memory.previous))?.status === 'closed' ? memory.previous : null;
                const sent = {key, owner, tenant, id, operation, sent: Date.now(), count: Math.max(current?.count || 0, last?.row.count || 0) + 1,
                    warned: !!(retry || previous), previous, status:'pending', source:null, actual:null, at:null, parked:false};
                db.put(sent);
                if (retry) {
                    last.done = true;
                    last.request?.cancel();
                    last.action?.cancel();
                }
                return sent;
            }, controller);
            if (!row) return;
            a = {row, key, form, id, marker: memory.marker, permit: true};
            active.set(key, a);
            Object.assign(s, {phase:'sending', message:'', warned:row.warned, busy:null, seq:(s.seq || 0) + 1});
            a.timer = setTimeout(() => unknown(a), delay);
            // No lock is held during the network round trip. Never resend on a timer.
            wire.$call(method, id).catch(() => { if (!a.request) unknown(a); });
        } catch (error) {
            if (a) void unknown(a);
            else if (error.name !== 'AbortError') {
                if (retry) s.message = cannotStore(error, true);
                else info = cannotStore(error, false);
            }
        } finally {
            waiting = null;
            refresh(false, info || prompt ? true : dialog.open && key);
        }
    }
    function register() {
        window.Livewire.interceptAction(({action}) => {
            if (openers.includes(action.name) && !canOpen()) action.cancel();
            if (!commands.includes(action.name)) return;
            const a = active.get(db.keyFor(action.params[0]));
            if (!a?.permit || a.form.dataset.money !== action.name) return action.cancel();
            a.permit = false;
            a.action = action;
        });
        window.Livewire.interceptRequest(({request, onSend, onSuccess, onError, onFailure, onRedirect}) => {
            let sent = [];
            onSend(() => {
                sent = moneyCalls(request).map(c => active.get(db.keyFor(c.params[0]))).filter(Boolean);
                for (const a of sent) a.request = request;
            });
            onSuccess(({json}) => {
                const events = json.components?.flatMap(c => c.effects?.dispatches || []) || [];
                for (const a of sent) {
                    if (active.get(a.key) !== a) continue;
                    const event = events.find(e => e.params?.tenant_id === tenant && e.params.request_id === a.id && ['money-recorded','money-already-recorded','money-closed','money-refused'].includes(e.name));
                    // An old response may prove the outcome, never morph a replacement form.
                    if (a.done || a.released || state(a.key).cancelled || a.form.dataset.request !== a.id) {
                        if (sent.length === 1) request.cancel();
                        if (!event || (a.done && event.name !== 'money-already-recorded')) continue;
                    }
                    if (!event) {
                        // Do not let an unproven response clear the draft or close its dialog.
                        if (sent.length === 1) request.cancel();
                        void unknown(a);
                        continue;
                    }
                    const {operation, recorded_at} = event.params;
                    const source = {'money-recorded':'submit','money-already-recorded':'different','money-closed':'closed','money-refused':'refused'}[event.name];
                    const recorded = ['submit','different'].includes(source);
                    if (recorded && (!operations.includes(operation) || !Number.isFinite(Date.parse(recorded_at)))) {
                        if (sent.length === 1) request.cancel();
                        void unknown(a);
                        continue;
                    }
                    void settle(a.row, {status:recorded ? 'recorded' : 'closed', source, actual:operation ?? null, at:recorded_at ?? null}, true);
                }
            });
            onFailure(() => sent.forEach(a => unknown(a)));
            onRedirect(({preventDefault}) => {
                if (sent.length) preventDefault();
                sent.forEach(a => unknown(a));
            });
            onError(({response, preventDefault}) => {
                if (sent.length) preventDefault();
                sent.forEach(a => unknown(a, response?.redirected ? 0 : response?.status));
            });
        });
    }
    if (window.Livewire) register();
    else document.addEventListener('livewire:init', register, {once:true});
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!form.matches('form[data-confirm]')) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (!form.closest('dialog')?.open || form.querySelector('[type=submit]').getAttribute('aria-disabled') === 'true') return;
        if (form.hasAttribute('data-money')) void submit(form);
        else void confirmAction(form, wireFor(form));
    }, true);
    document.addEventListener('click', event => {
        const switcher = event.target.closest('[data-testid=ws-mobile-trigger],[data-testid=ws-desktop-trigger],[data-ws-switch-form]');
        if (switcher && parked() && !blockSwitch()) {
            event.preventDefault(); event.stopImmediatePropagation(); location.assign('/choose-workspace'); return;
        }
        if (event.target.closest(buttons) && !canOpen()) {
            event.preventDefault(); event.stopImmediatePropagation();
        }
    }, true);
    document.addEventListener('close', event => {
        const form = event.target.querySelector?.('form[data-money]');
        if (!form || event.target.open) return;
        if (waiting?.form === form) waiting.controller.abort();
        if (prompt?.form === form) prompt = null;
        const id = form.dataset.request, a = active.get(db.keyFor(id));
        if (a && !a.done && !a.released) {
            a.hidden = true;
            warn(a.row).then(() => refresh());
        } else if (id && !window.__samianPendingSwitch) wireFor(form).$call('closeMoneyForm', id).catch(() => {});
        info = '';
        refresh();
    }, true);
    async function act({key, action}) {
        const row = shown.get(key), s = state(key);
        if (key === 'note') {
            info = '';
            paint(true);
            const first = rows.find(blocks);
            if (action === 'previous' && first?.status === 'pending') return investigate(first);
            return;
        }
        if (action === 'recent') return recent(row, terminal(row));
        if (key === 'warning') {
            const previous = prompt;
            prompt = null;
            paint();
            if (previous && action === 'proceed' && previous.form.dataset.request === previous.id) {
                accepted = previous.marker.raw;
                remembered.get(previous.id).marker = accepted;
                return submit(previous.form, previous.retry);
            }
            return;
        }
        if (action === 'hide') {
            const dialog = activeDialog();
            if (dialog) dialog.close(); else document.getElementById('main-content')?.focus();
            return;
        }
        if (action === 'reload') return location.reload();
        if (action === 'switch') return location.assign('/choose-workspace');
        if (action === 'login') return location.assign('/login');
        if (s.unsaved) return settle(s.unsaved.row, s.unsaved.outcome);
        if (!row) return;
        if (action === 'edit') {
            const dialog = formOf(s.editId)?.closest('dialog');
            if (dialog && !dialog.open) dialog.showModal();
        } else if (action === 'unlock' && damage.get(key)?.loaded) {
            await db.locked(() => db.unlock(row));
            await restore();
            const a = active.get(key);
            if (a && !byKey(key)) { a.released = true; a.form.closest('dialog')?.close(); }
        } else if (action === 'close') {
            await db.locked(() => db.dismiss(row));
            const old = active.get(key)?.form;
            if (row.source === 'different' && old && !old.dataset.request) old.closest('dialog')?.close();
        } else if (action === 'retry') {
            const form = formOf(row.id);
            if (form) {
                const dialog = form.closest('dialog');
                if (!dialog.open) dialog.showModal();
                return submit(form, true);
            }
        } else if (action === 'cancel' && oldEnough(row) && !s.busy) return investigate(row, true);
        else if (['check','retryCheck'].includes(action)) {
            const dialog = formOf(row.id)?.closest('dialog');
            if (dialog && !dialog.open && active.has(key) && !s.cancelled) dialog.showModal();
            return investigate(row);
        }
        refresh();
    }
    window.addEventListener('outcome-action', e => act(e.detail).catch(() => note('เบราว์เซอร์นี้จดผลไม่ได้ ลองตรวจอีกครั้ง')));
    window.addEventListener('outcome-ready', () => queueMicrotask(() => refresh()));
    window.addEventListener('storage', e => { if (!e.key || e.key.startsWith(db.prefix)) void restore(); });
    window.addEventListener('pageshow', () => restore());
    document.addEventListener('visibilitychange', () => { if (!document.hidden) void restore(); });
    new MutationObserver(records => {
        if (records.some(r => r.type === 'attributes' || [...r.addedNodes].some(n => n.nodeType === 1 && (n.matches('form[data-money]') || n.querySelector('form[data-money]'))))) {
            for (const change of records) {
                if (change.attributeName !== 'data-request' || !change.oldValue) continue;
                const prior = active.get(db.keyFor(change.oldValue));
                const next = change.target.dataset.request;
                if (prior?.replacement && next && next !== change.oldValue) {
                    prior.replacement = false;
                    remembered.set(next, {marker: prior.marker, previous: prior.id, opened: true});
                    state(prior.key).editId = next;
                    focusError(change.target);
                }
            }
            refresh();
            for (const form of forms()) {
                const dialog = form.closest('dialog');
                if (dialog?.open && blocked() && !active.has(db.keyFor(form.dataset.request)) && !remembered.get(form.dataset.request)?.opened) dialog.close();
                const mem = remembered.get(form.dataset.request);
                if (mem && dialog?.open) mem.opened = true;
            }
        }
    }).observe(body, {childList:true, subtree:true, attributes:true, attributeOldValue:true, attributeFilter:['open','data-request']});
    refresh(true);
    return {blocked, blockSwitch, parked, note, canOpen};
}

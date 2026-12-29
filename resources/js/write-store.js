// All changes, including conditional deletes, are synchronous inside one lock per owner.
export const operations = ['income_expense', 'transfer', 'reversal', 'allocate', 'withdraw', 'move'];
export const validId = value => typeof value === 'string' && /^[A-Za-z0-9_:.-]{8,128}$/.test(value);
const uuid = value => typeof value === 'string' && /^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(value);
const time = value => typeof value === 'string' && Number.isFinite(Date.parse(value));
export const terminal = row => ['recorded', 'closed'].includes(row?.status);
export const sameAttempt = (a, b) => a?.sent === b.sent && a.count === b.count;
export function store(owner, tenant, tenants) {
    const prefix = `money:${owner}:`;
    const requests = `${prefix}request:`;
    const latest = id => `${prefix}latest:${id}`;
    const ack = (key, id) => `${prefix}ack:${id}:${key}`;
    const keyFor = (id, scope = tenant) => `${requests}${scope}:${id}`;
    const parse = raw => { try { return JSON.parse(raw); } catch { return null; } };
    function read(key) {
        const raw = localStorage.getItem(key);
        if (raw === null) return null;
        const row = parse(raw);
        const scope = key.slice(requests.length).split(':')[0];
        const known = uuid(scope) && row?.tenant === scope;
        const damaged = {key, raw, tenant: known ? scope : null, status: 'damaged'};
        if (!known || row.owner !== owner || !validId(row.id) || key !== keyFor(row.id, scope)
            || !operations.includes(row.operation) || !Number.isSafeInteger(row.sent) || row.sent <= 0 || row.sent > 8640000000000000
            || !Number.isSafeInteger(row.count) || row.count < 1 || typeof row.warned !== 'boolean' || typeof row.parked !== 'boolean'
            || !(row.previous === null || (validId(row.previous) && row.previous !== row.id))
            || (row.status === 'pending' ? row.source !== null || row.actual !== null || row.at !== null
                : row.status === 'recorded' ? !['check','close','submit','different'].includes(row.source) || !operations.includes(row.actual) || !time(row.at) || row.parked
                    : row.status !== 'closed' || !['check','close','refused','closed'].includes(row.source) || row.at !== null || row.actual !== null || row.parked)) return damaged;
        return {...row, key};
    }
    function rows() {
        const result = [];
        for (let i = 0; i < localStorage.length; ++i) {
            const key = localStorage.key(i);
            if (!key?.startsWith(requests)) continue;
            const row = read(key);
            if (!row || (!row.tenant && localStorage.getItem(ack(key, tenant)) === '1')) continue;
            result.push(row);
        }
        return result.sort((a, b) => (a.sent || 0) - (b.sent || 0));
    }
    function marker() {
        const raw = localStorage.getItem(latest(tenant));
        if (raw === null) return {raw};
        const m = parse(raw);
        if (uuid(m?.token) && ((m.source === 'recorded' && time(m.at)) || (m.source === 'manual' && m.at === null))) return {...m, raw};
        return {raw, source: 'unreadable'};
    }
    function mark(scope, at) {
        localStorage.setItem(latest(scope), JSON.stringify({token: crypto.randomUUID(), source: at ? 'recorded' : 'manual', at}));
    }
    function put({key, ...row}) {
        localStorage.setItem(key, JSON.stringify(row));
    }
    function clearAcks(key) {
        for (const id of tenants) localStorage.removeItem(ack(key, id));
    }
    function warn(key) {
        const row = read(key);
        if (row?.status === 'pending' && !row.warned) put({...row, warned: true});
    }
    function finish(sent, outcome, seen, normal) {
        const old = read(sent.key);
        if (terminal(old)) {
            if (old.status === 'recorded' && old.source === 'check' && outcome.source === 'different') put({...old, source: 'different'});
            return;
        }
        if (seen) return;
        const pending = old?.status === 'pending';
        const row = pending ? old : sent;
        if (outcome.status === 'recorded') mark(row.tenant, outcome.at);
        if (pending && !row.warned && normal && (outcome.status === 'closed' || row.count === 1)) {
            localStorage.removeItem(row.key);
        } else {
            put({...row, ...outcome, warned: true, parked: false});
        }
        if (row.previous) {
            const previous = keyFor(row.previous, row.tenant);
            if (read(previous)?.status === 'closed') localStorage.removeItem(previous);
        }
        if (!pending) clearAcks(row.key);
    }
    function dismiss(shown) {
        const row = read(shown.key);
        if (terminal(row) && row.status === shown.status && row.source === shown.source && row.sent === shown.sent) localStorage.removeItem(row.key);
    }
    function unlock(shown) {
        const row = read(shown.key);
        if (row?.status !== 'damaged' || row.raw !== shown.raw || (row.tenant && row.tenant !== tenant)) return;
        mark(tenant, null);
        if (!row.tenant) {
            localStorage.setItem(ack(row.key, tenant), '1');
            if (!tenants.length || !tenants.every(id => localStorage.getItem(ack(row.key, id)) === '1')) return;
        }
        localStorage.removeItem(row.key);
        clearAcks(row.key);
    }
    async function locked(fn, controller = new AbortController()) {
        if (!navigator.locks?.request) throw Error('unsupported');
        const timer = setTimeout(() => controller.abort(Error('busy')), 5000);
        try {
            return await navigator.locks.request(prefix, {signal: controller.signal}, () => {
                controller.signal.throwIfAborted();
                return fn();
            });
        } finally { clearTimeout(timer); }
    }
    return {prefix, keyFor, read, rows, put, marker, locked, warn, finish, dismiss, unlock, clearAcks};
}

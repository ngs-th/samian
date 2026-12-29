const labels = {
    check: 'ตรวจผล', retryCheck: 'ตรวจอีกครั้ง', cancel: 'ยกเลิกคำขอนี้', retry: 'ส่งอีกครั้ง',
    hide: 'ปิดไปก่อน', close: 'ปิด', recent: 'ดูรายการ', unlock: 'ดูรายการล่าสุดแล้ว ปลดล็อก',
    edit: 'กลับไปแก้', proceed: 'บันทึกต่อ', login: 'เข้าสู่ระบบ', switch: 'เลือกบัญชีอื่น',
    reload: 'โหลดหน้านี้ใหม่', previous: 'ตรวจผลรายการก่อนหน้า',
};
export function notice(key, text, actions, status = 'info') {
    return {key, text, status, actions: actions.map(id => ({id, label: labels[id]}))};
}
export function clock(value) {
    const d = new Date(value);
    if (!Number.isFinite(d.getTime())) return 'ไม่ทราบเวลา';
    const zone = {timeZone: 'Asia/Bangkok'};
    const day = date => date.toLocaleDateString('th-TH', zone);
    return (day(d) === day(new Date()) ? '' : day(d) + ' ') + d.toLocaleTimeString('th-TH', {...zone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23'});
}
export function cannotStore(error, retry) {
    const first = 'ครั้งนี้ไม่ได้ส่ง ';
    const again = 'ส่งซ้ำไม่ได้ ยังไม่รู้ผลของคำขอแรก ';
    if (error.message === 'busy') return (retry ? again : first) + 'แท็บอื่นของระบบนี้ยังทำงานค้างอยู่ ลองอีกครั้ง';
    if (error.message === 'unsupported') return (retry ? again : first) + 'เบราว์เซอร์นี้เก่าเกินไป อัปเดตแล้วลองอีกครั้ง';
    return retry ? 'ส่งซ้ำไม่ได้ เพราะเบราว์เซอร์นี้เก็บข้อมูลกันรายการซ้ำไม่ได้ ยังไม่รู้ผลของคำขอแรก' : first + 'เบราว์เซอร์นี้ไม่ให้เก็บข้อมูลกันรายการซ้ำ';
}
export function warning(marker) {
    if (marker.source === 'recorded') return `มีรายการที่บันทึกแล้วเมื่อ ${clock(marker.at)} อาจมีรายการอื่นด้วย ดูว่าไม่ใช่รายการเดียวกันก่อนบันทึก`;
    return marker.source === 'manual' ? 'มีคำขอที่ปลดล็อกเองและยังไม่รู้ผล ดูรายการล่าสุดก่อนบันทึก' : 'อ่านข้อมูลรายการก่อนหน้าไม่ได้ ดูรายการล่าสุดก่อนบันทึก';
}
export function resultText(row, state, badge) {
    if (row.status === 'closed') {
        if (state.stale) return 'ไม่ได้บันทึก ' + (state.stale === 409 ? 'หน้านี้ใช้ต่อไม่ได้ เพราะอีกแท็บสลับบัญชีไปแล้ว' : 'หน้านี้หมดอายุ โหลดหน้านี้ใหม่แล้วกรอกอีกครั้ง');
        if (state.cancelled) return row.source === 'close' ? 'ยกเลิกคำขอแล้ว รายการนี้ไม่ถูกบันทึก ถ้ายังต้องการ ให้เปิดฟอร์มและกรอกใหม่' : 'ไม่ได้บันทึก เปิดฟอร์มใหม่เพื่อกรอกอีกครั้ง';
        return `คำขอที่ส่งเมื่อ ${clock(row.sent)} ไม่ได้บันทึก (เฉพาะคำขอนี้)`;
    }
    const at = clock(row.at);
    const prefix = state.cancelled && !state.stale && row.source === 'close' ? 'ยกเลิกไม่ได้ ' : '';
    if (row.source === 'different') return `คำขอนี้มีรายการบันทึกไว้แล้ว เมื่อ ${at} ข้อมูลที่เพิ่งส่งไม่ได้บันทึกเพิ่ม`;
    if (row.actual !== row.operation) return prefix + `พบรายการของคำขอนี้ เมื่อ ${at} แต่ชนิดไม่ตรงกับที่จดไว้ ดูรายการก่อนกรอกใหม่`;
    if (row.source === 'submit') return `บันทึกเข้าบัญชี ${badge} แล้ว เมื่อ ${at}`;
    return prefix + `คำขอนี้มีรายการบันทึกแล้ว เมื่อ ${at} ดูรายการเพื่อตรวจรายละเอียด`;
}
export function pendingNotice(row, state, ready, canRetry) {
    const show = (text, actions = ['retryCheck']) => notice(row.key, text, [...actions, 'hide'], 'pending');
    if (row.parked && !state.busy) return show('เปิดบัญชีนี้ไม่ได้ จึงตรวจคำขอที่ค้างไม่ได้ ใช้บัญชีอื่นต่อได้', ['switch', 'retryCheck']);
    if (state.busy) return show(state.busy === 'close' ? 'กำลังยกเลิกคำขอ…' : 'กำลังตรวจผล…', []);
    if (state.message) return show(state.message);
    switch (state.phase) {
    case 'sending': return show('กำลังบันทึก…', []);
    case 'restored': return show('แท็บที่ส่งรายการนี้ยังเปิดอยู่ กำลังตรวจผลให้ บัญชีนี้จึงล็อกอีกครั้ง', ['check']);
    case 'login': return show('หมดเวลาเข้าสู่ระบบ เข้าสู่ระบบอีกครั้งแล้วระบบจะตรวจผลให้', ['login']);
    case 'forbidden': return show('ตรวจผลไม่ได้ โหลดหน้านี้ใหม่แล้วลองอีกครั้ง', ['retryCheck','reload']);
    case 'readonly': return show('ยังไม่พบรายการนี้ และยังไม่รู้ผลแน่นอน ตอนนี้บัญชีนี้แก้ข้อมูลไม่ได้ จึงส่งซ้ำหรือยกเลิกคำขอไม่ได้ ดูรายการล่าสุด แล้วตรวจอีกครั้งภายหลัง', ['recent','retryCheck']);
    case 'noClose': return show('ยกเลิกคำขอไม่ได้ เพราะบัญชีนี้แก้ข้อมูลไม่ได้ในตอนนี้ ยังไม่รู้ผลบันทึก', ['recent','retryCheck']);
    case 'cancelUnknown': return show('ยังไม่รู้ว่ายกเลิกสำเร็จหรือไม่ ตรวจผลก่อน', ['retryCheck','cancel']);
    case 'timeout': return show('ยังตรวจไม่เสร็จ ลองอีกครั้ง');
    case 'failed': return show('ตรวจผลไม่ได้ ลองอีกครั้ง');
    case 'not_found':
        if (!ready) return show('กำลังรอผลของรายการที่เพิ่งส่ง');
        if (canRetry && row.count > 1) return show('ส่งอีกครั้งไม่สำเร็จ: ยังยืนยันผลไม่ได้ ยังไม่รู้ผลของคำขอแรก', ['cancel','retryCheck']);
        if (canRetry) return show('ยังไม่พบรายการนี้ คำขออาจมาถึงทีหลัง ส่งอีกครั้งจะไม่บันทึกซ้ำ', ['retry','cancel']);
        return show(`ยังไม่พบรายการที่ส่งเมื่อ ${clock(row.sent)} ยกเลิกคำขอก่อนกรอกใหม่ ถ้าบันทึกไปแล้ว ระบบจะบอก`, ['cancel','retryCheck']);
    default: return show('ยังไม่รู้ผลบันทึกล่าสุด อาจบันทึกไปแล้ว ตรวจผลก่อนกรอกใหม่', ['check']);
    }
}

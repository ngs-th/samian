<?php

namespace App\Livewire\Shell;

final class Navigation
{
    /**
     * The 12 shell pages approved in W-00 / AD-10, in navigation order.
     *
     * @var array<string, array{label: string, title: string, icon: string, description: string}>
     */
    public const PAGES = [
        'overview' => [
            'label' => 'ภาพรวม',
            'title' => 'ภาพรวม',
            'icon' => 'home',
            'description' => 'ภาพรวมบัญชีและยอดเงินจริงจะแสดงที่นี่',
        ],
        'inbox' => [
            'label' => 'กล่องตรวจ',
            'title' => 'กล่องตรวจ',
            'icon' => 'inbox',
            'description' => 'รายการรอตรวจจากมือถือและ AI จะรวมอยู่ที่นี่',
        ],
        'accounts' => [
            'label' => 'บัญชีเงินจริง',
            'title' => 'บัญชีเงินจริง',
            'icon' => 'banknotes',
            'description' => 'บัญชีเงินสด ธนาคาร และบัตรเครดิตจริงจะจัดการที่นี่',
        ],
        'allocations' => [
            'label' => 'กระเป๋าจัดสรร',
            'title' => 'กระเป๋าจัดสรร',
            'icon' => 'wallet',
            'description' => 'แผนแบ่งเงินในกระเป๋าจัดสรรจะแสดงที่นี่ แยกจากเงินจริงเสมอ',
        ],
        'transactions' => [
            'label' => 'รายการ',
            'title' => 'รายการ',
            'icon' => 'list-bullet',
            'description' => 'รายการรับ จ่าย โอน และภาษีจะบันทึกและแสดงที่นี่',
        ],
        'cashflow' => [
            'label' => 'กระแสเงินสด',
            'title' => 'กระแสเงินสด',
            'icon' => 'chart-bar',
            'description' => 'กระแสเงินสดและแนวโน้มรายเดือนจะแสดงที่นี่',
        ],
        'pending' => [
            'label' => 'รอรับ / รอจ่าย',
            'title' => 'รอรับ / รอจ่าย',
            'icon' => 'clock',
            'description' => 'ยอดรอรับและรอจ่ายพร้อมกำหนดชำระจะแสดงที่นี่',
        ],
        'recurring' => [
            'label' => 'รายจ่ายประจำ',
            'title' => 'รายจ่ายประจำ',
            'icon' => 'arrow-path',
            'description' => 'รายการค่าใช้จ่ายประจำและงวดถัดไปจะจัดการที่นี่',
        ],
        'counterparties' => [
            'label' => 'คู่ค้า',
            'title' => 'คู่ค้า',
            'icon' => 'users',
            'description' => 'เจ้าหนี้ ลูกหนี้ และลูกค้าของบัญชีนี้จะรวมอยู่ที่นี่',
        ],
        'tax' => [
            'label' => 'สรุป WHT / VAT',
            'title' => 'สรุป WHT / VAT',
            'icon' => 'receipt-percent',
            'description' => 'สรุปภาษีหัก ณ ที่จ่ายและภาษีมูลค่าเพิ่มตามช่วงวันจะแสดงที่นี่',
        ],
        'documents' => [
            'label' => 'ใบเสนอราคา / ใบแจ้งหนี้ / ใบเสร็จ',
            'title' => 'เอกสาร',
            'icon' => 'document-text',
            'description' => 'ใบเสนอราคา ใบแจ้งหนี้ และใบเสร็จของบัญชีนี้จะแสดงที่นี่',
        ],
        'settings' => [
            'label' => 'ตั้งค่า',
            'title' => 'ตั้งค่า',
            'icon' => 'cog-6-tooth',
            'description' => 'โปรไฟล์ ความปลอดภัย AI และการส่งออกข้อมูลจะจัดการที่นี่',
        ],
    ];

    /**
     * Sidebar groups (headings are visual dividers, not menu items).
     *
     * @var list<array{heading: ?string, items: list<string>}>
     */
    public const GROUPS = [
        ['heading' => null, 'items' => ['overview', 'inbox']],
        ['heading' => 'เงิน', 'items' => ['accounts', 'allocations', 'transactions']],
        ['heading' => 'กระแสเงิน', 'items' => ['cashflow', 'pending', 'recurring', 'counterparties']],
        ['heading' => 'ภาษี', 'items' => ['tax']],
        ['heading' => 'เอกสาร', 'items' => ['documents']],
        ['heading' => null, 'items' => ['settings']],
    ];

    /**
     * @return array{label: string, title: string, icon: string, description: string}|null
     */
    public static function page(string $key): ?array
    {
        return self::PAGES[$key] ?? null;
    }

    public static function url(string $tenantId, string $page): string
    {
        return route('tenant.'.$page, ['tenant' => $tenantId]);
    }
}

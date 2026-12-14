<?php

use yii\db\Migration;

/**
 * Skills for every RMUTT faculty, in groups so the pickers stay readable.
 * The six original skills keep their ids (users and posts already point at them).
 */
class m261214_000002_expand_skills extends Migration
{
    /** group => names, in display order. Existing names are matched, not re-inserted. */
    private const GROUPS = [
        'ไอทีและซอฟต์แวร์' => [
            'เขียนเว็บ', 'พัฒนาแอปมือถือ', 'เขียนโปรแกรม/Backend', 'ฐานข้อมูล',
            'AI/Machine Learning', 'ระบบเครือข่าย/ความปลอดภัยไซเบอร์', 'พัฒนาเกม',
        ],
        'ข้อมูลและวิจัย' => [
            'วิเคราะห์ข้อมูล', 'สถิติ', 'Excel/สเปรดชีต', 'ทำวิจัย/เขียนรายงานวิชาการ',
        ],
        'สื่อและคอนเทนต์' => [
            'ตัดต่อ', 'ถ่ายวิดีโอ', 'ถ่ายภาพ', 'เขียนคอนเทนต์', 'เขียนบท',
            'Motion Graphic/แอนิเมชัน', 'บันทึกเสียง/ทำเพลง', 'พิธีกร/พากย์เสียง', 'ดูแลโซเชียลมีเดีย',
        ],
        'ออกแบบและศิลปะ' => [
            'UI/UX', 'กราฟิกดีไซน์', 'วาดภาพประกอบ', 'โมเดล 3D/เรนเดอร์',
            'ออกแบบผลิตภัณฑ์/แพ็กเกจจิ้ง', 'ออกแบบสถาปัตยกรรม/ภายใน', 'ออกแบบแฟชั่น/ตัดเย็บ', 'งานหัตถกรรม/ศิลปะไทย',
        ],
        'วิศวกรรมและงานช่าง' => [
            'เขียนแบบ CAD', 'ไฟฟ้า/อิเล็กทรอนิกส์', 'IoT/Arduino', 'หุ่นยนต์/ระบบอัตโนมัติ',
            'งานเครื่องกล/ซ่อมบำรุง', 'งานโยธา/สำรวจ', 'งานผลิต/ควบคุมคุณภาพ',
        ],
        'ธุรกิจและการจัดการ' => [
            'การตลาด/การตลาดออนไลน์', 'บัญชี/การเงิน', 'แผนธุรกิจ/สตาร์ทอัพ', 'บริหารโครงการ', 'โลจิสติกส์',
        ],
        'ภาษาและการสื่อสาร' => [
            'ภาษาอังกฤษ', 'ภาษาจีน', 'ภาษาญี่ปุ่น', 'แปล/ล่าม', 'นำเสนอ/Pitching',
        ],
        'วิทยาศาสตร์ เกษตร และอาหาร' => [
            'งานแล็บ/การทดลอง', 'เกษตร/ปลูกพืช', 'ปศุสัตว์/ประมง', 'อาหาร/เบเกอรี่', 'โภชนาการ', 'สิ่งแวดล้อม/พลังงาน',
        ],
        'สุขภาพ บริการ และการศึกษา' => [
            'ดูแลสุขภาพ/ปฐมพยาบาล', 'แพทย์แผนไทย/สมุนไพร', 'นวดไทย/สปา', 'โรงแรม/ท่องเที่ยว', 'จัดอีเวนต์', 'สอน/ติว',
        ],
    ];

    public function safeUp()
    {
        $this->addColumn('skill', 'group_name', $this->string(50)->notNull()->defaultValue(''));
        $this->addColumn('skill', 'sort_order', $this->smallInteger()->unsigned()->notNull()->defaultValue(0));

        $order = 0;
        foreach (self::GROUPS as $group => $names) {
            foreach ($names as $name) {
                $order += 10;
                $updated = $this->db->createCommand()
                    ->update('skill', ['group_name' => $group, 'sort_order' => $order], ['name' => $name])
                    ->execute();
                if ($updated === 0) {
                    $this->insert('skill', ['name' => $name, 'group_name' => $group, 'sort_order' => $order]);
                }
            }
        }
    }

    public function safeDown()
    {
        // Original seed is ids 1-6; anything else came from this migration.
        $this->delete('skill', ['>', 'id', 6]);
        $this->dropColumn('skill', 'sort_order');
        $this->dropColumn('skill', 'group_name');
    }
}

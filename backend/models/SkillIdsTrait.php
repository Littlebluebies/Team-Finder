<?php

namespace app\models;

use Yii;

trait SkillIdsTrait
{
    public function validateSkills($attribute)
    {
        if (!is_array($this->$attribute) || $this->$attribute === []) {
            $this->addError($attribute, 'เลือกอย่างน้อย 1 ทักษะ');
            return;
        }

        $values = $this->$attribute;
        foreach ($values as $value) {
            if (filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value < 1) {
                $this->addError($attribute, 'รหัสทักษะต้องเป็นจำนวนเต็มบวก');
                return;
            }
        }

        $ids = array_map('intval', $values);
        if (count(array_unique($ids)) !== count($ids)) {
            $this->addError($attribute, 'เลือกทักษะซ้ำกัน');
            return;
        }

        if ((int)Skill::find()->where(['id' => $ids])->count() !== count($ids)) {
            $this->addError($attribute, 'มีทักษะที่ไม่อยู่ในรายการ');
            return;
        }

        $this->$attribute = array_values($ids);
    }
}

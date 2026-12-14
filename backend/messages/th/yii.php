<?php

// Yii's own Thai messages, with the ones users meet most often reworded to read naturally.
return array_replace(require Yii::getAlias('@yii/messages/th/yii.php'), [
    '{attribute} cannot be blank.' => 'ยังไม่ได้กรอก {attribute}',
    '{attribute} is invalid.' => '{attribute} ไม่ถูกต้อง',
    '{attribute} is not a valid email address.' => 'รูปแบบอีเมลไม่ถูกต้อง',
    '{attribute} "{value}" has already been taken.' => '{attribute}นี้มีบัญชีใช้อยู่แล้ว',
    '{attribute} must be an integer.' => '{attribute} ต้องเป็นตัวเลขจำนวนเต็ม',
    '{attribute} must be no less than {min}.' => '{attribute} ต้องไม่น้อยกว่า {min}',
    '{attribute} must be no greater than {max}.' => '{attribute} ต้องไม่เกิน {max}',
    '{attribute} should contain at least {min, number} {min, plural, one{character} other{characters}}.' => '{attribute} ต้องมีอย่างน้อย {min, number} ตัวอักษร',
    '{attribute} should contain at most {max, number} {max, plural, one{character} other{characters}}.' => '{attribute} ยาวได้ไม่เกิน {max, number} ตัวอักษร',
]);

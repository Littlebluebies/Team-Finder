<?php

use yii\db\Migration;

/**
 * People outside RMUTT (faculty = User::OUTSIDER) have no study year, so year may be NULL.
 * The check still holds for students: NULL passes a CHECK constraint.
 */
class m261214_000003_allow_outsider_year extends Migration
{
    public function safeUp()
    {
        $this->alterColumn('user', 'year', $this->tinyInteger()->unsigned()->null());
    }

    public function safeDown()
    {
        $this->update('user', ['year' => 1], ['year' => null]);
        $this->alterColumn('user', 'year', $this->tinyInteger()->unsigned()->notNull());
    }
}

<?php

use yii\db\Migration;

/**
 * 6-digit password reset codes, stored as SHA-256 like email codes.
 * Separate columns so a pending email verification and a reset never overwrite each other.
 */
class m261214_000001_add_password_reset extends Migration
{
    public function safeUp()
    {
        $this->addColumn('user', 'reset_code_hash', $this->char(64)->null());
        $this->addColumn('user', 'reset_code_expires_at', $this->dateTime()->null());
        $this->addColumn('user', 'reset_code_sent_at', $this->dateTime()->null());
        $this->addColumn('user', 'reset_code_attempts', $this->tinyInteger()->unsigned()->notNull()->defaultValue(0));
    }

    public function safeDown()
    {
        $this->dropColumn('user', 'reset_code_attempts');
        $this->dropColumn('user', 'reset_code_sent_at');
        $this->dropColumn('user', 'reset_code_expires_at');
        $this->dropColumn('user', 'reset_code_hash');
    }
}

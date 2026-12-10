<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        $db = DB::connection('mysql');
        $db->statement('ALTER TABLE cnc_users ADD COLUMN IF NOT EXISTS enalog_user_id BIGINT UNSIGNED NULL,
            ADD UNIQUE INDEX IF NOT EXISTS cnc_users_enalog_unique (enalog_user_id)');
        $db->statement("UPDATE cnc_users c JOIN (
            SELECT LOWER(TRIM(email)) AS email_key, MIN(id) AS user_id FROM users
            WHERE email IS NOT NULL AND TRIM(email) <> ''
            GROUP BY LOWER(TRIM(email)) HAVING COUNT(*) = 1
        ) u ON LOWER(TRIM(c.email)) = u.email_key
        LEFT JOIN cnc_users linked ON linked.enalog_user_id = u.user_id
        SET c.enalog_user_id = u.user_id
        WHERE c.enalog_user_id IS NULL AND linked.id IS NULL");
    }

    public function down(): void
    {
        DB::connection('mysql')->statement('ALTER TABLE cnc_users DROP INDEX cnc_users_enalog_unique,
            DROP COLUMN enalog_user_id');
    }
};

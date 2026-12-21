<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Social sign-in (Google / Apple) for the eNalog mobile app.
 *
 * Users live on the local MySQL connection, never on Pantheon (sqlsrv). The connection is pinned
 * so a plain `php artisan migrate` can not touch the Pantheon database by accident.
 *
 * The `->change()` on `password` is written as raw MySQL rather than via the schema builder,
 * matching 2026_06_10_120000_make_users_email_nullable — the repo avoids doctrine/dbal.
 */
return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->table('users', function (Blueprint $table) {
            if (! Schema::connection('mysql')->hasColumn('users', 'google_id')) {
                $table->string('google_id')->nullable()->unique()->after('email');
            }
            if (! Schema::connection('mysql')->hasColumn('users', 'apple_id')) {
                $table->string('apple_id')->nullable()->unique()->after('google_id');
            }
            if (! Schema::connection('mysql')->hasColumn('users', 'apple_refresh_token')) {
                $table->text('apple_refresh_token')->nullable()->after('apple_id');
            }
        });

        // A user who only ever signs in with Google/Apple has no password.
        Schema::connection('mysql')->getConnection()->statement(
            'ALTER TABLE `users` MODIFY `password` VARCHAR(255) NULL'
        );
    }

    public function down(): void
    {
        Schema::connection('mysql')->table('users', function (Blueprint $table) {
            foreach (['google_id', 'apple_id', 'apple_refresh_token'] as $column) {
                if (Schema::connection('mysql')->hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        // Restore NOT NULL, backfilling any null passwords so the ALTER can not fail.
        $connection = Schema::connection('mysql')->getConnection();
        $connection->statement("UPDATE `users` SET `password` = '' WHERE `password` IS NULL");
        $connection->statement('ALTER TABLE `users` MODIFY `password` VARCHAR(255) NOT NULL');
    }
};

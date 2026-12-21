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
 * Provider identities attach to existing users. Their passwords stay unchanged.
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

    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        $schema = Schema::connection('mysql');
        if (!$schema->hasTable('companies')) {
            $schema->create('companies', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->string('slug', 40)->unique();
                $table->string('name');
            });
        }

        if (!$schema->hasColumn('users', 'company_id')) {
            $schema->table('users', function (Blueprint $table) {
                $table->foreignId('company_id')->nullable();
            });
        }

        $hasCompanyForeignKey = DB::connection('mysql')->table('information_schema.KEY_COLUMN_USAGE')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'users')
            ->where('COLUMN_NAME', 'company_id')
            ->where('REFERENCED_TABLE_NAME', 'companies')
            ->where('REFERENCED_COLUMN_NAME', 'id')
            ->exists();
        if (!$hasCompanyForeignKey) {
            $schema->table('users', function (Blueprint $table) {
                $table->foreign('company_id')->references('id')->on('companies');
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Company rollout is forward-only.');
    }
};

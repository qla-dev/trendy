<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->table('alkus_invoice_scans', function (Blueprint $table) {
            $table->unsignedBigInteger('calculation_source_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->table('alkus_invoice_scans', function (Blueprint $table) {
            $table->dropColumn('calculation_source_id');
        });
    }
};

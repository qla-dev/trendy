<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->table('alkus_invoice_scans', function (Blueprint $table) {
            // App-private note for a scanned invoice. Never transferred to Pantheon.
            $table->text('note')->nullable()->after('draft');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->table('alkus_invoice_scans', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};

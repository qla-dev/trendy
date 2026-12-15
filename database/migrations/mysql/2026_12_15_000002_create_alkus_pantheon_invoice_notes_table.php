<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->create('alkus_pantheon_invoice_notes', function (Blueprint $table) {
            $table->id();
            $table->string('pantheon_key', 20)->unique();
            $table->text('note');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('alkus_pantheon_invoice_notes');
    }
};

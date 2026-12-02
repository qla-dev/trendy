<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->create('alkus_invoice_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_id');
            $table->string('status', 24);
            $table->string('source_name');
            $table->string('source_path')->nullable();
            $table->string('source_mime', 40);
            $table->unsignedInteger('page_count');
            $table->unsignedInteger('estimated_tokens');
            $table->unsignedInteger('billed_tokens')->default(0);
            $table->unsignedSmallInteger('token_price_cents');
            $table->string('requested_optimization', 40)->nullable();
            $table->string('optimization', 40)->nullable();
            $table->json('draft')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'request_id']);
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('alkus_invoice_scans');
    }
};

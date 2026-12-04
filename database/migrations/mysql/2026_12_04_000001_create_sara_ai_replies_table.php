<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->create('sara_ai_replies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->uuid('conversation_id');
            $table->unsignedInteger('revision');
            $table->text('question');
            $table->json('reply');
            $table->timestamp('created_at');
            $table->unique(['user_id', 'conversation_id', 'revision']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('sara_ai_replies');
    }
};

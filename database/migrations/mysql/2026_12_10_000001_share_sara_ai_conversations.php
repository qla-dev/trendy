<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection('mysql');
        $db->transaction(function () use ($db): void {
            // Each account could previously start a separate thread with the same UUID.
            $duplicates = $db->table('sara_ai_replies')->where('revision', 0)
                ->groupBy('conversation_id')->havingRaw('COUNT(*) > 1')->pluck('conversation_id');

            foreach ($duplicates as $conversationId) {
                $otherOwners = $db->table('sara_ai_replies')->where('conversation_id', $conversationId)
                    ->where('revision', 0)->orderBy('id')->pluck('user_id')->skip(1);

                foreach ($otherOwners as $userId) {
                    $db->table('sara_ai_replies')->where('conversation_id', $conversationId)->where('user_id', $userId)
                        ->update(['conversation_id' => (string) Str::uuid()]);
                }
            }
        });

        Schema::connection('mysql')->table('sara_ai_replies', function (Blueprint $table) {
            $table->unique(['conversation_id', 'revision']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->table('sara_ai_replies', function (Blueprint $table) {
            $table->dropUnique(['conversation_id', 'revision']);
            $table->dropIndex(['created_at']);
        });
    }
};

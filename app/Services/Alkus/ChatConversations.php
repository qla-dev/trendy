<?php

namespace App\Services\Alkus;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ChatConversations
{
    public function summaries(int $userId): array
    {
        $summaries = [];
        foreach (File::glob($this->directory($userId).'/*.json') as $path) {
            $conversation = $this->find($userId, basename($path, '.json'));
            if ($conversation !== null) {
                unset($conversation['messages']);
                $summaries[] = $conversation;
            }
        }
        usort($summaries, fn ($a, $b) => $b['updatedAt'] <=> $a['updatedAt']);

        return $summaries;
    }

    public function find(int $userId, string $id): ?array
    {
        abort_unless(Str::isUuid($id), 404);
        $path = $this->directory($userId).'/'.strtolower($id).'.json';

        return File::exists($path) ? json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR) : null;
    }

    public function answer(int $userId, string $id, int $revision, string $question, callable $reply): array
    {
        abort_unless(Str::isUuid($id), 404);
        $id = strtolower($id);
        $lock = Cache::store('file')->lock("alkus:conversation:$userId:$id", 180);
        abort_unless($lock->get(), 409, 'LaraAI već obrađuje zahtjev za ovaj razgovor.');

        try {
            $conversation = $this->find($userId, $id);
            $messages = $conversation['messages'] ?? [];
            if (count($messages) !== $revision) {
                return ['conflict' => true];
            }
            $directory = $this->directory($userId);
            File::ensureDirectoryExists($directory, 0700);
            $answer = $reply();
            $messages[] = ['role' => 'user', 'content' => $question];
            $messages[] = [
                'role' => 'assistant', 'content' => $answer['answer'],
                'sources' => $answer['sources'], 'suggestions' => $answer['suggestions'], 'charts' => $answer['charts'],
            ];
            File::replace("$directory/$id.json", json_encode([
                'id' => $id,
                'title' => $conversation['title'] ?? Str::limit(Str::squish($question), 140),
                'updatedAt' => now()->toISOString(),
                'messages' => $messages,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 0600);

            return $answer;
        } finally {
            $lock->release();
        }
    }

    private function directory(int $userId): string
    {
        return storage_path("app/alkus/chat-conversations/$userId");
    }
}

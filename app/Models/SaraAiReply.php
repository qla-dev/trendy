<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaraAiReply extends Model
{
    public const TOKENS_PER_REPLY = 1;

    protected $connection = 'mysql';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'conversation_id', 'revision', 'question', 'reply'];

    protected $casts = ['reply' => 'array'];

    public function messages(): array
    {
        return [
            ['role' => 'user', 'content' => $this->question],
            ['role' => 'assistant', 'content' => $this->reply['answer'],
                'suggestions' => $this->reply['suggestions'], 'charts' => $this->reply['charts'],
                'sources' => $this->reply['sources']],
        ];
    }
}

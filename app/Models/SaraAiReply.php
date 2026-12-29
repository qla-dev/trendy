<?php

namespace App\Models;

use App\Services\SaraAi\WorkerFinancials;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SaraAiReply extends Model
{
    public const TOKENS_PER_REPLY = 1;

    protected $connection = 'mysql';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'conversation_id', 'revision', 'question', 'reply'];

    protected $casts = ['reply' => 'array'];

    public static function visibleTo(User $user): Builder
    {
        $query = self::query();
        if ($user->isAppleReviewer()) {
            $query->where('user_id', $user->id);
        } elseif ($user->isAdmin()) {
            return $query;
        }

        // A later turn can repeat figures from any earlier report in the thread.
        return $query->whereNotIn('conversation_id', self::query()->select('conversation_id')
            ->where('reply->adminOnly', true)
            // Older reports carry the report name in their download URL.
            ->orWhere('reply', 'like', '%worker_margin%')
            ->orWhere('reply->answer', 'like', '%marža po radniku%')
            ->orWhere('reply->answer', 'like', '%| Neto plata%'));
    }

    public function setReplyAttribute(array $reply): void
    {
        if (isset($reply['payrollMonth'])) {
            $reply['adminOnly'] = true;
            $reply['encryptedPayroll'] = Crypt::encryptString($reply['answer']);
            $reply['answer'] = 'Neto plate za '.$reply['payrollMonth'];
        }
        $this->attributes['reply'] = $this->castAttributeAsJson('reply', $reply);
    }

    public function messages(): array
    {
        $messages = $this->contextMessages();
        if (isset($this->reply['encryptedPayroll'])) {
            abort_unless(WorkerFinancials::allowed(), 403);
            $messages[1]['content'] = Crypt::decryptString($this->reply['encryptedPayroll']);
        }

        return $messages;
    }

    public function contextMessages(): array
    {
        return [
            ['role' => 'user', 'content' => $this->question],
            ['role' => 'assistant', 'content' => $this->reply['answer'],
                'suggestions' => $this->reply['suggestions'], 'charts' => $this->reply['charts'],
                'sources' => $this->reply['sources']],
        ];
    }
}

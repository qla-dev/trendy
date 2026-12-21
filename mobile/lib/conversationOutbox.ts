import { conversationKey, conversationStorage } from '@/stores/conversationStorage';
import { apiRequest } from '@/lib/api';
import type { MarkMessage } from '@/services/mark';
import { learningActivityKey, trackLearning } from '@/stores/learningActivity';
import { createDurableOutbox, type OutboxEntry } from './durableOutbox';
export type { OutboxEntry } from './durableOutbox';

async function send(entry: OutboxEntry) {
  const key = learningActivityKey();
  const options = { method: 'POST', body: JSON.stringify(entry.payload) };
  if (entry.path === '/messages') {
    const result = await apiRequest<{ sent: MarkMessage; reply: MarkMessage; opening?: MarkMessage | null }>(entry.path, options);
    if (!entry.payload.quiz_question) {
      trackLearning('questions', result.sent.id, new Date(result.sent.sent_at), key);
    }
    const quiz = result.reply?.meta?.quiz;
    if (quiz && typeof quiz === 'object' && 'kind' in quiz && quiz.kind === 'flashcards') {
      trackLearning('flashcards', result.reply.id, new Date(result.reply.sent_at), key);
    }
    return result;
  }

  const result = await apiRequest<MarkMessage>(entry.path, options);
  if (entry.path === '/mark/realtime/transcript' && result.role === 'user') {
    trackLearning('questions', result.id, new Date(result.sent_at), key);
  }
  return result;
}

const outbox = createDurableOutbox({
  read: scope => JSON.parse(conversationStorage.getString(scope) ?? '[]') as OutboxEntry[],
  write: (scope, entries) => conversationStorage.set(scope, JSON.stringify(entries)),
}, send, () => conversationKey('outbox'));
export const readOutbox = outbox.read;
export const enqueue = outbox.enqueue;
export const deliverEntry = outbox.submit;
export const flushOutbox = outbox.flush;

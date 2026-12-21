import i18n, { LANGUAGES } from '@/i18n';
import type { MarkMessage } from '@/services/mark';
import { conversationKey, conversationStorage } from '@/stores/conversationStorage';

const promptKey = (turnId: string) => conversationKey(`mark-prompt:${turnId}`);

export function rememberAutomaticPrompt(turnId: string) {
  conversationStorage.set(promptKey(turnId), true);
}

export function isAutomaticPrompt(message: MarkMessage) {
  if (message.role !== 'user') return false;
  if (message.meta?.automatic_prompt === true) return true;
  const storedId = message.realtime_item_id;
  return storedId?.startsWith('turn_') === true && conversationStorage.getBoolean(promptKey(storedId.slice(5))) === true;
}

// Existing Trijaža conversations predate the automatic prompt flag.
export function isLegacyTriagePrompt(body: string) {
  return LANGUAGES.some(({ code }) => ['practicePrompt', 'practiceQuestionPrompt'].some(key => {
    const template = i18n.getResource(code, 'translation', `triage.${key}`);
    if (typeof template !== 'string') return false;
    const prefix = template.slice(0, template.indexOf('{{'));
    const suffix = template.slice(template.lastIndexOf('}}') + 2);
    return Boolean(prefix && suffix && body.startsWith(prefix) && body.endsWith(suffix));
  }));
}

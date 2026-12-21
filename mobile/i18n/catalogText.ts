import en from './locales/en.json';

type Catalog = 'catalogFields' | 'catalogTitles' | 'catalogSubtitles' |
  'triageNames' | 'triageDescriptions' | 'triageCases' | 'triageQuestions' | 'triageFlagQuestions' | 'triageFlagWarnings' |
  'practiceWorkflowNames' | 'practiceWorkflowPurposes' | 'practiceScenarioNames' | 'apiMessages';
type Translate = (key: string, options?: Record<string, unknown>) => string;

// The published English text identifies the bundled edition. Admin-edited text takes precedence.
export function catalogText(t: Translate, catalog: Catalog, id: string, published: string): string {
  const originals: Record<string, string> = en[catalog];
  return Object.hasOwn(originals, id) && originals[id] === published ? t(`${catalog}.${id}`) : published;
}

export function catalogTopicTitle(t: Translate, published: string): string {
  return catalogTextByValue(t, 'catalogTitles', published);
}

export function catalogTextByValue(t: Translate, catalog: Catalog, published: string): string {
  const original = Object.entries(en[catalog]).find(([, value]) => value === published);
  return original ? t(`${catalog}.${original[0]}`) : published;
}

export function skillName(t: Translate, skill: { key: string; name: string }): string {
  return t(`skillNames.${skill.key}`, { defaultValue: skill.name });
}

export function skillDescription(t: Translate, skill: { key: string; description?: string | null }): string {
  return t(`skillDescriptions.${skill.key}`, { defaultValue: skill.description ?? '' });
}

export type Difficulty = 'easy' | 'medium' | 'hard';
export type GenderChoice = 'M' | 'F' | 'any';
export type AgeBand = '18-34' | '35-54' | '55-74' | '75+';

export type CaseSetup = {
  difficulty: Difficulty;
  specialty: string | 'any';
  gender: GenderChoice;
  ageBand: AgeBand | 'any';
};

export const AGE_BANDS: AgeBand[] = ['18-34', '35-54', '55-74', '75+'];
export const DIFFICULTIES: Difficulty[] = ['easy', 'medium', 'hard'];

function pick<T>(items: T[]): T {
  return items[Math.floor(Math.random() * items.length)];
}

export function randomAgeBand(): AgeBand {
  return pick(AGE_BANDS);
}

export function randomSetup(specialties: string[]): CaseSetup {
  return {
    difficulty: pick(DIFFICULTIES),
    specialty: pick([...specialties, 'any']),
    gender: pick<GenderChoice>(['M', 'F', 'any']),
    ageBand: randomAgeBand(),
  };
}

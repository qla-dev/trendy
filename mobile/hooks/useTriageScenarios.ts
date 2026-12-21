import { useCallback } from 'react';
import { queryOptions, useQuery } from '@tanstack/react-query';
import { useLanguage } from '@/context/LanguageContext';
import { catalogText } from '@/i18n/catalogText';
import { apiRequest } from '@/lib/api';
import type { TriageScenario } from '@/types';

export const triageScenariosQuery = queryOptions({
  queryKey: ['triage-scenarios'],
  queryFn: ({ signal }) => apiRequest<TriageScenario[]>('/triage/scenarios', { signal }),
  staleTime: 30_000,
});

export function useTriageScenarios() {
  const { t } = useLanguage();
  const select = useCallback((scenarios: TriageScenario[]) => scenarios.map(scenario => ({
    ...scenario,
    complaintName: catalogText(t, 'triageNames', scenario.id, scenario.complaintName),
    description: catalogText(t, 'triageDescriptions', scenario.id, scenario.description),
    typicalCases: catalogText(t, 'triageCases', scenario.id, scenario.typicalCases),
    basicQuestions: scenario.basicQuestions.map(question => ({
      ...question, question: catalogText(t, 'triageQuestions', question.id, question.question),
    })),
    redFlags: scenario.redFlags.map(flag => ({
      ...flag,
      question: catalogText(t, 'triageFlagQuestions', flag.id, flag.question),
      warning: catalogText(t, 'triageFlagWarnings', flag.id, flag.warning),
    })),
  })), [t]);
  return useQuery({ ...triageScenariosQuery, select });
}

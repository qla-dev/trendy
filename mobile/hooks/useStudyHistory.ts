import { useCallback } from 'react';
import { useFocusEffect } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import { studyKindFromContext, type StudyKind } from '@/lib/handbookStudy';
import { Mark } from '@/services/mark';

export function useStudyHistory(kind?: StudyKind) {
  const query = useQuery({
    queryKey: ['study-history', kind ?? 'all'],
    queryFn: async ({ signal }) => {
      const threads = await Mark.conversations(kind, signal);
      return kind ? threads.filter(thread => studyKindFromContext(thread.context) === kind) : threads;
    },
  });
  const { refetch } = query;
  useFocusEffect(useCallback(() => { void refetch({ cancelRefetch: false }); }, [refetch]));
  return query;
}

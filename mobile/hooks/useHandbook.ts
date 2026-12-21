import { useCallback } from 'react';
import { useFocusEffect } from 'expo-router';
import { queryOptions, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '@/lib/api';
import { useLanguage } from '@/context/LanguageContext';
import { catalogText } from '@/i18n/catalogText';
import type { Topic } from '@/types';

export type HandbookField = { id: string; name: string; icon?: string | null };

const handbookQuery = queryOptions({
  queryKey: ['handbook'],
  queryFn: ({ signal }) => apiRequest<{ fields: HandbookField[]; topics: Topic[]; latestTopicIds?: string[] }>('/handbook', { signal }),
  staleTime: 30_000,
});

export function useHandbook() {
  const client = useQueryClient();
  const { t } = useLanguage();
  const select = useCallback((catalog: { fields: HandbookField[]; topics: Topic[]; latestTopicIds?: string[] }) => ({
    ...catalog,
    fields: catalog.fields.map(field => ({ ...field, name: catalogText(t, 'catalogFields', field.id, field.name) })),
    topics: catalog.topics.map(topic => ({
      ...topic,
      category: topic.fieldId ? catalogText(t, 'catalogFields', topic.fieldId, topic.category) : topic.category,
      title: catalogText(t, 'catalogTitles', topic.id, topic.title),
      subtitle: topic.subtitle ? catalogText(t, 'catalogSubtitles', topic.id, topic.subtitle) : topic.subtitle,
    })),
  }), [t]);
  useFocusEffect(useCallback(() => { void client.prefetchQuery(handbookQuery); }, [client]));
  return useQuery({ ...handbookQuery, select });
}

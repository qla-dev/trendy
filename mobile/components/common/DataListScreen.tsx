import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useQuery } from '@tanstack/react-query';
import { useTheme } from '@/theme/ThemeProvider';
import { AppCard } from '@/components/common/AppCard';
import { SectionHeader } from '@/components/common/SectionHeader';
import type { DataFeed, DataItem } from '@/services/enalog';

/**
 * The shared skeleton for the read-only data tabs (narudžbe / AI skenovi / nalozi), modelled on
 * ABC Doctors' list screens: a title, a row of stat tiles, then a list of cards — no editing.
 * Each tab just hands it a title and a loader; everything else is here.
 */
export function DataListScreen({
  queryKey,
  title,
  subtitle,
  load,
}: {
  queryKey: string;
  title: string;
  subtitle?: string;
  load: (signal?: AbortSignal) => Promise<DataFeed>;
}) {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();

  const { data, error, isLoading, isRefetching, refetch } = useQuery({
    queryKey: [queryKey],
    queryFn: ({ signal }) => load(signal),
  });

  const statusColor = (status?: string): string => {
    const s = (status ?? '').toLowerCase();
    if (['completed', 'done', 'transferred', 'success'].some(k => s.includes(k))) return colors.green;
    if (['failed', 'error', 'greš'].some(k => s.includes(k))) return colors.red;
    if (['processing', 'pending', 'queue', 'obrad'].some(k => s.includes(k))) return colors.orange;
    return colors.muted;
  };

  const styles = StyleSheet.create({
    screen: { flex: 1, backgroundColor: colors.background },
    content: { padding: 16, paddingBottom: 40, gap: 14 },
    h1: { color: colors.text, fontSize: 30, fontWeight: '700' },
    sub: { color: colors.muted, fontSize: 14, marginTop: 2 },
    statsRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
    statTile: { flexGrow: 1, flexBasis: '30%', backgroundColor: colors.card, borderRadius: 16, padding: 14 },
    statValue: { color: colors.text, fontSize: 22, fontWeight: '800' },
    statLabel: { color: colors.muted, fontSize: 11.5, marginTop: 2, textTransform: 'uppercase', letterSpacing: 0.4 },
    rowTitle: { color: colors.text, fontSize: 15, fontWeight: '700' },
    rowSub: { color: colors.muted, fontSize: 12.5, marginTop: 2 },
    rowRight: { alignItems: 'flex-end', gap: 4 },
    badge: { fontSize: 11, fontWeight: '700', paddingHorizontal: 8, paddingVertical: 3, borderRadius: 999, overflow: 'hidden' },
    meta: { color: colors.muted, fontSize: 12 },
    note: { color: colors.muted, fontSize: 14, textAlign: 'center', paddingVertical: 24 },
    err: { color: colors.red, fontSize: 14 },
  });

  const items: DataItem[] = data?.items ?? [];

  const money = (v?: number | null, currency?: string) =>
    v === null || v === undefined ? null : `${v.toLocaleString('bs-BA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${currency ? ' ' + currency : ''}`;

  return (
    <ScrollView
      style={styles.screen}
      contentContainerStyle={[styles.content, { paddingTop: insets.top + 12 }]}
      refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.blue} />}
    >
      <View>
        <Text style={styles.h1}>{title}</Text>
        {subtitle ? <Text style={styles.sub}>{subtitle}</Text> : null}
      </View>

      {data?.stats?.length ? (
        <View style={styles.statsRow}>
          {data.stats.map((s, i) => (
            <View key={i} style={styles.statTile}>
              <Text style={styles.statValue} numberOfLines={1}>{s.value}</Text>
              <Text style={styles.statLabel} numberOfLines={1}>{s.label}</Text>
            </View>
          ))}
        </View>
      ) : null}

      {error ? <Text style={styles.err}>{(error as Error).message}</Text> : null}
      {isLoading ? <ActivityIndicator color={colors.blue} style={{ marginTop: 20 }} /> : null}

      {!isLoading && !error ? (
        <>
          <SectionHeader title="Lista" />
          {items.length === 0 ? (
            <Text style={styles.note}>Nema podataka za prikaz.</Text>
          ) : (
            items.map(item => {
              const value = money(item.value, item.currency);
              return (
                <AppCard key={String(item.id)}>
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
                    <View style={{ flex: 1 }}>
                      <Text style={styles.rowTitle} numberOfLines={1}>{item.title}</Text>
                      {item.subtitle ? <Text style={styles.rowSub} numberOfLines={2}>{item.subtitle}</Text> : null}
                      {item.error ? <Text style={[styles.rowSub, { color: colors.red }]} numberOfLines={2}>{item.error}</Text> : null}
                    </View>
                    <View style={styles.rowRight}>
                      {item.status ? (
                        <Text style={[styles.badge, { color: statusColor(item.status), backgroundColor: statusColor(item.status) + '22' }]} numberOfLines={1}>
                          {item.status}
                        </Text>
                      ) : null}
                      {value ? <Text style={styles.meta}>{value}</Text> : null}
                      {item.item_count ? <Text style={styles.meta}>{item.item_count} poz.</Text> : null}
                      {item.tokens ? <Text style={styles.meta}>{item.tokens} tok.</Text> : null}
                      {item.created_at ? <Text style={styles.meta}>{String(item.created_at).slice(0, 10)}</Text> : null}
                    </View>
                  </View>
                </AppCard>
              );
            })
          )}
        </>
      ) : null}
    </ScrollView>
  );
}

import { useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator, Keyboard, Platform, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View,
  type ScrollViewInstance,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useQuery } from '@tanstack/react-query';
import {
  ArrowRightLeft, CircleCheck, CircleAlert, ClipboardList, Clock3, FileText, ListFilter,
  ScanLine, Search, ShoppingCart, type LucideIcon,
} from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { AppHeader } from '@/components/common/AppHeader';
import { CatalogSearchField } from '@/components/common/CatalogSearchField';
import { CategoryPills } from '@/components/common/CategoryPills';
import { EmptyState } from '@/components/common/EmptyState';
import { List } from '@/components/common/List';
import { SectionHeader } from '@/components/common/SectionHeader';
import { useTabScrollPadding } from '@/components/common/TabHeader';
import { matchesCatalogSearch } from '@/lib/catalogSearch';
import { categories, categoryFor, otherCategory, searchFields, type ListKind } from '@/lib/dataList';
import type { DataFeed } from '@/services/enalog';
import { DataListRow } from './DataListRow';

const screens = {
  orders: { all: 'Sve', placeholder: 'Pretraži narudžbe', icon: ShoppingCart },
  workOrders: { all: 'Svi', placeholder: 'Pretraži radne naloge', icon: ClipboardList },
  scans: { all: 'Svi', placeholder: 'Pretraži AI skenove', icon: ScanLine },
};
const categoryIcons: Record<string, LucideIcon> = {
  open: Clock3, processing: Clock3, done: CircleCheck, transferred: ArrowRightLeft,
  failed: CircleAlert, '6000': ClipboardList, '6001': FileText, other: ListFilter,
};

export function DataListScreen({ queryKey, title, kind, load }: {
  queryKey: string;
  title: string;
  kind: ListKind;
  load: (signal?: AbortSignal) => Promise<DataFeed>;
}) {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const bottomPad = useTabScrollPadding();
  const screen = screens[kind];
  const scroll = useRef<ScrollViewInstance>(null);
  const [query, setQuery] = useState('');
  const [selected, setSelected] = useState<string>();
  const { data, error, isLoading, isRefetching, refetch } = useQuery({
    queryKey: [queryKey],
    queryFn: ({ signal }) => load(signal),
  });

  const rows = useMemo(() => (data?.items ?? []).map(item => ({
    item, category: categoryFor(kind, item.status),
  })), [data, kind]);
  const filters = [...categories[kind], otherCategory].filter(category =>
    rows.some(row => row.category.id === category.id)
  );
  const active = filters.find(category => category.id === selected);
  const needle = query.trim();
  const results = rows.filter(({ item, category }) =>
    (!active || active.id === category.id) && (!needle || matchesCatalogSearch(needle, ...searchFields(item, category)))
  );
  const filtered = !!(needle || active);
  useEffect(() => { scroll.current?.scrollTo({ y: 0, animated: false }); }, [query, active?.id]);

  return (
    <View style={[styles.screen, { backgroundColor: colors.background }]}>
      <AppHeader title={title} onRefresh={() => void refetch()} />
      <CatalogSearchField rounded value={query} onChangeText={setQuery} placeholder={screen.placeholder} />
      {filters.length > 0 && (
        <CategoryPills
          items={filters} value={active?.id} allLabel={screen.all} onChange={setSelected}
          renderIcon={(category, color) => {
            const Icon = categoryIcons[category.id];
            return <Icon size={15} color={color} />;
          }}
        />
      )}
      <ScrollView
        ref={scroll}
        style={styles.screen}
        contentInsetAdjustmentBehavior="never"
        contentContainerStyle={[styles.content, { paddingBottom: Math.max(bottomPad, insets.bottom + 16) }]}
        keyboardDismissMode={Platform.OS === 'ios' ? 'interactive' : 'on-drag'}
        keyboardShouldPersistTaps="handled"
        automaticallyAdjustKeyboardInsets
        showsVerticalScrollIndicator={false}
        refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.blue} />}
      >
        {error && (
          <View style={styles.error}>
            <Text accessibilityRole="alert" style={{ color: colors.red }}>{error.message}</Text>
            <Pressable accessibilityRole="button" hitSlop={8} onPress={() => void refetch()}>
              <Text style={[styles.action, { color: colors.text }]}>Pokušaj ponovo</Text>
            </Pressable>
          </View>
        )}
        {isLoading && <ActivityIndicator color={colors.blue} style={styles.loading} />}
        {data && (
          <>
            <SectionHeader compact title={active?.name ?? (needle ? 'Rezultati pretrage' : title)}
              action={<Text accessibilityLiveRegion="polite" style={[styles.count, { color: colors.secondaryText }]}>
                {filtered ? `${results.length} / ${rows.length}` : rows.length}
              </Text>} />
            {results.length ? (
              <List>
                {results.map(({ item, category }, index) => (
                  <DataListRow key={item.id} item={item} category={category} icon={screen.icon} last={index === results.length - 1} />
                ))}
              </List>
            ) : (
              <View style={styles.empty}>
                <EmptyState
                  icon={<Search size={29} color={colors.muted} />}
                  title={filtered ? 'Nema rezultata' : 'Nema podataka za prikaz'}
                  body={filtered ? 'Pokušaj s drugim pojmom ili promijeni kategoriju.' : undefined}
                />
                {filtered && (
                  <Pressable accessibilityRole="button" hitSlop={10}
                    onPress={() => { setQuery(''); setSelected(undefined); Keyboard.dismiss(); }}>
                    <Text style={[styles.action, { color: colors.text }]}>Prikaži sve</Text>
                  </Pressable>
                )}
              </View>
            )}
            {!filtered && data.stats.length > 0 && (
              <>
                <SectionHeader compact title="Sažetak" />
                <List style={styles.summary}>
                  {data.stats.map(stat => (
                    <View key={stat.label} style={styles.stat}>
                      <Text style={[styles.label, { color: colors.secondaryText }]}>{stat.label}</Text>
                      <Text style={[styles.value, { color: colors.text }]}>{stat.value}</Text>
                    </View>
                  ))}
                </List>
              </>
            )}
          </>
        )}
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  content: { paddingHorizontal: 16, paddingTop: 4, gap: 14 },
  count: { fontSize: 12, fontWeight: '600', marginRight: 5, fontVariant: ['tabular-nums'] },
  empty: { alignItems: 'center' },
  loading: { marginTop: 32 },
  action: { fontSize: 14, fontWeight: '700' },
  error: { padding: 16, alignItems: 'center', gap: 12 },
  summary: { padding: 16, gap: 10 },
  stat: { flexDirection: 'row', justifyContent: 'space-between', gap: 12 },
  label: { fontSize: 13, flexShrink: 1 },
  value: { fontSize: 13, fontWeight: '700', fontVariant: ['tabular-nums'] },
});

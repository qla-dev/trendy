import { useContext, useEffect, useMemo, useRef, useState } from 'react';
import { HeaderHeightContext } from 'expo-router/build/react-navigation/elements/Header/HeaderHeightContext';
import { useNativeIOSHeadersActive } from '@/lib/nativeTabBarPreference';
import {
  FlatList, Keyboard, Platform, Pressable, RefreshControl, StyleSheet, Text, View,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useInfiniteQuery, useQueryClient, type InfiniteData } from '@tanstack/react-query';
import {
  ArrowRightLeft, CircleCheck, CircleAlert, ClipboardList, Clock3, ChevronDown, ListFilter, Building2,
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
import { categoryFor, feedFilter, feedSummary, mergeFeedItems, searchFields, statusFilters, supplierFor, type ListKind } from '@/lib/dataList';
import type { DataFeed, DataItem } from '@/services/enalog';
import { ListSkeleton } from './LoadingSkeleton';
import { SupplierSheet } from './SupplierSheet';
import { DataListRow } from './DataListRow';

const screens = {
  orders: { all: 'Sve', placeholder: 'Pretraži narudžbe', icon: ShoppingCart },
  workOrders: { all: 'Svi', placeholder: 'Pretraži radne naloge', icon: ClipboardList },
  scans: { all: 'Svi', placeholder: 'Pretraži AI skenove', icon: ScanLine },
};
const categoryIcons: Record<string, LucideIcon> = {
  open: Clock3, processing: Clock3, done: CircleCheck, transferred: ArrowRightLeft,
  failed: CircleAlert, issued: ClipboardList, working: Clock3, partial: CircleCheck, other: ListFilter,
};

type LoadFeed = (signal?: AbortSignal, filter?: string, cursor?: string, search?: string) => Promise<DataFeed>;

function useFeed(key: string, load: LoadFeed, filter?: string, search = '', enabled = true) {
  const client = useQueryClient();
  const queryKey = [key, filter, search];
  const query = useInfiniteQuery({
    queryKey,
    enabled,
    initialPageParam: undefined as string | undefined,
    queryFn: ({ signal, pageParam }) => load(signal, filter, pageParam, search),
    getNextPageParam: (page, _pages, current) => page.next_cursor !== current ? page.next_cursor : undefined,
  });
  const refresh = () => {
    // A pull refresh starts a new traversal, even after a long session.
    client.setQueryData<InfiniteData<DataFeed>>(queryKey, old => old && ({
      pages: old.pages.slice(0, 1), pageParams: old.pageParams.slice(0, 1),
    }));
    void query.refetch();
  };
  return { ...query, refresh };
}

export function DataListScreen({ queryKey, title, kind, load }: {
  queryKey: string;
  title: string;
  kind: ListKind;
  load: LoadFeed;
}) {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const bottomPad = useTabScrollPadding();
  const nativeHeader = useNativeIOSHeadersActive();
  const headerHeight = useContext(HeaderHeightContext) ?? 0;
  const [filtersHeight, setFiltersHeight] = useState(0);
  const offset = nativeHeader ? headerHeight + filtersHeight : 0;
  const screen = screens[kind];
  const scroll = useRef<FlatList<DataItem>>(null);
  const [query, setQuery] = useState('');
  const [selected, setSelected] = useState<string>();
  const [supplierMenu, setSupplierMenu] = useState(false);
  const [search, setSearch] = useState('');
  const needle = query.trim();
  useEffect(() => {
    if (!needle) { setSearch(''); return; }
    const timer = setTimeout(() => setSearch(needle), 300);
    return () => clearTimeout(timer);
  }, [needle]);

  const all = useFeed(queryKey, load);
  const options = all.data?.pages[0];
  const filter = feedFilter(kind, selected, options?.statuses);
  const filtered = !!(filter || search);
  const subset = useFeed(queryKey, load, filter, search, filtered);
  const { data, error, isLoading, isRefetching, refresh, fetchNextPage, hasNextPage,
    isFetching, isFetchingNextPage, isFetchNextPageError } = filtered ? subset : all;
  const rows = useMemo(() => mergeFeedItems(data?.pages ?? []), [data]);
  const stats = useMemo(() => !filtered && data && !hasNextPage
    ? feedSummary(kind, data.pages, rows) : [], [data, filtered, hasNextPage, kind, rows]);

  const suppliers = options?.suppliers ?? [...new Set(options?.items.map(supplierFor).filter(Boolean))];
  const recent = [...new Set(options?.items.map(supplierFor).filter(Boolean))].slice(0, 6);
  if (kind === 'orders' && selected && !recent.includes(selected)) recent.unshift(selected);
  const filters = kind === 'orders'
    ? [{ id: 'menu', name: 'Dobavljači' }, ...recent.map(name => ({ id: 'supplier:' + name, name }))]
    : statusFilters(kind, options?.statuses ?? options?.items.map(item => item.status) ?? []);
  const active = filters.find(f => f.id === (kind === 'orders' && selected ? 'supplier:' + selected : selected));
  const chooseFilter = (id?: string) => {
    Keyboard.dismiss();
    if (kind === 'orders' && id === 'menu') {
      setSupplierMenu(true);
      return;
    }
    setSelected(kind === 'orders' ? id?.slice('supplier:'.length) : id);
  };
  // The preview and older API responses have no cursor and still need local filtering.
  const results = useMemo(() => {
    if (data?.pages[0]?.next_cursor !== undefined) return rows;
    return rows.filter(item => {
      const category = categoryFor(kind, item.status);
      return (!selected || (kind === 'orders' ? supplierFor(item) === selected : selected === category.id))
        && (!search || matchesCatalogSearch(search, ...searchFields(item, category)));
    });
  }, [data, rows, selected, search, kind]);
  useEffect(() => { scroll.current?.scrollToOffset({ offset: 0, animated: false }); }, [search, selected]);
  const loadMore = () => {
    if (hasNextPage && !isFetching && needle === search) void fetchNextPage({ cancelRefetch: false });
  };

  return (
    <View style={[styles.screen, { backgroundColor: colors.background }]}>
      <AppHeader title={title} onRefresh={refresh} />
      <View pointerEvents="box-none" onLayout={event => setFiltersHeight(event.nativeEvent.layout.height)}
        style={nativeHeader ? [styles.floatingFilters, { top: headerHeight }] : undefined}>
        <CatalogSearchField rounded value={query} onChangeText={setQuery} placeholder={screen.placeholder} />
        <CategoryPills
          items={filters} value={active?.id} allLabel={screen.all} onChange={chooseFilter}
          renderIcon={(category, color) => {
            const Icon = kind === 'orders'
              ? (category.id === 'menu' ? ChevronDown : Building2)
              : categoryIcons[category.id] ?? ListFilter;
            return <Icon size={15} color={color} />;
          }}
        />
      </View>
      <FlatList
        ref={scroll}
        style={styles.screen}
        data={results}
        keyExtractor={item => String(item.id)}
        contentInsetAdjustmentBehavior="never"
        contentContainerStyle={{ paddingHorizontal: 16, paddingTop: 4 + offset, paddingBottom: Math.max(bottomPad, insets.bottom + 16) }}
        keyboardDismissMode={Platform.OS === 'ios' ? 'interactive' : 'on-drag'}
        keyboardShouldPersistTaps="handled"
        automaticallyAdjustKeyboardInsets
        showsVerticalScrollIndicator={false}
        refreshControl={<RefreshControl progressViewOffset={offset} refreshing={isRefetching} onRefresh={refresh}
          tintColor="transparent" colors={['transparent']} progressBackgroundColor="transparent" />}
        onEndReachedThreshold={0.7}
        onEndReached={isFetchNextPageError ? undefined : loadMore}
        renderItem={({ item, index }) => (
          <View style={[styles.row, { backgroundColor: colors.card }, index === 0 && styles.first,
            index === results.length - 1 && styles.last]}>
            <DataListRow item={item} category={categoryFor(kind, item.status)} icon={screen.icon} last={index === results.length - 1} />
          </View>
        )}
        ListHeaderComponent={isRefetching ? <ListSkeleton count={1} /> : data ? (
          <View style={styles.heading}>
            <SectionHeader compact title={active?.name ?? (search ? 'Rezultati pretrage' : title)}
              action={<Text accessibilityLiveRegion="polite" style={[styles.count, { color: colors.secondaryText }]}>
                {results.length}{hasNextPage ? '+' : ''}
              </Text>} />
          </View>
        ) : undefined}
        ListEmptyComponent={isLoading || search !== needle ? (
          <ListSkeleton />
        ) : data && !error ? (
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
        ) : undefined}
        ListFooterComponent={
          <View style={styles.footer}>
            {isFetchingNextPage && <ListSkeleton count={2} />}
            {error && (
              <View style={styles.error}>
                <Text accessibilityRole="alert" style={{ color: colors.red }}>{error.message}</Text>
                <Pressable accessibilityRole="button" hitSlop={8} onPress={isFetchNextPageError ? loadMore : refresh}>
                  <Text style={[styles.action, { color: colors.text }]}>Pokušaj ponovo</Text>
                </Pressable>
              </View>
            )}
            {stats.length > 0 && (
              <>
                <SectionHeader compact title="Sažetak" />
                <List style={styles.summary}>
                  {stats.map(stat => (
                    <View key={stat.label} style={styles.stat}>
                      <Text style={[styles.label, { color: colors.secondaryText }]}>{stat.label}</Text>
                      <Text style={[styles.value, { color: colors.text }]}>{stat.value}</Text>
                    </View>
                  ))}
                </List>
              </>
            )}
          </View>
        }
      />
      {supplierMenu && (
        <SupplierSheet suppliers={suppliers} selected={selected} onSelect={setSelected}
          onDismiss={() => setSupplierMenu(false)} />
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  floatingFilters: { position: 'absolute', left: 0, right: 0, zIndex: 10 },
  row: { overflow: 'hidden' },
  first: { borderTopLeftRadius: 18, borderTopRightRadius: 18 },
  last: { borderBottomLeftRadius: 18, borderBottomRightRadius: 18 },
  heading: { marginBottom: 14 },
  footer: { marginTop: 14, gap: 14 },
  count: { fontSize: 12, fontWeight: '600', marginRight: 5, fontVariant: ['tabular-nums'] },
  empty: { alignItems: 'center' },
  action: { fontSize: 14, fontWeight: '700' },
  error: { padding: 16, alignItems: 'center', gap: 12 },
  summary: { padding: 16, gap: 10 },
  stat: { flexDirection: 'row', justifyContent: 'space-between', gap: 12 },
  label: { fontSize: 13, flexShrink: 1 },
  value: { fontSize: 13, fontWeight: '700', fontVariant: ['tabular-nums'] },
});

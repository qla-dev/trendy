import { useContext, useEffect, useMemo, useRef, useState } from 'react';
import { HeaderHeightContext } from 'expo-router/build/react-navigation/elements/Header/HeaderHeightContext';
import { useNativeIOSHeadersActive } from '@/lib/nativeTabBarPreference';
import {
  ActivityIndicator, Keyboard, Platform, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View,
  type ScrollViewInstance,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useQuery } from '@tanstack/react-query';
import {
  ArrowRightLeft, CircleCheck, CircleAlert, ClipboardList, Clock3, Check, ChevronDown, ListFilter, Building2,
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
import { categoryFor, searchFields, statusFilters, supplierFor, workStatusFilter, type ListKind } from '@/lib/dataList';
import type { DataFeed } from '@/services/enalog';
import { CustomBottomSheet } from './Sheets';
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

export function DataListScreen({ queryKey, title, kind, load }: {
  queryKey: string;
  title: string;
  kind: ListKind;
  load: (signal?: AbortSignal, filter?: string) => Promise<DataFeed>;
}) {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const bottomPad = useTabScrollPadding();
  const nativeHeader = useNativeIOSHeadersActive();
  const headerHeight = useContext(HeaderHeightContext) ?? 0;
  const [filtersHeight, setFiltersHeight] = useState(0);
  const offset = nativeHeader ? headerHeight + filtersHeight : 0;
  const screen = screens[kind];
  const scroll = useRef<ScrollViewInstance>(null);
  const [query, setQuery] = useState('');
  const [selected, setSelected] = useState<string>();
  const [supplierMenu, setSupplierMenu] = useState(false);
  const [supplierQuery, setSupplierQuery] = useState('');
  const filter = kind === 'orders' ? selected : kind === 'workOrders' ? workStatusFilter(selected) : undefined;
  const all = useQuery({ queryKey: [queryKey], queryFn: ({ signal }) => load(signal) });
  const subset = useQuery({
    queryKey: [queryKey, filter],
    queryFn: ({ signal }) => load(signal, filter),
    enabled: !!filter,
  });
  const { data, error, isLoading, isRefetching, refetch } = filter ? subset : all;
  const options = all.data ?? data;
  const rows = useMemo(() => (data?.items ?? []).map(item => ({
    item, category: categoryFor(kind, item.status),
  })), [data, kind]);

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
      setSupplierQuery('');
      setSupplierMenu(true);
      return;
    }
    setSelected(kind === 'orders' ? id?.slice('supplier:'.length) : id);
  };
  const needle = query.trim();
  const results = rows.filter(({ item, category }) =>
    (!active || (kind === 'orders' ? supplierFor(item) === selected : active.id === category.id)) && (!needle || matchesCatalogSearch(needle, ...searchFields(item, category)))
  );
  const filtered = !!(needle || active);
  useEffect(() => { scroll.current?.scrollTo({ y: 0, animated: false }); }, [query, active?.id]);

  return (
    <View style={[styles.screen, { backgroundColor: colors.background }]}>
      <AppHeader title={title} onRefresh={() => void refetch()} />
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
      <ScrollView
        ref={scroll}
        style={styles.screen}
        contentInsetAdjustmentBehavior="never"
        contentContainerStyle={[styles.content, { paddingTop: 4 + offset, paddingBottom: Math.max(bottomPad, insets.bottom + 16) }]}
        keyboardDismissMode={Platform.OS === 'ios' ? 'interactive' : 'on-drag'}
        keyboardShouldPersistTaps="handled"
        automaticallyAdjustKeyboardInsets
        showsVerticalScrollIndicator={false}
        refreshControl={<RefreshControl progressViewOffset={offset} refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.blue} />}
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
      {kind === 'orders' && (
        <CustomBottomSheet open={supplierMenu} onClose={() => setSupplierMenu(false)}
          title="Dobavljači" scrollable snapPoints={['80%']}>
          <CatalogSearchField rounded value={supplierQuery} onChangeText={setSupplierQuery} placeholder="Pretraži dobavljače" />
          {[undefined, ...suppliers.filter(name => matchesCatalogSearch(supplierQuery, name))].map(name => (
            <Pressable key={name ? 'supplier:' + name : 'all'} accessibilityRole="button"
              accessibilityState={{ selected: selected === name }}
              onPress={() => { Keyboard.dismiss(); setSelected(name); setSupplierMenu(false); }}
              style={[styles.stat, { alignItems: 'center', minHeight: 48, borderBottomColor: colors.separator, borderBottomWidth: StyleSheet.hairlineWidth }]}>
              <Text style={[styles.label, { color: selected === name ? colors.blue : colors.text, flex: 1 }]}>{name ?? 'Sve'}</Text>
              {selected === name && <Check size={18} color={colors.blue} />}
            </Pressable>
          ))}
        </CustomBottomSheet>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  floatingFilters: { position: 'absolute', left: 0, right: 0, zIndex: 10 },
  content: { paddingHorizontal: 16, gap: 14 },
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

import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import * as Haptics from 'expo-haptics';
import type { LucideIcon } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { counts, formatAmount, listDate, type Category } from '@/lib/dataList';
import type { DataItem } from '@/services/enalog';

const tones = {
  neutral: ['#606065', '#C7C7CC'],
  green: ['#19723A', '#62DC7B'],
  orange: ['#985300', '#FFD36A'],
  red: ['#B52A24', '#FF807A'],
  blue: ['#1563A3', '#75BDFF'],
  indigo: ['#5751A9', '#B1ADFF'],
} as const;

export function DataListRow({ item, category, icon: Icon, last }: {
  item: DataItem;
  category: Category;
  icon: LucideIcon;
  last: boolean;
}) {
  const { colors, resolvedMode } = useTheme();
  const [expanded, setExpanded] = useState(false);
  const dark = resolvedMode === 'dark';
  const tint = tones[category.tone][dark ? 1 : 0];
  const badge = category.badge || item.status;
  const amount = formatAmount(item.value, item.currency);
  const meta = [
    listDate(item.created_at),
    item.item_count != null && `${item.item_count} poz.`,
    item.pages != null && `${item.pages} str.`,
    item.tokens != null && `${counts.format(item.tokens)} tok.`,
  ].filter(Boolean).join(' · ');
  const details = [
    item.receiver && item.receiver !== item.subtitle && `Primalac: ${item.receiver}`,
    item.for_pay != null && `Za uplatu: ${formatAmount(item.for_pay, item.currency)}`,
    item.order_view && `Narudžba: ${item.order_view}`,
    item.origin && `Izvor: ${item.origin}`,
    item.completed_at && `Završeno: ${listDate(item.completed_at)}`,
  ].filter(Boolean);
  const canExpand = !!(details.length || item.error);
  const lines = canExpand && !expanded ? 1 : undefined;

  return (
    <>
      <Pressable
        disabled={!canExpand}
        accessibilityRole={canExpand ? 'button' : undefined}
        accessibilityState={canExpand ? { expanded } : undefined}
        onPress={() => { void Haptics.selectionAsync(); setExpanded(value => !value); }}
        style={({ pressed }) => [styles.item, pressed && styles.pressed]}
      >
        <View style={styles.row}>
          <View style={[styles.icon, { backgroundColor: colors.input }]}>
            <Icon size={19} color={colors.blue} />
          </View>
          <View style={styles.copy}>
            <Text style={[styles.title, { color: colors.text }]} numberOfLines={lines}>{item.title}</Text>
            {!!item.subtitle && (
              <Text style={[styles.subtitle, { color: colors.secondaryText }]} numberOfLines={lines}>
                {item.subtitle}
              </Text>
            )}
            {!!meta && <Text style={[styles.meta, { color: colors.secondaryText }]}>{meta}</Text>}
          </View>
          {!!(amount || badge) && (
            <View style={styles.trailing}>
              {!!badge && (
                <View style={[styles.pill, { backgroundColor: tint + (dark ? '24' : '16') }]}>
                  <Text style={[styles.badge, { color: tint }]} numberOfLines={1}>{badge}</Text>
                </View>
              )}
              {!!amount && (
                <Text style={[styles.amount, { color: colors.text }]} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8}>
                  {amount}
                </Text>
              )}
            </View>
          )}
        </View>
        {!!item.error && <Text style={[styles.detail, { color: colors.red }]} numberOfLines={expanded ? undefined : 2}>{item.error}</Text>}
        {expanded && details.length > 0 && <Text style={[styles.detail, { color: colors.secondaryText }]}>{details.join('\n')}</Text>}
      </Pressable>
      {!last && <View style={[styles.divider, { backgroundColor: colors.separator }]} />}
    </>
  );
}

const styles = StyleSheet.create({
  item: { paddingVertical: 12, paddingHorizontal: 13 },
  pressed: { opacity: 0.65 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  icon: { width: 38, height: 38, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  copy: { flex: 1, minWidth: 0, gap: 3 },
  title: { fontSize: 15, lineHeight: 18, fontWeight: '700', letterSpacing: -0.2 },
  subtitle: { fontSize: 12, lineHeight: 15, fontWeight: '500' },
  meta: { fontSize: 11, lineHeight: 14 },
  trailing: { alignItems: 'flex-end', maxWidth: '37%', gap: 6 },
  pill: { borderRadius: 14, paddingHorizontal: 9, paddingVertical: 5, maxWidth: '100%' },
  badge: { fontSize: 11, fontWeight: '700' },
  amount: { fontSize: 12, fontWeight: '700', fontVariant: ['tabular-nums'] },
  detail: { fontSize: 12, lineHeight: 18, marginLeft: 48, marginTop: 5 },
  divider: { height: StyleSheet.hairlineWidth, marginLeft: 61 },
});

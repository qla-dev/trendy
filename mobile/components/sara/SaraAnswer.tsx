import { memo, useEffect, useMemo, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import * as Clipboard from 'expo-clipboard';
import { Check, ChevronDown, ChevronUp, Copy, Table2 } from 'lucide-react-native';
import { markReplyTypography } from '@/components/mark/MarkThinking';
import { TypingText } from '@/components/common/TypingText';
import { useTheme } from '@/theme/ThemeProvider';
import { saraAnswerBlocks, type SaraTable } from '@/lib/saraTables';

const previewRows = 6;

function AnswerTable({ table }: { table: SaraTable }) {
  const { colors } = useTheme();
  const [expanded, setExpanded] = useState(false);
  const [copied, setCopied] = useState(false);
  const [width, setWidth] = useState(0);
  const { columns, rows, align } = table;
  const widths = useMemo(() => {
    const sizes = columns.map((label, index) => {
      const chars = rows.reduce((max, row) => Math.max(row[index].length, max), label.length);
      return Math.min(238, Math.max(86, chars * 8 + 26));
    });
    const extra = Math.max(0, width - sizes.reduce((a, b) => a + b, 0)) / sizes.length;
    return sizes.map(size => size + extra);
  }, [columns, rows, width]);
  const copy = async () => {
    try {
      const text = [columns, ...rows].map(row => row.map(v => v.replace(/[\n\t]/g, ' ')).join('\t')).join('\n');
      if (!await Clipboard.setStringAsync(text)) throw new Error();
      setCopied(true);
    } catch {
      Alert.alert('Kopiranje nije uspjelo', 'Provjeri dozvolu za kopiranje.');
    }
  };
  const Toggle = expanded ? ChevronUp : ChevronDown;
  const renderRow = (row: string[], index: number) => (
    <View key={index} style={[styles.row, { borderColor: colors.separator, backgroundColor: index < 0 ? colors.input : colors.card }]}>
      {row.map((value, col) => (
        <Text key={col} selectable accessibilityRole={index < 0 ? 'header' : undefined}
          style={[styles.cell, { color: colors.text, width: widths[col], textAlign: align[col],
            fontWeight: index < 0 ? '700' : '400' }]}>{value}</Text>
      ))}
    </View>
  );
  return (
    <View style={[styles.table, { backgroundColor: colors.card, borderColor: colors.separator }]}>
      <View style={styles.toolbar}>
        <Table2 size={17} color={colors.secondaryText} />
        <Text style={[styles.label, { color: colors.text, flex: 1 }]}>Tabela · {rows.length} {rows.length === 1 ? 'red' : 'redova'}</Text>
        <Pressable accessibilityRole="button" accessibilityLabel="Kopiraj tabelu" style={styles.action} onPress={copy}>
          {copied ? <Check size={16} color={colors.green} /> : <Copy size={16} color={colors.blue} />}
          <Text style={{ color: colors.blue }}>{copied ? 'Kopirano' : 'Kopiraj'}</Text>
        </Pressable>
      </View>
      <ScrollView horizontal nestedScrollEnabled directionalLockEnabled accessibilityLabel="Tabela u odgovoru"
        onLayout={event => setWidth(event.nativeEvent.layout.width)} keyboardShouldPersistTaps="handled">
        <View>
          {renderRow(columns, -1)}
          {(expanded ? rows : rows.slice(0, previewRows)).map(renderRow)}
        </View>
      </ScrollView>
      {rows.length > previewRows && (
        <Pressable accessibilityRole="button" accessibilityState={{ expanded }} style={styles.action}
          onPress={() => setExpanded(show => !show)}>
          <Text style={[styles.label, { color: colors.blue }]}>{expanded ? 'Prikaži manje' : 'Prikaži sve redove'}</Text>
          <Toggle size={17} color={colors.blue} />
        </Pressable>
      )}
    </View>
  );
}

export const SaraAnswer = memo(function SaraAnswer({ content, onTypingDone }: { content: string; onTypingDone?: () => void }) {
  const { colors } = useTheme();
  const blocks = useMemo(() => saraAnswerBlocks(content), [content]);
  // Parse first so tables appear as complete rows, never as partially typed Markdown.
  const [from, setFrom] = useState(0);
  const typing = onTypingDone ? blocks.findIndex((block, i) => i >= from && block.kind === 'text') : -1;
  useEffect(() => {
    if (typing === -1) onTypingDone?.();
  }, [typing, onTypingDone]);
  if (!blocks.length) return null;
  const visible = typing < 0 ? blocks : blocks.slice(0, typing + 1);
  return (
    <View style={{ gap: 12 }}>
      {visible.map((block, index) => block.kind === 'table'
        ? <AnswerTable key={index} table={block} />
        : index === typing
        ? <Pressable key={index} accessibilityRole="button" accessibilityHint="Prikaži cijeli odgovor" onPress={onTypingDone}>
            <TypingText text={block.content.replace(/\*\*([^*]+)\*\*/g, '$1')} startDelay={120}
              style={[markReplyTypography, { color: colors.text }]} onDone={() => setFrom(index + 1)} />
          </Pressable>
        : <Text key={index} selectable style={[markReplyTypography, { color: colors.text }]}>
            {block.content.split(/(\*\*[^*]+\*\*)/g).map((part, i) => i % 2
              ? <Text key={i} style={{ fontWeight: '700' }}>{part.slice(2, -2)}</Text> : part)}
          </Text>)}
    </View>
  );
});

const styles = StyleSheet.create({
  table: { borderRadius: 16, overflow: 'hidden', borderWidth: StyleSheet.hairlineWidth },
  toolbar: { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, gap: 7 },
  label: { fontSize: 14, fontWeight: '600' },
  action: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, minHeight: 44 },
  row: { flexDirection: 'row', borderTopWidth: StyleSheet.hairlineWidth },
  cell: { fontSize: 15, lineHeight: 21, paddingVertical: 10, paddingHorizontal: 12, fontVariant: ['tabular-nums'] },
});

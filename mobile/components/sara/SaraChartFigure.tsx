import { useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import Svg, { Circle, Line, Path, Rect, Text as SvgText } from 'react-native-svg';
import { ChevronDown, ChevronUp } from 'lucide-react-native';
import { chartColors, chartLabel, chartLayout, chartNumber, type SaraChart } from '@/lib/saraCharts';
import { useTheme } from '@/theme/ThemeProvider';

function Ring({ chart, pick }: { chart: SaraChart; pick: (index: number) => void }) {
  const values = chart.series[0].values.map(value => value ?? 0);
  const total = values.reduce((sum, value) => sum + value, 0);
  const circumference = 2 * Math.PI * 68;
  let offset = 0;
  return (
    <Svg width={184} height={184} viewBox="0 0 184 184">
      {values.map((value, i) => {
        const length = circumference * value / total;
        const start = offset;
        offset += length;
        if (!length) return null;
        return (
          <Circle key={i} cx={92} cy={92} r={68} fill="none" stroke={chartColors[i]} strokeWidth={39}
            rotation={-90} origin="92, 92" strokeDasharray={[Math.max(0.1, length - 1.5), circumference]}
            strokeDashoffset={-start} onPress={() => pick(i)} />
        );
      })}
    </Svg>
  );
}

function Plot({ chart, available, pick }: { chart: SaraChart; available: number; pick: (index: number) => void }) {
  const { colors } = useTheme();
  const { min, max, series } = chartLayout(chart);
  const line = chart.type === 'line' || chart.type === 'area';
  const stacked = chart.type === 'stacked';
  const labels = chart.labels.map(chartLabel);
  const ticks = Array.from({ length: 5 }, (_, i) => min + (max - min) * i / 4);
  const left = Math.max(...ticks.map(t => chartNumber(t).length)) * 6.5 + 10;
  const labelWidth = Math.min(76, Math.max(...labels.map(label => label.length)) * 5.2 + 7);
  const step = Math.max(44, labelWidth, (available - left) / labels.length);
  const width = left + step * labels.length;
  const bar = step * 0.66 / (stacked ? 1 : series.length);
  const x = (index: number) => left + (index + 0.5) * step;
  const y = (value: number) => 12 + (max - value) * 158 / (max - min);

  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} nestedScrollEnabled>
      <Svg width={width} height={202}>
        {ticks.map((tick, index) => (
          <Line key={'grid' + index} x1={left} x2={width} y1={y(tick)} y2={y(tick)} stroke={colors.separator} />
        ))}
        {ticks.map((tick, index) => (
          <SvgText key={'tick' + index} textAnchor="end" x={left - 6} y={y(tick) + 4} fontSize={10} fill={colors.secondaryText}>
            {chartNumber(tick)}
          </SvgText>
        ))}
        {series.map((points, s) => {
          const color = chartColors[s];
          if (!line) return points.map((point, i) => point && point.from !== point.to && (
            <Rect key={s + '-' + i} x={x(i) - step * 0.33 + (stacked ? 0 : s * bar)}
              y={Math.min(y(point.to), y(point.from))} width={bar - 1} height={Math.abs(y(point.from) - y(point.to))}
              rx={stacked ? 0 : 3} fill={color} />
          ));
          return points.map((point, i) => {
            if (!point) return null;
            const previous = points[i - 1];
            const segment = previous ? 'M' + x(i - 1) + ' ' + y(previous.to) + ' L' + x(i) + ' ' + y(point.to) : '';
            return [
              segment && chart.type === 'area' ? <Path key={'area' + s + '-' + i}
                d={segment + ' L' + x(i) + ' ' + y(0) + ' L' + x(i - 1) + ' ' + y(0) + ' Z'} fill={color} fillOpacity={0.22} /> : null,
              segment ? <Path key={'line' + s + '-' + i} d={segment} stroke={color} strokeWidth={2} /> : null,
              <Circle key={'point' + s + '-' + i} cx={x(i)} cy={y(point.to)} r={3} fill={color} />,
            ];
          });
        })}
        {labels.map((label, i) => (
          <SvgText key={'x' + i} x={x(i)} y={190} fontSize={10} textAnchor="middle" fill={colors.secondaryText}>
            {label.length > 11 ? label.slice(0, 10) + '…' : label}
          </SvgText>
        ))}
        {labels.map((_, i) => (
          <Rect key={'pick' + i} x={left + i * step} y={0} width={step} height={202}
            fill="transparent" onPress={() => pick(i)} />
        ))}
      </Svg>
    </ScrollView>
  );
}

export function SaraChartFigure({ chart }: { chart: SaraChart }) {
  const { colors } = useTheme();
  const [expanded, setExpanded] = useState(false);
  const [selected, setSelected] = useState<number>();
  const [width, setWidth] = useState(0);
  const ring = chart.type === 'doughnut';
  const legend = ring ? chart.labels.map(chartLabel) : chart.series.map(s => s.name);
  const Toggle = expanded ? ChevronUp : ChevronDown;
  const pick = (i: number) => setSelected(current => current === i ? undefined : i);
  return (
    <View style={[styles.figure, { backgroundColor: colors.card }]}>
      <Text style={[styles.title, { color: colors.text }]}>{chart.title}</Text>
      {!!chart.unit && <Text style={{ color: colors.secondaryText, fontSize: 12 }}>{chart.unit}</Text>}
      <View style={styles.legend}>
        {legend.map((name, i) => (
          <View key={i} style={styles.key}>
            <View style={[styles.dot, { backgroundColor: chartColors[i] }]} />
            <Text style={{ color: colors.secondaryText, fontSize: 12, flexShrink: 1 }}>{name}</Text>
          </View>
        ))}
      </View>
      <View onLayout={e => setWidth(e.nativeEvent.layout.width)} accessibilityLabel={chart.title}
        style={ring ? { alignItems: 'center' } : undefined}>
        {ring ? <Ring chart={chart} pick={pick} /> : width > 0 && <Plot chart={chart} available={width} pick={pick} />}
      </View>
      {selected !== undefined && (
        <View style={[styles.point, { backgroundColor: colors.input }]}>
          <Text style={{ color: colors.text, fontWeight: '700' }}>{chartLabel(chart.labels[selected])}</Text>
          {chart.series.map((s, i) => (
            <Text key={i} style={{ color: colors.text }}>{s.name} · {chartNumber(s.values[selected])} {chart.unit}</Text>
          ))}
        </View>
      )}
      <Pressable accessibilityRole="button" accessibilityState={{ expanded }} onPress={() => setExpanded(value => !value)}
        style={[styles.toggle, { borderColor: colors.separator }]}>
        <Text style={{ color: colors.text, fontWeight: '600' }}>Podaci grafikona</Text>
        <Toggle size={16} color={colors.secondaryText} />
      </Pressable>
      {expanded && (
        <ScrollView horizontal nestedScrollEnabled>
          <View>
            {['Kategorija', ...chart.labels.map(chartLabel)].map((label, row) => (
              <View key={row} style={[styles.row, { borderColor: colors.separator }]}>
                <Text style={[styles.cell, { color: colors.text, fontWeight: '600' }]}>{label}</Text>
                {chart.series.map((s, i) => (
                  <Text key={i} style={[styles.cell, { textAlign: 'right', color: colors.text, fontWeight: row ? '400' : '600' }]}>
                    {row ? chartNumber(s.values[row - 1]) : s.name}
                  </Text>
                ))}
              </View>
            ))}
          </View>
        </ScrollView>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  figure: { marginTop: 12, padding: 14, borderRadius: 18, gap: 8 },
  title: { fontSize: 16, fontWeight: '700' },
  legend: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  key: { flexDirection: 'row', alignItems: 'center', gap: 5, maxWidth: '100%' },
  dot: { height: 9, width: 9, borderRadius: 5 },
  toggle: { borderTopWidth: StyleSheet.hairlineWidth, paddingTop: 12, paddingBottom: 3, flexDirection: 'row', justifyContent: 'space-between' },
  row: { flexDirection: 'row', borderBottomWidth: StyleSheet.hairlineWidth },
  cell: { width: 124, paddingVertical: 8, paddingRight: 10, fontSize: 13, fontVariant: ['tabular-nums'] },
  point: { borderRadius: 10, padding: 9, gap: 4 },
});

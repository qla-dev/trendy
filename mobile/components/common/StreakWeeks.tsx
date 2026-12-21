import { useEffect, useRef, useState } from 'react';
import { FlatList, Pressable, StyleSheet, Text, View } from 'react-native';
import { Check, ChevronLeft, ChevronRight } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { useLanguage } from '@/context/LanguageContext';
import type { ChallengeStatus } from '@/hooks/useDailyChallenge';
import { learningDate } from '@/lib/learningProgress';
import { useTheme } from '@/theme/ThemeProvider';

const weekLength = 7;
const cardInset = 16;
export function StreakWeeks({ progress, today, initialDay = today, selectedDay, onSelectDay }: {
  progress?: ChallengeStatus['progress'];
  today: number;
  initialDay?: number;
  selectedDay: number;
  onSelectDay: (day: number) => void;
}) {
  const { t, language } = useLanguage();
  const { colors } = useTheme();
  const [width, setWidth] = useState(0);
  const pager = useRef<FlatList<number>>(null);

  const history = progress?.streak_days;
  const activeDays = new Set(history ?? progress?.week.filter(day => day.active).map(day => day.day));
  const oldestDay = history?.[0] ?? today;
  const initialWeek = Math.floor((today - initialDay) / weekLength);
  const firstWeek = Math.min(0, initialWeek);
  const lastWeek = Math.max(12, initialWeek, Math.floor((today - oldestDay) / weekLength));
  const initialIndex = initialWeek - firstWeek;
  const visibleIndex = useRef(initialIndex);
  useEffect(() => { visibleIndex.current = initialIndex; }, [width, initialIndex, firstWeek]);
  const weekdays = new Intl.DateTimeFormat(language, { weekday: 'short', timeZone: 'UTC' });
  const dates = new Intl.DateTimeFormat(language, { dateStyle: 'full', timeZone: 'UTC' });
  const range = new Intl.DateTimeFormat(language, { day: 'numeric', month: 'short', timeZone: 'UTC' });
  const rangeWithYear = new Intl.DateTimeFormat(language, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
  const currentYear = learningDate(today).getUTCFullYear();

  function settle(index: number) {
    if (index < 0 || index > lastWeek - firstWeek || index === visibleIndex.current) return;
    visibleIndex.current = index;
    void Haptics.selectionAsync();
  }

  function weekButton(older: boolean, week: number) {
    const index = older ? week + 1 : week - 1;
    const disabled = index < firstWeek || index > lastWeek;
    const Icon = older ? ChevronLeft : ChevronRight;
    return (
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={t(older ? 'learning.previousWeek' : 'learning.nextWeek')}
        disabled={disabled}
        accessibilityState={{ disabled }}
        onPress={() => {
          const pageIndex = index - firstWeek;
          settle(pageIndex);
          pager.current?.scrollToIndex({ index: pageIndex });
        }}
        style={styles.arrow}
        hitSlop={6}
      >
        <Icon size={17} color={disabled ? colors.separator : colors.text} />
      </Pressable>
    );
  }

  return (
    <View style={styles.calendar} onLayout={event => setWidth(event.nativeEvent.layout.width)}>
      {width > 0 ? (
        <FlatList
          key={`${width}-${initialIndex}-${firstWeek}`}
          ref={pager}
          data={Array.from({ length: lastWeek - firstWeek + 1 }, (_, index) => firstWeek + index)}
          keyExtractor={week => String(week)}
          getItemLayout={(_, index) => ({ length: width, offset: width * index, index })}
          initialScrollIndex={initialIndex || undefined}
          horizontal
          inverted
          nestedScrollEnabled
          directionalLockEnabled
          pagingEnabled
          disableIntervalMomentum
          showsHorizontalScrollIndicator={false}
          contentInsetAdjustmentBehavior="never"
          automaticallyAdjustContentInsets={false}
          onMomentumScrollEnd={event => settle(Math.round(event.nativeEvent.contentOffset.x / width))}
          renderItem={({ item: week }) => {
            const end = today - week * weekLength;
            const start = end - weekLength + 1;
            const startDate = learningDate(start);
            const endDate = learningDate(end);
            const formatter = startDate.getUTCFullYear() === currentYear ? range : rangeWithYear;
            return (
              <View style={[styles.page, { width }]}>
                <View style={styles.navigation}>
                  {weekButton(true, week)}
                  <Text style={[styles.range, { color: colors.text }]}>
                    {`${formatter.format(startDate)} – ${formatter.format(endDate)}`}
                  </Text>
                  {weekButton(false, week)}
                </View>
                <View style={styles.week}>
                  {Array.from({ length: weekLength }, (_, index) => {
                    const day = start + index;
                    const date = learningDate(day);
                    const active = activeDays.has(day);
                    const selected = day === selectedDay;
                    const known = history !== undefined || (progress !== undefined && week === 0);
                    const label = dates.format(date);
                    return (
                      <Pressable
                        key={day}
                        accessibilityRole="button"
                        accessibilityState={{ selected }}
                        accessibilityLabel={day > today ? label : `${label}, ${t(active ? 'learning.activeDay' : known ? 'learning.inactiveDay' : 'learning.dayUnavailable')}`}
                        onPress={() => {
                          void Haptics.selectionAsync();
                          onSelectDay(day);
                        }}
                        style={styles.day}
                      >
                        <Text numberOfLines={1} style={[styles.note, { color: (selected || day === today) ? colors.text : colors.muted }]}>{weekdays.format(date)}</Text>
                        <View style={[styles.dayMark, {
                          backgroundColor: active ? colors.orange + '22' : colors.input,
                          borderColor: selected ? colors.blue : day === today ? colors.orange : 'transparent',
                          borderWidth: selected ? 2 : 1,
                        }]}>
                          {active ? <Check size={15} color={colors.orange} /> : null}
                        </View>
                      </Pressable>
                    );
                  })}
                </View>
              </View>
            );
          }}
        />
      ) : null}
      <Text style={[styles.note, styles.best, { color: colors.muted }]}>{t('learning.bestStreak', { days: progress?.best_streak ?? '—' })}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  calendar: { gap: 8, marginHorizontal: -cardInset },
  page: { gap: 7, paddingHorizontal: cardInset },
  navigation: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 4 },
  arrow: { width: 30, height: 28, alignItems: 'center', justifyContent: 'center' },
  range: { flex: 1, textAlign: 'center', fontSize: 13, fontWeight: '600' },
  week: { flexDirection: 'row', gap: 3 },
  day: { flex: 1, alignItems: 'center', gap: 4 },
  dayMark: { width: 27, height: 27, borderRadius: 14, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  note: { fontSize: 11, fontWeight: '600' },
  best: { textAlign: 'center' },
});

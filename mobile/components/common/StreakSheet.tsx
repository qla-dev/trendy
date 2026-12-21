import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type PropsWithChildren } from 'react';
import { BackHandler, Platform, Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { BottomSheetBackdrop, BottomSheetModal, BottomSheetView, type BottomSheetBackdropProps } from '@gorhom/bottom-sheet';
import { router, useNavigationContainerRef } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { FullWindowOverlay } from 'react-native-screens';
import { Flame, X } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { useLanguage } from '@/context/LanguageContext';
import { dailyStatusQuery } from '@/hooks/useDailyChallenge';
import { firstDayOfWeekFor, getCalendarMonthNames, getCalendarWeekdayShortNames } from '@/lib/calendarLocale';
import { learningDay } from '@/lib/learningProgress';
import { useTheme } from '@/theme/ThemeProvider';
import { CalendarMonthGrid, cellWidthFor, MonthPager, monthsAround, WeekdayHeader } from './MonthPager';

const sheetContainer = Platform.OS === 'ios'
  ? ({ children }: PropsWithChildren) => <FullWindowOverlay>{children}</FullWindowOverlay>
  : undefined;
const OpenStreakSheet = createContext(() => {});
export const useStreakSheet = () => useContext(OpenStreakSheet);

export function StreakSheetProvider({ children }: PropsWithChildren) {
  const sheet = useRef<BottomSheetModal>(null);
  const navigation = useNavigationContainerRef();
  const selectedDay = useRef<string | null>(null);
  const { colors, resolvedMode } = useTheme();
  const insets = useSafeAreaInsets();
  const [open, setOpen] = useState(false);
  const present = useCallback(() => sheet.current?.present(), []);
  const dismiss = useCallback(() => sheet.current?.dismiss(), []);
  const selectDay = (day: string) => {
    if (selectedDay.current !== null) return;
    void Haptics.selectionAsync();
    selectedDay.current = day;
    dismiss();
  };
  const onDismiss = () => {
    setOpen(false);
    const day = selectedDay.current;
    selectedDay.current = null;
    if (!day) {
      void Haptics.selectionAsync();
      return;
    }

    const profile = { pathname: '/settings' as const, params: { streakDay: day, streakSelection: String(Date.now()) } };
    if (navigation.getRootState()?.routes.some(route => route.name === 'settings')) {
      router.dismissTo(profile);
    } else {
      router.push(profile);
    }
  };
  const backdrop = useCallback((props: BottomSheetBackdropProps) => (
    <BottomSheetBackdrop {...props} appearsOnIndex={0} disappearsOnIndex={-1} opacity={resolvedMode === 'dark' ? 0.7 : 0.5} pressBehavior="close" />
  ), [resolvedMode]);

  useEffect(() => {
    if (Platform.OS !== 'android' || !open) return;
    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      dismiss();
      return true;
    });
    return () => subscription.remove();
  }, [dismiss, open]);

  return (
    <OpenStreakSheet.Provider value={present}>
      {children}
      <BottomSheetModal
        ref={sheet}
        enableDynamicSizing
        enablePanDownToClose
        enableContentPanningGesture={Platform.OS !== 'android'}
        failOffsetX={[-12, 12]}
        detached={false}
        bottomInset={0}
        topInset={insets.top}
        backdropComponent={backdrop}
        containerComponent={sheetContainer}
        backgroundStyle={[styles.background, { backgroundColor: colors.card }]}
        handleIndicatorStyle={[styles.handle, { backgroundColor: colors.muted }]}
        onChange={index => setOpen(index >= 0)}
        onDismiss={onDismiss}
      >
        <StreakCalendar dismiss={dismiss} onSelectDay={selectDay} bottomPadding={16 + (Platform.OS === 'android' ? insets.bottom : 0)} />
      </BottomSheetModal>
    </OpenStreakSheet.Provider>
  );
}

const calendarDate = (day: number) => new Date(day * 86_400_000).toISOString().slice(0, 10);

function StreakCalendar({ dismiss, onSelectDay, bottomPadding }: { dismiss: () => void; onSelectDay: (day: string) => void; bottomPadding: number }) {
  const { t, language } = useLanguage();
  const { colors } = useTheme();
  const { width } = useWindowDimensions();
  const [index, setIndex] = useState(0);
  const daily = useQuery(dailyStatusQuery);
  const progress = daily.data?.progress;
  const week = progress?.week ?? [];
  const today = calendarDate(week.find(day => day.today)?.day ?? learningDay(new Date()));
  const active = progress?.streak_days ?? week.filter(day => day.active).map(day => day.day);
  const markedDates = new Set(active.map(calendarDate));
  const knownDates = new Set(week.map(day => calendarDate(day.day)));
  const oldest = active[0] === undefined ? today : calendarDate(active[0]);
  const [year, month] = today.split('-').map(Number);
  const [oldYear, oldMonth] = oldest.split('-').map(Number);
  const monthsBack = Math.max(12, (year - oldYear) * 12 + month - oldMonth);
  const months = useMemo(() => monthsAround(today, monthsBack), [today, monthsBack]);
  const visible = months[index] ?? months[0];
  const names = getCalendarMonthNames(language);
  const weekdays = getCalendarWeekdayShortNames(language);
  const firstDay = firstDayOfWeekFor(language);
  const cellWidth = cellWidthFor(width);
  const dateFormat = new Intl.DateTimeFormat(language, { dateStyle: 'full', timeZone: 'UTC' });

  return (
    <BottomSheetView style={{ paddingBottom: bottomPadding }}>
      <View style={styles.header}>
        <View style={styles.headerSide}>
          <Pressable accessibilityRole="button" accessibilityLabel={t('common.close')} onPress={dismiss} hitSlop={8}
            style={({ pressed }) => [styles.close, { backgroundColor: colors.input, opacity: pressed ? 0.6 : 1 }]}>
            <X size={20} color={colors.text} />
          </Pressable>
        </View>
        <Text accessibilityRole="header" numberOfLines={1} adjustsFontSizeToFit style={[styles.title, { color: colors.text }]}>
          {names[visible.month]} {visible.year}
        </Text>
        <View style={styles.headerSide}>
          <Pressable
            accessible
            accessibilityRole={daily.isError && !progress ? 'button' : 'text'}
            accessibilityLabel={progress ? t('home.streak', { count: progress.streak }) : t(daily.isError ? 'common.retry' : 'learning.streakTracker')}
            onPress={daily.isError && !progress ? () => void daily.refetch() : undefined}
            style={[styles.streakBadge, { backgroundColor: colors.input }]}
          >
            <Flame size={15} color={colors.orange} />
            <Text numberOfLines={1} adjustsFontSizeToFit style={[styles.streakCount, { color: colors.text }]}>
              {progress ? t('challenge.days', { count: progress.streak }) : '—'}
            </Text>
          </Pressable>
        </View>
      </View>
      <WeekdayHeader names={weekdays} firstDayOfWeek={firstDay} cellWidth={cellWidth} />
      <MonthPager
        months={months}
        width={width}
        onIndexChange={setIndex}
        renderMonth={({ item }) => (
          <CalendarMonthGrid
            {...item}
            today={today}
            firstDayOfWeek={firstDay}
            cellWidth={cellWidth}
            pageWidth={width}
            markedDates={markedDates}
            onSelect={onSelectDay}
            dimFuture
            dayLabel={date => {
              const state = markedDates.has(date) ? 'learning.activeDay'
                : progress?.streak_days || knownDates.has(date) ? 'learning.inactiveDay' : 'learning.dayUnavailable';
              const label = dateFormat.format(new Date(`${date}T00:00:00Z`));
              return date > today ? label : `${label}, ${t(state)}`;
            }}
          />
        )}
      />
    </BottomSheetView>
  );
}

const styles = StyleSheet.create({
  background: { borderTopLeftRadius: 44, borderTopRightRadius: 44 },
  handle: { width: 36, height: 5 },
  header: { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, paddingTop: 4, paddingBottom: 12 },
  headerSide: { width: 82, alignItems: 'flex-start' },
  title: { flex: 1, textAlign: 'center', fontSize: 18, fontWeight: '600', textTransform: 'capitalize' },
  close: { width: 44, height: 44, borderRadius: 22, alignItems: 'center', justifyContent: 'center' },
  streakBadge: { width: '100%', height: 44, borderRadius: 22, paddingHorizontal: 9, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 4 },
  streakCount: { flexShrink: 1, fontSize: 13, fontWeight: '700' },
});

import { CalendarDays } from 'lucide-react-native';
import { useStreakSheet } from '@/components/common/StreakSheet';
import type { TabHeaderAction } from '@/components/common/TabHeader';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import type { HeaderIconItem } from './useScreenHeader';

export function useStreakControl(): { native: HeaderIconItem; fallback: TabHeaderAction } {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const openStreak = useStreakSheet();
  const action = { accessibilityLabel: t('learning.streakTracker'), onPress: openStreak };
  return {
    native: {
      ...action,
      identifier: 'streak',
      sfSymbol: 'calendar',
    },
    fallback: { ...action, icon: <CalendarDays size={21} color={colors.blue} /> },
  };
}

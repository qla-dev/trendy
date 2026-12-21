import { router } from 'expo-router';
import { CircleUserRound, MessagesSquare } from 'lucide-react-native';
import type { TabHeaderAction } from '@/components/common/TabHeader';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import type { HeaderIconItem } from './useScreenHeader';

const controls = [
  { identifier: 'history', route: '/history', label: 'history.title', sfSymbol: 'bubble.left.and.bubble.right', Icon: MessagesSquare },
  { identifier: 'profile', route: '/settings', label: 'common.profile', sfSymbol: 'person.crop.circle', Icon: CircleUserRound },
] as const;

export function useHistoryProfileControls(): { native: HeaderIconItem[]; fallback: TabHeaderAction[] } {
  const { t } = useLanguage();
  const { colors } = useTheme();

  return {
    native: controls.map(({ identifier, route, label, sfSymbol }) => ({
      identifier,
      sfSymbol,
      accessibilityLabel: t(label),
      onPress: () => router.push(route),
    })),
    fallback: controls.map(({ route, label, Icon }) => ({
      icon: <Icon size={21} color={colors.blue} />,
      accessibilityLabel: t(label),
      onPress: () => router.push(route),
    })),
  };
}

import { router } from 'expo-router';
import { RotateCw, UserRound } from 'lucide-react-native';
import TabHeader from '@/components/common/TabHeader';
import { useTheme } from '@/theme/ThemeProvider';

/**
 * The overall app header every eNalog tab shares — modelled on ABC Doctors' TabHeader: the screen
 * name centered, circular action buttons either side. Kept identical across tabs so the chrome is
 * the same everywhere (what ABC does with its home/handbook/quiz headers).
 *
 * Right slot is the account button (name/e-mail + log out); left is an optional refresh for the
 * read-only data tabs.
 */
export function AppHeader({ title, onRefresh }: { title: string; onRefresh?: () => void }) {
  const { colors } = useTheme();

  return (
    <TabHeader
      title={title}
      left={onRefresh ? [{
        icon: <RotateCw size={20} color={colors.blue} />,
        accessibilityLabel: 'Osvježi',
        onPress: onRefresh,
      }] : undefined}
      right={[{
        icon: <UserRound size={21} color={colors.blue} />,
        accessibilityLabel: 'Račun',
        onPress: () => router.push('/profil'),
      }]}
    />
  );
}

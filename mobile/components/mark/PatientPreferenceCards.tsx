import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Calendar, Users } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { GlassPanel } from '@/components/common/GlassPanel';
import { useLanguage } from '@/context/LanguageContext';
import type { CaseSetup } from '@/lib/caseGenerator';
import { useTheme } from '@/theme/ThemeProvider';

export type PatientPreferences = Pick<CaseSetup, 'gender' | 'ageBand'>;
const GENDER_LABELS = { any: 'setup.anyGender', M: 'setup.male', F: 'setup.female' } as const;

export function PatientPreferenceCards({ setup, disabled, onEdit }: {
  setup: PatientPreferences;
  disabled?: boolean;
  onEdit: (field: keyof PatientPreferences) => void;
}) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const cards = [
    { field: 'gender', Icon: Users, tint: colors.blue, label: t('setup.gender'), value: t(GENDER_LABELS[setup.gender]) },
    { field: 'ageBand', Icon: Calendar, tint: colors.green, label: t('setup.age'), value: setup.ageBand === 'any' ? t('setup.anyAge') : setup.ageBand },
  ] as const;

  return (
    <View style={styles.row}>
      {cards.map(({ field, Icon, tint, label, value }) => (
        <GlassPanel key={field} interactive radius={16} style={styles.panel}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={`${label}, ${value}`}
            disabled={disabled}
            onPress={() => { void Haptics.selectionAsync(); onEdit(field); }}
            style={({ pressed }) => [styles.card, { opacity: pressed ? 0.65 : 1 }]}
          >
            <Icon size={20} color={tint} />
            <View style={styles.text}>
              <Text style={[styles.label, { color: colors.muted }]}>{label}</Text>
              <Text style={[styles.value, { color: colors.text }]}>{value}</Text>
            </View>
          </Pressable>
        </GlassPanel>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', gap: 8 },
  panel: { flex: 1, minWidth: 0 },
  card: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 58, paddingHorizontal: 12, paddingVertical: 9 },
  text: { flex: 1 },
  label: { fontSize: 12 },
  value: { fontSize: 16, fontWeight: '700' },
});

import { useEffect, useRef, useState } from 'react';
import { BackHandler, StyleSheet, Text, View } from 'react-native';
import { HeaderCircleButton } from '@/components/common/HeaderCircleButton';
import type BottomSheet from '@gorhom/bottom-sheet';
import { ClipboardList, HeartPulse, Microscope, Search, Stethoscope, Syringe, X } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { AppButton } from '@/components/common/AppButton';
import { ChoiceCards, type Choice } from '@/components/common/ChoiceCards';
import { CustomBottomSheet } from '@/components/common/Sheets';
import { catalogTextByValue } from '@/i18n/catalogText';
import { useLanguage } from '@/context/LanguageContext';
import type { PracticeScenario } from '@/services/practice';
import { useTheme } from '@/theme/ThemeProvider';

const ICONS = [ClipboardList, Stethoscope, Search, Microscope, HeartPulse, Syringe];
const TONES = ['indigo', 'cyan', 'orange', 'blue', 'red', 'green'] as const;
const CONTENT_SNAP_POINTS: string[] = [];

export function PracticeScenarioSheet({ scenarios, selectedIds, onSave, onClose }: {
  scenarios: PracticeScenario[];
  selectedIds: number[];
  onSave: (ids: number[]) => void;
  onClose: () => void;
}) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const { bottom } = useSafeAreaInsets();
  const sheet = useRef<BottomSheet>(null);
  const confirmed = useRef<number[] | null>(null);
  const [draft, setDraft] = useState(() => new Set(selectedIds));
  const options = scenarios.map<Choice<string>>((scenario, index) => {
    const Icon = ICONS[index % ICONS.length];
    return {
      value: String(scenario.id),
      label: catalogTextByValue(t, 'practiceScenarioNames', scenario.name),
      hint: catalogTextByValue(t, 'practiceWorkflowNames', scenario.workflow_name),
      tone: TONES[index % TONES.length],
      icon: props => <Icon {...props} />,
    };
  });

  useEffect(() => {
    const listener = BackHandler.addEventListener('hardwareBackPress', () => {
      sheet.current?.close();
      return true;
    });
    return () => listener.remove();
  }, []);

  return (
    <CustomBottomSheet
      open
      edgeToEdge
      snapPoints={CONTENT_SNAP_POINTS}
      cornerRadius={32}
      sheetRef={sheet}
      onClose={() => {
        const selection = confirmed.current;
        confirmed.current = null;
        void Haptics.selectionAsync();
        onClose();
        if (selection) onSave(selection);
      }}
    >
      <View style={styles.heading}>
        <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>{t('practice.scenarios')}</Text>
        <HeaderCircleButton accessibilityLabel={t('common.cancel')} hapticOnPress={false} onPress={() => sheet.current?.close()}>
          <X size={22} color={colors.text} />
        </HeaderCircleButton>
      </View>
      <ChoiceCards
        inBottomSheet
        ellipsizeLabel
        horizontalPadding={16}
        options={options}
        getChecked={value => draft.has(Number(value))}
        onChange={value => setDraft(current => {
          const id = Number(value);
          const next = new Set(current);
          if (next.has(id)) next.delete(id);
          else next.add(id);
          return next;
        })}
      />
      <View style={[styles.footer, { paddingBottom: Math.max(0, bottom - 12) }]}>
        <AppButton label={t('common.done')} full glass rounded onPress={() => {
          if (confirmed.current) return;
          confirmed.current = scenarios.filter(scenario => draft.has(scenario.id)).map(scenario => scenario.id);
          sheet.current?.forceClose();
        }} />
      </View>
    </CustomBottomSheet>
  );
}

const styles = StyleSheet.create({
  heading: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12, paddingHorizontal: 16 },
  title: { fontSize: 19, fontWeight: '800' },
  footer: { paddingHorizontal: 16 },
});

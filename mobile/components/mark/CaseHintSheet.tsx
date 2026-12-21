import { useState } from 'react';
import { StyleSheet, Text } from 'react-native';
import { ListChecks, MessageCircle, Signpost } from 'lucide-react-native';
import { AppButton } from '@/components/common/AppButton';
import { ChoiceCards } from '@/components/common/ChoiceCards';
import { CONTENT_SNAP_POINTS, CustomBottomSheet, SheetContentFooter } from '@/components/common/Sheets';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';

const hintTypes = [
  { value: 'opening', icon: MessageCircle, tone: 'indigo' },
  { value: 'details', icon: ListChecks, tone: 'blue' },
  { value: 'next', icon: Signpost, tone: 'green' },
] as const;

type HintType = typeof hintTypes[number]['value'];

export function CaseHintSheet({ practice, userTurns, onActivate, onClose }: {
  practice: boolean;
  userTurns: number;
  onActivate: (hint: string) => void;
  onClose: () => void;
}) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const [selected, setSelected] = useState<HintType>(userTurns === 0 ? 'opening' : userTurns < 3 ? 'details' : 'next');

  return (
    <CustomBottomSheet open onClose={onClose} title={t('sim.hintTitle')} scrollable snapPoints={CONTENT_SNAP_POINTS} cornerRadius={32}>
      <Text style={[styles.description, { color: colors.secondaryText }]}>{t('sim.hintDescription')}</Text>
      <ChoiceCards
        inBottomSheet
        options={hintTypes.map(({ value, icon: Icon, tone }) => ({
          value, tone, label: t(`sim.hintTypes.${value}`), icon: props => <Icon {...props} />,
        }))}
        value={selected}
        onChange={setSelected}
      />
      <SheetContentFooter>
        <AppButton full glass rounded label={t('sim.activateHint')} onPress={() => {
          onActivate(t(`sim.${practice ? 'procedureHints' : 'patientHints'}.${selected}`));
          onClose();
        }} />
      </SheetContentFooter>
    </CustomBottomSheet>
  );
}

const styles = StyleSheet.create({
  description: { fontSize: 15, lineHeight: 22 },
});

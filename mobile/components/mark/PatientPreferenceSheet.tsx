import { useEffect, useRef, useState } from 'react';
import { BackHandler, StyleSheet, Text, View } from 'react-native';
import { HeaderCircleButton } from '@/components/common/HeaderCircleButton';
import type BottomSheet from '@gorhom/bottom-sheet';
import * as Haptics from 'expo-haptics';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Armchair, Briefcase, Calendar, Clock, Flame, PersonStanding, Shield, User, Users, X, Zap } from 'lucide-react-native';
import { ChoiceCards, type Choice } from '@/components/common/ChoiceCards';
import { CONTENT_SNAP_POINTS, CustomBottomSheet } from '@/components/common/Sheets';
import { useLanguage } from '@/context/LanguageContext';
import { AGE_BANDS, type CaseSetup, type Difficulty, type GenderChoice } from '@/lib/caseGenerator';
import type { PatientPreferences } from './PatientPreferenceCards';
import { useTheme } from '@/theme/ThemeProvider';
import { SetupSheetButton } from './SetupSheetButton';

const AGE_ICONS = { '18-34': PersonStanding, '35-54': Briefcase, '55-74': Clock, '75+': Armchair };
const AGE_TONES = { '18-34': 'green', '35-54': 'blue', '55-74': 'indigo', '75+': 'orange' } as const;
const AGE_HINTS = { '18-34': 'setup.youngAdult', '35-54': 'setup.middleAdult', '55-74': 'setup.olderAdult', '75+': 'setup.lateAdult' } as const;

export function PatientPreferenceSheet({ field, setup, onSave, onClose }: {
  field: 'ageBand' | 'gender' | 'difficulty' | 'quick';
  setup: PatientPreferences & Partial<Pick<CaseSetup, 'difficulty'>>;
  onSave: (patch: Partial<CaseSetup>) => void;
  onClose: () => void;
}) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const { bottom } = useSafeAreaInsets();
  const [gender, setGender] = useState(setup.gender);
  const [ageBand, setAgeBand] = useState(setup.ageBand);
  const [difficulty, setDifficulty] = useState(setup.difficulty ?? 'medium');
  const sheet = useRef<BottomSheet>(null);
  const confirmed = useRef<Partial<CaseSetup> | null>(null);
  const quickStart = field === 'quick';
  const tint = field === 'ageBand' || quickStart ? colors.green : colors.blue;

  useEffect(() => {
    const listener = BackHandler.addEventListener('hardwareBackPress', () => {
      if (!sheet.current) return false;
      sheet.current.close();
      return true;
    });
    return () => listener.remove();
  }, []);

  const genders: Choice<GenderChoice>[] = [
    { value: 'any', label: t('setup.anyGender'), hint: t('setup.anyGenderHint'), tone: 'blue', icon: props => <Users {...props} /> },
    { value: 'M', label: t('setup.male'), hint: t('setup.maleHint'), tone: 'indigo', icon: props => <User {...props} /> },
    { value: 'F', label: t('setup.female'), hint: t('setup.femaleHint'), tone: 'orange', icon: props => <User {...props} /> },
  ];
  const ages: Choice<CaseSetup['ageBand']>[] = [
    { value: 'any', label: t('setup.anyAge'), hint: t('setup.anyAgeHint'), tone: 'blue', icon: props => <Calendar {...props} /> },
    ...AGE_BANDS.map<Choice<CaseSetup['ageBand']>>(age => {
      const Icon = AGE_ICONS[age];
      return { value: age, label: age, hint: t(AGE_HINTS[age]), tone: AGE_TONES[age], icon: props => <Icon {...props} /> };
    }),
  ];
  const difficulties: Choice<Difficulty>[] = [
    { value: 'easy', label: t('setup.easy'), hint: t('setup.easyHint'), tone: 'orange', icon: props => <Shield {...props} /> },
    { value: 'medium', label: t('setup.medium'), hint: t('setup.mediumHint'), tone: 'blue', icon: props => <Zap {...props} /> },
    { value: 'hard', label: t('setup.hard'), hint: t('setup.hardHint'), tone: 'red', icon: props => <Flame {...props} /> },
  ];
  const patch = { ageBand: { ageBand }, gender: { gender }, difficulty: { difficulty }, quick: {} }[field];

  return (
    <CustomBottomSheet
      open
      edgeToEdge
      sheetRef={sheet}
      cornerRadius={32}
      snapPoints={CONTENT_SNAP_POINTS}
      title={field === 'quick' ? undefined : t({ ageBand: 'setup.age', gender: 'setup.gender', difficulty: 'setup.difficulty' }[field])}
      onClose={() => {
        void Haptics.selectionAsync().catch(() => {});
        const selection = confirmed.current;
        confirmed.current = null;
        onClose();
        if (selection) onSave(selection);
      }}
    >
      {quickStart ? (
        <View style={styles.quickBody}>
          <View style={styles.quickHeading}>
            <Text accessibilityRole="header" style={[styles.quickTitle, { color: colors.text }]}>{t('setup.quickStart')}</Text>
            <HeaderCircleButton accessibilityLabel={t('common.cancel')} hapticOnPress={false} onPress={() => sheet.current?.close()}>
              <X size={22} color={colors.text} />
            </HeaderCircleButton>
          </View>
          <Text style={[styles.description, { color: colors.secondaryText }]}>{t('setup.quickStartDescription')}</Text>
        </View>
      ) : field === 'ageBand'
        ? <ChoiceCards inBottomSheet horizontalPadding={16} options={ages} value={ageBand} onChange={setAgeBand} />
        : field === 'gender'
          ? <ChoiceCards inBottomSheet horizontalPadding={16} options={genders} value={gender} onChange={setGender} />
          : <ChoiceCards inBottomSheet horizontalPadding={16} options={difficulties} value={difficulty} onChange={setDifficulty} />}
      <View style={[styles.footer, { paddingBottom: Math.max(0, bottom - 12) }]}>
        <SetupSheetButton
          label={t(quickStart || field === 'difficulty' ? 'setup.start' : 'common.done')}
          tint={tint}
          onPress={() => {
            if (confirmed.current) return;
            confirmed.current = patch;
            sheet.current?.forceClose();
          }}
        />
      </View>
    </CustomBottomSheet>
  );
}

const styles = StyleSheet.create({
  quickBody: { paddingHorizontal: 16, gap: 8 },
  quickHeading: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12 },
  quickTitle: { flex: 1, fontSize: 19, fontWeight: '800' },
  description: { fontSize: 15, lineHeight: 22 },
  footer: { paddingHorizontal: 16 },
});

import { StyleSheet, Text, View } from 'react-native';
import { Activity, HeartPulse, Wind } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { AppButton } from '@/components/common/AppButton';
import { CONTENT_SNAP_POINTS, CustomBottomSheet, SheetContentFooter } from '@/components/common/Sheets';
import type { PatientPresentation } from '@/services/mark';

export function SymptomsSheet({ open, onClose, patient }: {
  open: boolean;
  onClose: () => void;
  patient: PatientPresentation;
}) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const vitals = patient.source.vitals;

  const styles = StyleSheet.create({
    meta: { color: colors.muted, fontSize: 13, marginBottom: 4 },
    section: { fontSize: 11, fontWeight: '700', letterSpacing: 0.5, color: colors.muted, marginTop: 14, marginBottom: 6 },
    vitalsRow: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
    vital: {
      flexDirection: 'row', alignItems: 'center', gap: 6,
      paddingHorizontal: 12, paddingVertical: 8, borderRadius: 12, backgroundColor: colors.input,
    },
    vitalText: { color: colors.text, fontSize: 13, fontWeight: '700' },
    description: { color: colors.text, fontSize: 15, lineHeight: 22 },
  });

  return (
    <CustomBottomSheet
      open={open}
      onClose={onClose}
      title={patient.name}
      scrollable
      snapPoints={CONTENT_SNAP_POINTS}
      cornerRadius={32}
    >
      <View>
        <Text style={styles.meta}>
          {patient.age}{patient.gender} · {patient.specialty} · {t('setup.' + patient.difficulty)}
        </Text>

        <Text style={styles.section}>{t('sim.vitals').toUpperCase()}</Text>
        <View style={styles.vitalsRow}>
          <View style={styles.vital}><HeartPulse size={14} color={colors.red} /><Text style={styles.vitalText}>{vitals.hr}</Text></View>
          <View style={styles.vital}><Activity size={14} color={colors.blue} /><Text style={styles.vitalText}>{vitals.bp}</Text></View>
          <View style={styles.vital}><Wind size={14} color={colors.green} /><Text style={styles.vitalText}>{vitals.spo2}</Text></View>
          <View style={styles.vital}><Text style={styles.vitalText}>T {vitals.temp}</Text></View>
          <View style={styles.vital}><Text style={styles.vitalText}>RR {vitals.rr}</Text></View>
        </View>

        <Text style={styles.section}>{t('sim.symptoms').toUpperCase()}</Text>
        <Text style={styles.description}>{patient.symptoms || t('sim.symptomsDescription')}</Text>
      </View>
      <SheetContentFooter>
        <AppButton label={t('common.ok')} onPress={onClose} full glass rounded />
      </SheetContentFooter>
    </CustomBottomSheet>
  );
}

import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Timer } from 'lucide-react-native';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import { MarkComposerPill } from './MarkComposerPill';

export function CaseTimer({ endsAt, onDetails }: { endsAt: number; onDetails?: () => void }) {
  const [now, setNow] = useState(Date.now);
  const { t } = useLanguage();
  const { colors } = useTheme();

  useEffect(() => {
    const initial = Date.now();
    setNow(initial);
    if (initial >= endsAt) return;
    const interval = setInterval(() => {
      const current = Date.now();
      setNow(current);
      if (current >= endsAt) clearInterval(interval);
    }, 1000);
    return () => clearInterval(interval);
  }, [endsAt]);

  const seconds = Math.max(0, Math.ceil((endsAt - now) / 1000));
  const remaining = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
  const label = seconds ? t('sim.timeRemaining', { time: remaining }) : t('sim.timeUp');

  if (onDetails) return <MarkComposerPill label={label} onPress={onDetails} />;


  return (
    <View style={[styles.timer, { backgroundColor: colors.card }]}>
      <Timer size={16} color={colors.orange} />
      <Text style={[styles.label, { color: colors.text }]}>
        {label}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  timer: { alignSelf: 'center', flexDirection: 'row', alignItems: 'center', gap: 6, borderRadius: 16, paddingHorizontal: 12, paddingVertical: 6, marginBottom: 4 },
  label: { fontSize: 13, fontWeight: '600', fontVariant: ['tabular-nums'] },
});

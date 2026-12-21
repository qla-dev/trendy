import { useContext, useRef, useState } from 'react';
import { Platform, Pressable, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { HeaderHeightContext } from 'expo-router/build/react-navigation/elements/Header/HeaderHeightContext';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { KeyboardStickyView } from 'react-native-keyboard-controller';
import { Minus, Plus, Timer, X } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { GlassPanel } from '@/components/common/GlassPanel';
import { useLanguage } from '@/context/LanguageContext';
import { CASE_MINUTE_STEP, DEFAULT_CASE_MINUTES, MAX_CASE_MINUTES, MIN_CASE_MINUTES, parseCaseMinutes } from '@/lib/caseTimer';
import { createNativeHeaderIconButtonItem } from '@/lib/nativeHeaderItems';
import { HEADER_CIRCLE_SIZE, HeaderCircleButton } from '@/components/common/HeaderCircleButton';
import { useNativeIOSHeadersActive } from '@/lib/nativeTabBarPreference';
import { useTheme } from '@/theme/ThemeProvider';

export default function PatientPreferenceScreen() {
  const params = useLocalSearchParams<{ value?: string; revision?: string; target?: string; workflowId?: string }>();
  const { colors } = useTheme();
  const { t } = useLanguage();
  const insets = useSafeAreaInsets();
  const nativeHeader = useNativeIOSHeadersActive();
  const headerHeight = useContext(HeaderHeightContext) ?? 0;
  const closing = useRef(false);
  const [minutes, setMinutes] = useState(() => parseCaseMinutes(params.value) ?? DEFAULT_CASE_MINUTES);
  const tint = colors.orange;
  const headerTitle = t('setup.startTitle');
  const heading = t('setup.timer');
  const closeLabel = t('common.cancel');
  const bottomPadding = Math.max(insets.bottom, 12) + 5;

  const dismiss = () => {
    if (closing.current) return;
    closing.current = true;
    if (router.canGoBack()) router.back();
    else router.replace(params.target === 'practice' ? '/practice' : '/patient-simulator');
  };

  const confirm = () => {
    if (closing.current) return;
    closing.current = true;
    if (params.target === 'practice') {
      router.dismissTo({
        pathname: '/practice',
        params: { setup: '1', workflowId: params.workflowId, editedValue: String(minutes), editRevision: params.revision },
      });
      return;
    }
    router.dismissTo({
      pathname: '/patient-simulator',
      params: { editedField: 'timer', editedValue: String(minutes), editRevision: params.revision },
    });
  };

  return (
    <View style={[styles.screen, { backgroundColor: colors.background, paddingTop: nativeHeader ? 0 : Platform.OS === 'ios' ? 8 : insets.top }]}>
      <Stack.Screen options={{
        title: headerTitle,
        headerShown: nativeHeader,
        headerTransparent: true,
        headerStyle: { backgroundColor: 'transparent' },
        scrollEdgeEffects: { top: 'hidden' },
        unstable_headerLeftItems: nativeHeader ? () => [createNativeHeaderIconButtonItem({
          sfSymbol: 'xmark',
          tintColor: colors.text,
          identifier: 'patient-preference-dismiss',
          accessibilityLabel: closeLabel,
          onPress: dismiss,
        })] : undefined,
      }} />
      {!nativeHeader ? (
        <View style={styles.header}>
          <HeaderCircleButton accessibilityLabel={closeLabel} onPress={dismiss}>
            <X size={20} color={colors.text} />
          </HeaderCircleButton>
          <Text numberOfLines={1} style={[styles.headerTitle, { color: colors.text }]}>{headerTitle}</Text>
          <View style={styles.close} />
        </View>
      ) : null}
      <View style={[styles.content, { paddingTop: (nativeHeader ? headerHeight : 0) + 12 }]}>
        <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>{heading}</Text>
        <View style={styles.options}>
          <MinuteStepper minutes={minutes} tint={tint} onChange={setMinutes} />
        </View>
      </View>
      <KeyboardStickyView offset={{ closed: 0, opened: bottomPadding - 12 }}>
        <View style={[styles.footer, { paddingBottom: bottomPadding }]}>
          <GlassPanel interactive radius={999} tintColor={tint} fallbackColor={tint}>
            <Pressable
              accessibilityRole="button"
              onPress={() => { void Haptics.selectionAsync(); confirm(); }}
              style={({ pressed }) => [styles.action, { opacity: pressed ? 0.7 : 1 }]}
            >
              <Text style={styles.actionLabel}>{t('setup.start')}</Text>
            </Pressable>
          </GlassPanel>
        </View>
      </KeyboardStickyView>
    </View>
  );
}

function MinuteStepper({ minutes, tint, onChange }: { minutes: number; tint: string; onChange: (minutes: number) => void }) {
  const { colors } = useTheme();
  const { language, t } = useLanguage();
  const stepButton = (Icon: typeof Minus, label: string, next: number) => {
    const disabled = next === minutes;
    return (
      <GlassPanel interactive radius={34} tintColor={tint} fallbackColor={tint} style={{ opacity: disabled ? 0.4 : 1 }}>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={label}
          accessibilityState={{ disabled }}
          disabled={disabled}
          onPress={() => { void Haptics.selectionAsync(); onChange(next); }}
          style={({ pressed }) => [styles.step, { opacity: pressed ? 0.7 : 1 }]}
        >
          <Icon size={30} color="#FFF" />
        </Pressable>
      </GlassPanel>
    );
  };

  return (
    <View style={styles.stepper}>
      <View style={[styles.badge, { backgroundColor: tint + '1F' }]} pointerEvents="none">
        <Timer size={56} color={tint} />
      </View>
      <View style={styles.stepRow}>
        {stepButton(Minus, t('setup.decreaseMinutes'), Math.max(MIN_CASE_MINUTES, minutes - CASE_MINUTE_STEP))}
        <View style={styles.stepValue}>
          <Text adjustsFontSizeToFit numberOfLines={1} style={[styles.minutes, { color: colors.text }]}>{new Intl.NumberFormat(language).format(minutes)}</Text>
          <Text style={[styles.minuteUnit, { color: colors.secondaryText }]}>{t('common.minutes')}</Text>
        </View>
        {stepButton(Plus, t('setup.increaseMinutes'), Math.min(MAX_CASE_MINUTES, minutes + CASE_MINUTE_STEP))}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  header: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 48, paddingHorizontal: 20 },
  close: { width: HEADER_CIRCLE_SIZE },
  headerTitle: { flex: 1, fontSize: 17, fontWeight: '600', textAlign: 'center' },
  content: { flex: 1, paddingBottom: 12 },
  title: { fontSize: 30, fontWeight: '700', marginHorizontal: 20 },
  options: { flex: 1, justifyContent: 'center', paddingTop: 8, paddingBottom: 24 },
  stepper: { alignSelf: 'center', width: '100%', maxWidth: 420, paddingHorizontal: 20, gap: 18 },
  badge: { alignSelf: 'center', height: 88, width: 88, borderRadius: 44, alignItems: 'center', justifyContent: 'center' },
  stepRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  stepValue: { flex: 1, alignItems: 'center', minWidth: 0 },
  step: { width: 68, height: 68, alignItems: 'center', justifyContent: 'center' },
  minutes: { fontSize: 68, fontWeight: '300', fontVariant: ['tabular-nums'] },
  minuteUnit: { fontSize: 16, fontWeight: '600', textTransform: 'uppercase' },
  footer: { paddingHorizontal: 20, paddingTop: 12 },
  action: { minHeight: 50, paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' },
  actionLabel: { color: '#FFF', fontSize: 16, fontWeight: '700' },
});

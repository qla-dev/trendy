import { useAuth } from '@/context/AuthContext';
import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Platform, StyleSheet, Text, TextInput, View } from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { ChartNoAxesCombined, Crown, Layers, Mail, MessageCircle, Mic, Moon, Plus, Smartphone, Sun, UserRound, X } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { createGlobalStyles } from '@/theme/styles';
import { List } from '@/components/common/List';
import { OptionRow, SettingsChevron, SettingsRow, SettingsSwitch } from '@/components/common/Rows';
import { SectionHeader } from '@/components/common/SectionHeader';
import { StackHeaderScrollView, StackScreenHeader } from '@/components/navigation/StackScreenHeader';
import { AppButton } from '@/components/common/AppButton';
import { AppCard } from '@/components/common/AppCard';
import { LearningProgress } from '@/components/common/LearningProgress';
import { StudyReminderSettings } from '@/components/common/StudyReminderSettings';
import { resetAll } from '@/services/storage';
import { Auth, type AccountInfo, type SignInMethod } from '@/services/auth';
import { SignInMethodRow } from '@/components/auth/SignInMethodRow';
import { AccountPrivacy } from '@/components/auth/AccountPrivacy';
import type { ThemeMode } from '@/theme/colors';
import { MESSAGE_PRODUCTS, SUBSCRIPTION_PRODUCTS, VOICE_PRODUCTS } from '@/lib/purchases';
import { localeFor } from '@/lib/dateLabel';
import { activeSubscriptionTier, priceLabel, useStorePrices, usePurchaseState, useInvalidatePurchaseState } from '@/hooks/usePurchases';
import { apiRequest } from '@/lib/api';
import { useAppPreferencesStore } from '@/stores/appPreferencesStore';
import { canUseLiquidGlass } from '@/lib/liquidGlass';
import { playClickSound } from '@/lib/sound';

function EditNameSheet({ currentName, onSaved, onCancel }: { currentName: string; onSaved: (name: string) => void; onCancel: () => void }) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const [name, setName] = useState(currentName);
  const [saving, setSaving] = useState(false);
  const trimmed = name.trim();
  const valid = trimmed.length > 0 && trimmed !== currentName;

  const save = async () => {
    if (!valid || saving) return;
    setSaving(true);
    try {
      await Auth.updateProfile({ name: trimmed });
      onSaved(trimmed);
    } catch {
      Alert.alert(t('common.error'), t('settings.updateNameFailed'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <View style={{ padding: 16, gap: 12 }}>
      <Text style={{ color: colors.text, fontSize: 16, fontWeight: '700' }}>{t('settings.name')}</Text>
      <TextInput
        value={name}
        onChangeText={setName}
        placeholder={t('settings.enterName')}
        placeholderTextColor={colors.muted}
        autoFocus
        returnKeyType="done"
        onSubmitEditing={() => void save()}
        style={{
          color: colors.text, fontSize: 16, backgroundColor: colors.input,
          borderRadius: 12, paddingHorizontal: 14, paddingVertical: 12,
        }}
      />
      <View style={{ flexDirection: 'row', gap: 10 }}>
        <View style={{ flex: 1 }}>
          <AppButton label={t('common.cancel')} tone="secondary" onPress={onCancel} full />
        </View>
        <View style={{ flex: 1 }}>
          <AppButton
            label={t(saving ? 'settings.saving' : 'common.save')}
            onPress={() => void save()}
            disabled={!valid || saving}
            full
          />
        </View>
      </View>
    </View>
  );
}

export default function SettingsScreen() {
  const { streakDay, streakSelection } = useLocalSearchParams<{ streakDay?: string; streakSelection?: string }>();
  const { user } = useAuth();
  const { colors, mode, setMode } = useTheme();
  const { t, language, setLanguage, languages } = useLanguage();
  const router = useRouter();
  const closeProfile = () => {
    if (router.canGoBack()) router.back();
    else router.replace('/');
  };
  const openProgress = () => {
    router.navigate('/progress');
  };
  const { data: purchaseState } = usePurchaseState();
  const activeTier = activeSubscriptionTier(purchaseState);
  const prices = useStorePrices();
  const locale = localeFor(language);
  const number = new Intl.NumberFormat(locale);
  const startingPrice = (product: { productId: string; listPrice: number }) => priceLabel(prices.data, product.productId, product.listPrice, locale);
  const invalidatePurchases = useInvalidatePurchaseState();
  const glassEnabled = useAppPreferencesStore(s => s.liquidGlassTabBarEnabled);
  const setGlassEnabled = useAppPreferencesStore(s => s.setLiquidGlassTabBarEnabled);
  const glassAvailable = canUseLiquidGlass();
  const [recharging, setRecharging] = useState(false);
  const g = createGlobalStyles(colors);
  const [studyRevision, refreshStudy] = useState(0);
  const [account, setAccount] = useState<AccountInfo | null>(null);
  const [editingName, setEditingName] = useState(false);

  const loadAccount = useCallback(async () => {
    try {
      const data = await Auth.me();
      setAccount(data);
    } catch {}
  }, []);

  useEffect(() => { void loadAccount(); }, [loadAccount]);
  const refreshSignInMethods = () => {
    void loadAccount();
    void invalidatePurchases();
  };

  const themeOptions: { value: ThemeMode; label: string; icon: typeof Sun }[] = [
    { value: 'system', label: t('settings.system'), icon: Smartphone },
    { value: 'light', label: t('settings.light'), icon: Sun },
    { value: 'dark', label: t('settings.dark'), icon: Moon },
  ];

  const confirmReset = () => {
    Alert.alert(
      t('settings.reset'),
      t('settings.resetBody'),
      [
        { text: t('common.cancel'), style: 'cancel' },
        {
          text: t('settings.reset'),
          style: 'destructive',
          onPress: () => { resetAll(); refreshStudy(value => value + 1); },
        },
      ]
    );
  };

  const methods: SignInMethod[] = account?.sign_in_methods ?? [];
  const shopChevron = <SettingsChevron />;
  const openStore = (route: '/store/messages' | '/store/voice' | '/store/subscription') => {
    void playClickSound();
    router.push(route);
  };
  const recharge = async () => {
    if (recharging) return;
    void playClickSound();
    setRecharging(true);
    try {
      await apiRequest('/purchases/recharge', { method: 'POST' });
      invalidatePurchases();
      void Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
    } catch {
      Alert.alert(t('common.error'), t('store.rechargeFailed'));
    } finally {
      setRecharging(false);
    }
  };

  return (
    <StackHeaderScrollView
      key={streakSelection}
      style={g.screen} contentContainerStyle={g.scrollContent} showsVerticalScrollIndicator={false}>
      <StackScreenHeader
        title={t('common.profile')}
        left={{
          sfSymbol: 'xmark',
          accessibilityLabel: t('common.close'),
          identifier: 'profile-close',
          icon: <X size={22} color={colors.blue} />,
          onPress: closeProfile,
        }}
        right={[{
          label: t('store.usageTitle'),
          accessibilityLabel: t('store.usageTitle'),
          identifier: 'profile-usage',
          onPress: () => router.push('/usage'),
        }, {
          sfSymbol: 'chart.line.uptrend.xyaxis',
          accessibilityLabel: t('progress.title'),
          identifier: 'progress',
          icon: <ChartNoAxesCombined size={22} color={colors.blue} />,
          onPress: openProgress,
        }]}
      />
      <LearningProgress key={studyRevision} streakDay={streakDay} />

      {/* ── Korisničko ime ─────────────────────────────────── */}
      <SectionHeader title={t('settings.accountName')} />
      {editingName && account ? (
        <AppCard>
          <EditNameSheet
            currentName={account.name}
            onSaved={(newName) => {
              setAccount(prev => prev ? { ...prev, name: newName } : prev);
              setEditingName(false);
              void loadAccount();
            }}
            onCancel={() => setEditingName(false)}
          />
        </AppCard>
      ) : (
        <List>
          <SettingsRow
            label={t('settings.name')}
            description={account?.name || user?.name || t('settings.unset')}
            leading={<UserRound size={18} color={colors.muted} />}
            badge={{ label: t('settings.edit') }}
            onPress={() => setEditingName(true)}
          />
          <SettingsRow label={t('settings.email')} description={account?.email || user?.email || t('settings.unset')} leading={<Mail size={18} color={colors.muted} />} last />
        </List>
      )}

      {/* ── Načini prijave ─────────────────────────────────── */}
      <SectionHeader title={t('settings.signInMethods')} />
      <List>
        {Platform.OS === 'ios' && (
          <SignInMethodRow provider="apple" methods={methods} onUpdated={refreshSignInMethods} />
        )}
        <SignInMethodRow provider="google" methods={methods} onUpdated={refreshSignInMethods} last />
      </List>

      <SectionHeader title="MARK AI" />
      {purchaseState && (
        <AppCard>
          <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-evenly' }}>
            <View style={{ alignItems: 'center', gap: 2 }}>
              <Text style={{ fontSize: 22, fontWeight: '800', color: colors.blue }}>{number.format(purchaseState.messages)}</Text>
              <Text style={{ fontSize: 11, fontWeight: '600', color: colors.muted }}>{t('store.messages')}</Text>
            </View>
            <View style={{ width: StyleSheet.hairlineWidth, height: 30, backgroundColor: colors.separator }} />
            <View style={{ alignItems: 'center', gap: 2 }}>
              <Text style={{ fontSize: 22, fontWeight: '800', color: colors.green }}>{number.format(purchaseState.voice_minutes)}</Text>
              <Text style={{ fontSize: 11, fontWeight: '600', color: colors.muted }}>{t('store.minutes')}</Text>
            </View>
            <View style={{ width: StyleSheet.hairlineWidth, height: 30, backgroundColor: colors.separator }} />
            <View style={{ alignItems: 'center', gap: 2 }}>
              <Text
                accessibilityRole={activeTier ? undefined : 'button'}
                onPress={activeTier ? undefined : () => router.push('/store/subscription')}
                style={{ fontSize: activeTier ? 22 : 16, fontWeight: '800', color: colors.orange }}
              >
                {activeTier === 'pro' ? 'Pro' : activeTier === 'basic' ? 'Basic' : t('settings.activatePlan')}
              </Text>
              <Text style={{ fontSize: 11, fontWeight: '600', color: colors.muted }}>{t('store.plan')}</Text>
            </View>
          </View>
        </AppCard>
      )}
      <List>
        <SettingsRow
          label={t('store.recharge')}
          labelColor={colors.red}
          description={t('store.rechargeAmount', { messages: t('store.messageCount', { count: 100 }), minutes: t('store.minuteCount', { count: 100 }) })}
          leading={recharging ? <ActivityIndicator size="small" color={colors.red} /> : <Plus size={18} color={colors.red} />}
          tileStyle={{ backgroundColor: colors.red + '18' }}
          onPress={() => void recharge()}
          disabled={recharging}
        />
        <SettingsRow
          label={t('store.messages')}
          description={t('store.fromPrice', { price: startingPrice(MESSAGE_PRODUCTS[0]) })}
          leading={<MessageCircle size={18} color={colors.blue} />}
          tileStyle={{ backgroundColor: colors.blue + '18' }}
          trailing={shopChevron}
          onPress={() => openStore('/store/messages')}
        />
        <SettingsRow
          label={t('store.voiceMinutes')}
          description={t('store.fromPrice', { price: startingPrice(VOICE_PRODUCTS[0]) })}
          leading={<Mic size={18} color={colors.green} />}
          tileStyle={{ backgroundColor: colors.green + '18' }}
          trailing={shopChevron}
          onPress={() => openStore('/store/voice')}
        />
        <SettingsRow
          label={t('store.subscription')}
          description={t('store.fromPrice', { price: t('store.perMonth', { price: startingPrice(SUBSCRIPTION_PRODUCTS[0]) }) })}
          leading={<Crown size={18} color={colors.orange} />}
          tileStyle={{ backgroundColor: colors.orange + '18' }}
          trailing={shopChevron}
          onPress={() => openStore('/store/subscription')}
          last
        />
      </List>

      <SectionHeader title={t('settings.appearance')} />
      <List>
        <SettingsRow
          label={t('settings.liquidGlass')}
          description={t(glassAvailable ? 'settings.liquidGlassDescription' : 'settings.liquidGlassUnavailable')}
          leading={<Layers size={18} color={colors.blue} />}
          tileStyle={{ width: 38, height: 38, borderRadius: 12, backgroundColor: colors.blue + '18' }}
          trailing={<SettingsSwitch
            accessibilityLabel={t('settings.liquidGlass')}
            value={glassAvailable && glassEnabled}
            disabled={!glassAvailable}
            onValueChange={enabled => { void Haptics.selectionAsync(); setGlassEnabled(enabled); }}
          />}
          last
        />
      </List>
      <StudyReminderSettings />

      <SectionHeader title={t('common.theme')} />
      <List>
        {themeOptions.map((option, index) => {
          const Icon = option.icon;
          return (
            <OptionRow
              key={option.value}
              label={option.label}
              leading={<Icon size={18} color={colors.muted} />}
              selected={mode === option.value}
              onSelect={() => setMode(option.value)}
              last={index === themeOptions.length - 1}
            />
          );
        })}
      </List>

      <SectionHeader title={t('common.language')} />
      <List>
        {languages.map((option, index) => (
          <OptionRow
            key={option.code}
            label={option.label}
            leading={<Text style={{ fontSize: 19 }}>{option.flag}</Text>}
            selected={language === option.code}
            onSelect={() => setLanguage(option.code)}
            last={index === languages.length - 1}
          />
        ))}
      </List>

      <AccountPrivacy onReset={confirmReset} />
    </StackHeaderScrollView>
  );
}

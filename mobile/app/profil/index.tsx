import { useCallback, useEffect, useState } from 'react';
import { Platform, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Layers, LogOut, Mail, UserRound } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { canUseLiquidGlass } from '@/lib/liquidGlass';
import { useAppPreferencesStore } from '@/stores/appPreferencesStore';
import { useTheme } from '@/theme/ThemeProvider';
import { useAuth } from '@/context/AuthContext';
import { SectionHeader } from '@/components/common/SectionHeader';
import { ProfileSkeleton } from '@/components/common/LoadingSkeleton';
import { LegalLinks } from '@/components/common/LegalLinks';
import { List } from '@/components/common/List';
import { SettingsRow, SettingsSwitch } from '@/components/common/Rows';
import { hasGoogleSignIn, SignInMethodRow } from '@/components/auth/SignInMethodRow';
import { Auth, type AccountInfo } from '@/services/auth';

/**
 * Account screen, copied from ABC Doctors' settings pattern: an account card, then the sign-in
 * methods list built from the shared SignInMethodRow — the same menu-item component that connects
 * Google and Apple (linking lands later; the row and its link/unlink flow are already here).
 */
export default function ProfilScreen() {
  const { colors } = useTheme();
  const { user, signOut } = useAuth();
  const glassAvailable = canUseLiquidGlass();
  const glassEnabled = useAppPreferencesStore(s => s.liquidGlassTabBarEnabled);
  const setGlassEnabled = useAppPreferencesStore(s => s.setLiquidGlassTabBarEnabled);
  const nativeHeader = glassAvailable && glassEnabled;
  const [account, setAccount] = useState<AccountInfo | null>();

  const load = useCallback(() => {
    Auth.me().then(setAccount).catch(() => setAccount(null));
  }, []);
  useEffect(() => { load(); }, [load]);

  const methods = account?.sign_in_methods ?? [];
  const name = account?.name ?? user?.name ?? '—';
  const email = account?.email ?? user?.email ?? '—';
  const initials = (name || 'E').trim().slice(0, 1).toUpperCase();

  const styles = StyleSheet.create({
    screen: { flex: 1, backgroundColor: colors.background },
    content: { paddingHorizontal: 16, paddingTop: nativeHeader ? 16 : 8, gap: 12, paddingBottom: 40 },
    hero: { alignItems: 'center', gap: 8, paddingTop: nativeHeader ? 14 : 4, paddingBottom: 14 },
    avatar: {
      width: 76, height: 76, borderRadius: 38, alignItems: 'center', justifyContent: 'center',
      backgroundColor: colors.blue + '22',
    },
    avatarText: { color: colors.blue, fontSize: 30, fontWeight: '800' },
    heroName: { color: colors.text, fontSize: 20, fontWeight: '800' },
    heroEmail: { color: colors.muted, fontSize: 14 },
    logout: {
      flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8,
      backgroundColor: colors.card, borderRadius: 16, paddingVertical: 15, marginTop: 6,
    },
    logoutText: { color: colors.red, fontSize: 15, fontWeight: '700' },
  });

  if (account === undefined) {
    return (
      <ScrollView style={styles.screen} contentInsetAdjustmentBehavior={nativeHeader ? 'automatic' : 'never'}
        contentContainerStyle={styles.content} scrollEnabled={false}>
        <ProfileSkeleton />
      </ScrollView>
    );
  }

  return (
    <View style={styles.screen}>
      <ScrollView contentInsetAdjustmentBehavior={nativeHeader ? 'automatic' : 'never'} contentContainerStyle={styles.content}>
        <View style={styles.hero}>
          <View style={styles.avatar}><Text style={styles.avatarText}>{initials}</Text></View>
          <Text style={styles.heroName}>{name}</Text>
          <Text style={styles.heroEmail}>{email}</Text>
        </View>

        <SectionHeader title="Nalog" />
        <List>
          <SettingsRow label="Ime" description={name} leading={<UserRound size={18} color={colors.muted} />} />
          <SettingsRow label="E-mail" description={email} leading={<Mail size={18} color={colors.muted} />} last />
        </List>

        {Platform.OS === 'ios' && (
          <>
            <SectionHeader title="Izgled" />
            <List>
              <SettingsRow label="Liquid Glass"
                description={glassAvailable ? 'Zaglavlja, dugmad i donja traka' : 'Nije dostupno na ovoj verziji iOS-a.'}
                leading={<Layers size={18} color={colors.blue} />}
                trailing={<SettingsSwitch accessibilityLabel="Liquid Glass" disabled={!glassAvailable}
                  value={glassAvailable && glassEnabled}
                  onValueChange={value => { void Haptics.selectionAsync(); setGlassEnabled(value); }} />}
                last />
            </List>
          </>
        )}

        {(Platform.OS === 'ios' || hasGoogleSignIn) && (
          <>
            <SectionHeader title="Načini prijave" />
            <List>
              {Platform.OS === 'ios' && <SignInMethodRow provider="apple" methods={methods} onUpdated={load} last={!hasGoogleSignIn} />}
              {hasGoogleSignIn && <SignInMethodRow provider="google" methods={methods} onUpdated={load} last />}
            </List>
          </>
        )}

        <Pressable style={styles.logout} onPress={() => void signOut()}>
          <LogOut size={18} color={colors.red} />
          <Text style={styles.logoutText}>Odjavi se</Text>
        </Pressable>
        <LegalLinks pages={['privacy', 'terms', 'support', 'delete-account']} />
      </ScrollView>
    </View>
  );
}

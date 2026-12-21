import { useState } from 'react';
import { ActivityIndicator, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Apple, Mail } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { useAuth } from '@/context/AuthContext';
import { Enalog } from '@/services/enalog';
import { ApiError } from '@/lib/api';

/**
 * eNalog sign-in. Email/password authenticates against the token API (/api/auth/login) and works
 * everywhere, the browser preview included. Apple and Google are wired on the backend already
 * (/api/auth/apple, /api/auth/google); their native SDKs don't run on web, so here they explain
 * they're available on the device build rather than pretending to work.
 */
export function EnalogLogin() {
  const { colors } = useTheme();
  const { signIn } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [note, setNote] = useState<string | null>(null);

  const login = async () => {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      const result = await Enalog.login(email.trim(), password);
      await signIn(result.token, result.user);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Prijava nije uspjela.');
    } finally {
      setBusy(false);
    }
  };

  const styles = StyleSheet.create({
    screen: { flex: 1, backgroundColor: colors.background, justifyContent: 'center', padding: 24, gap: 14 },
    brand: { color: colors.blue, fontSize: 34, fontWeight: '800', textAlign: 'center' },
    tagline: { color: colors.muted, fontSize: 14, textAlign: 'center', marginBottom: 10 },
    input: { backgroundColor: colors.card, borderRadius: 14, paddingHorizontal: 16, paddingVertical: 14, color: colors.text, fontSize: 15 },
    primary: { backgroundColor: colors.blue, borderRadius: 14, paddingVertical: 15, alignItems: 'center', marginTop: 4 },
    primaryText: { color: '#fff', fontSize: 16, fontWeight: '700' },
    social: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 10, backgroundColor: colors.card, borderRadius: 14, paddingVertical: 14 },
    socialText: { color: colors.text, fontSize: 15, fontWeight: '600' },
    divider: { color: colors.muted, textAlign: 'center', fontSize: 12, marginVertical: 2 },
    error: { color: colors.red, fontSize: 13.5, textAlign: 'center' },
    note: { color: colors.muted, fontSize: 12.5, textAlign: 'center' },
  });

  const onSocial = (provider: 'apple' | 'google') => {
    if (Platform.OS === 'web') {
      setNote(`${provider === 'apple' ? 'Apple' : 'Google'} prijava dostupna je u mobilnoj aplikaciji.`);
    }
  };

  return (
    <View style={styles.screen}>
      <Text style={styles.brand}>eNalog</Text>
      <Text style={styles.tagline}>Prijavite se za pristup Sari i podacima</Text>

      <TextInput
        style={styles.input}
        placeholder="E-mail ili korisničko ime"
        placeholderTextColor={colors.muted}
        autoCorrect={false}
        autoCapitalize="none"
        autoComplete="username"
        value={email}
        onChangeText={setEmail}
        editable={!busy}
      />
      <TextInput
        style={styles.input}
        placeholder="Lozinka"
        placeholderTextColor={colors.muted}
        secureTextEntry
        autoComplete="current-password"
        value={password}
        onChangeText={setPassword}
        editable={!busy}
        onSubmitEditing={() => void login()}
      />

      {error ? <Text style={styles.error}>{error}</Text> : null}

      <Pressable style={[styles.primary, { opacity: busy || !email || !password ? 0.6 : 1 }]} disabled={busy || !email || !password} onPress={() => void login()}>
        {busy ? <ActivityIndicator color="#fff" /> : <Text style={styles.primaryText}>Prijava</Text>}
      </Pressable>

      <Text style={styles.divider}>ili</Text>

      <Pressable style={styles.social} onPress={() => onSocial('apple')}>
        <Apple size={18} color={colors.text} />
        <Text style={styles.socialText}>Nastavi s Apple</Text>
      </Pressable>
      <Pressable style={styles.social} onPress={() => onSocial('google')}>
        <Mail size={18} color={colors.text} />
        <Text style={styles.socialText}>Nastavi s Google</Text>
      </Pressable>

      {note ? <Text style={styles.note}>{note}</Text> : null}
    </View>
  );
}

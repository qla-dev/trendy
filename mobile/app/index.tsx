import { Redirect } from 'expo-router';
import { View } from 'react-native';
import { useAuth } from '@/context/AuthContext';
import { EnalogLogin } from '@/components/auth/EnalogLogin';

/**
 * The gate at `/`. Nothing until the stored token has been read, the login screen when signed out,
 * and a redirect into the tabs once a token is present.
 */
export default function Index() {
  const { ready, authenticated } = useAuth();

  if (!ready) return <View style={{ flex: 1 }} />;
  if (!authenticated) return <EnalogLogin />;
  return <Redirect href="/narudzbe" />;
}

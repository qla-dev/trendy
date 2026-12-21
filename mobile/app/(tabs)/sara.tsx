import { Redirect } from 'expo-router';

/**
 * The Sara tab is a button, not a screen: pressing it opens the full-screen chat (see the tabPress
 * listener in the tabs layout). If the route is reached directly, send it to that full-screen chat.
 */
export default function SaraTab() {
  return <Redirect href="/sara-chat" />;
}

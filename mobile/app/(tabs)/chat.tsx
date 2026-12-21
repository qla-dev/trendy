import { useRef, useState } from 'react';
import {
  ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, ScrollView,
  StyleSheet, Text, TextInput, View,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { SendHorizontal } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { Enalog } from '@/services/enalog';
import { ApiError } from '@/lib/api';

type Bubble = { role: 'user' | 'assistant'; content: string; pending?: boolean };

/** A UUID for the conversation. crypto.randomUUID exists on web and on Hermes/native here. */
function newConversationId(): string {
  try {
    if (typeof globalThis.crypto?.randomUUID === 'function') return globalThis.crypto.randomUUID();
  } catch { /* fall through */ }
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
    const r = (Math.random() * 16) | 0;
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
  });
}

export default function ChatScreen() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const conversationId = useRef(newConversationId()).current;
  const scrollRef = useRef<ScrollView>(null);

  const [messages, setMessages] = useState<Bubble[]>([]);
  const [input, setInput] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const send = async () => {
    const text = input.trim();
    if (!text || busy) return;
    setError(null);
    setInput('');

    const history: Bubble[] = [...messages, { role: 'user', content: text }];
    setMessages([...history, { role: 'assistant', content: '', pending: true }]);
    setBusy(true);
    requestAnimationFrame(() => scrollRef.current?.scrollToEnd({ animated: true }));

    try {
      const reply = await Enalog.saraChat(
        conversationId,
        history.map(m => ({ role: m.role, content: m.content })),
      );
      setMessages([...history, { role: 'assistant', content: reply.answer || '…' }]);
    } catch (e) {
      const message = e instanceof ApiError ? e.message : 'Sara trenutno nije dostupna.';
      setMessages(history);
      setError(message);
    } finally {
      setBusy(false);
      requestAnimationFrame(() => scrollRef.current?.scrollToEnd({ animated: true }));
    }
  };

  const styles = StyleSheet.create({
    screen: { flex: 1, backgroundColor: colors.background },
    header: { paddingHorizontal: 16, paddingBottom: 10, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: colors.separator ?? colors.muted + '33' },
    title: { color: colors.text, fontSize: 22, fontWeight: '800' },
    headerSub: { color: colors.muted, fontSize: 13, marginTop: 1 },
    list: { padding: 16, gap: 10 },
    empty: { color: colors.muted, textAlign: 'center', marginTop: 48, fontSize: 15, lineHeight: 22 },
    row: { flexDirection: 'row' },
    bubble: { maxWidth: '86%', borderRadius: 18, paddingHorizontal: 14, paddingVertical: 10 },
    user: { backgroundColor: colors.blue, alignSelf: 'flex-end', borderBottomRightRadius: 6 },
    assistant: { backgroundColor: colors.card, alignSelf: 'flex-start', borderBottomLeftRadius: 6 },
    userText: { color: '#fff', fontSize: 15, lineHeight: 21 },
    assistantText: { color: colors.text, fontSize: 15, lineHeight: 21 },
    composer: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, padding: 10, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.separator ?? colors.muted + '33' },
    input: { flex: 1, maxHeight: 120, backgroundColor: colors.card, borderRadius: 20, paddingHorizontal: 16, paddingVertical: 10, color: colors.text, fontSize: 15 },
    sendBtn: { width: 42, height: 42, borderRadius: 21, alignItems: 'center', justifyContent: 'center' },
    err: { color: colors.red, fontSize: 13, paddingHorizontal: 16, paddingBottom: 6 },
  });

  const canSend = input.trim().length > 0 && !busy;

  return (
    <KeyboardAvoidingView style={styles.screen} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <View style={[styles.header, { paddingTop: insets.top + 12 }]}>
        <Text style={styles.title}>Sara AI</Text>
        <Text style={styles.headerSub}>Poslovni asistent za Pantheon podatke</Text>
      </View>

      <ScrollView ref={scrollRef} style={{ flex: 1 }} contentContainerStyle={styles.list}>
        {messages.length === 0 ? (
          <Text style={styles.empty}>Pitajte Saru o prodaji, kupcima,{'\n'}narudžbama ili nalozima.</Text>
        ) : (
          messages.map((m, i) => (
            <View key={i} style={styles.row}>
              <View style={[styles.bubble, m.role === 'user' ? styles.user : styles.assistant]}>
                {m.pending ? (
                  <ActivityIndicator color={colors.muted} />
                ) : (
                  <Text style={m.role === 'user' ? styles.userText : styles.assistantText}>{m.content}</Text>
                )}
              </View>
            </View>
          ))
        )}
      </ScrollView>

      {error ? <Text style={styles.err}>{error}</Text> : null}

      <View style={[styles.composer, { paddingBottom: Math.max(insets.bottom, 10) }]}>
        <TextInput
          style={styles.input}
          placeholder="Napišite poruku…"
          placeholderTextColor={colors.muted}
          value={input}
          onChangeText={setInput}
          multiline
          onSubmitEditing={() => void send()}
          editable={!busy}
        />
        <Pressable
          onPress={() => void send()}
          disabled={!canSend}
          style={[styles.sendBtn, { backgroundColor: canSend ? colors.blue : colors.card }]}
        >
          <SendHorizontal size={20} color={canSend ? '#fff' : colors.muted} />
        </Pressable>
      </View>
    </KeyboardAvoidingView>
  );
}

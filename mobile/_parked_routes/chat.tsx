import { useLocalSearchParams } from 'expo-router';
import { MarkChat } from '@/components/mark/MarkChat';

export default function ChatScreen() {
  const { seed } = useLocalSearchParams<{ seed?: string }>();
  return <MarkChat initialDraft={seed} />;
}

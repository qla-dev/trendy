import { useCallback, useState } from 'react';
import { AppState } from 'react-native';
import { useFocusEffect } from 'expo-router';
import { readLearningProgress, subscribeToLearningProgress } from '@/stores/learningActivity';

export function useLearningProgressSnapshot() {
  const [progress, setProgress] = useState(readLearningProgress);
  useFocusEffect(useCallback(() => {
    const refresh = () => setProgress(readLearningProgress());
    refresh();
    const appState = AppState.addEventListener('change', state => { if (state === 'active') refresh(); });
    const activity = subscribeToLearningProgress(refresh);
    return () => { appState.remove(); activity.remove(); };
  }, []));
  return progress;
}

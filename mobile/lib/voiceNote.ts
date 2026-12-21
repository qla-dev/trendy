import { useCallback, useEffect, useRef, useState } from 'react';
import { Platform } from 'react-native';
import { RecordingPresets, requestRecordingPermissionsAsync, setAudioModeAsync, useAudioRecorder } from 'expo-audio';
import { File } from 'expo-file-system';
import { useSharedValue, type SharedValue } from 'react-native-reanimated';
import i18n from '@/i18n';
import { Mark } from '@/services/mark';

type VoiceNoteState = 'idle' | 'starting' | 'recording' | 'sending';

export type VoiceNote = {
  state: VoiceNoteState;
  level: SharedValue<number>;
  start: () => void;
  stop: () => void;
  send: () => void;
  cancel: () => void;
};

type Recording = { cancelled: boolean; started: boolean; stop?: Promise<string | null> };

const MAX_RECORDING_MS = 60_000;
const WEB_FORMATS: Record<string, string> = { webm: 'webm', mp4: 'mp4', ogg: 'ogg' };

async function readRecording(uri: string) {
  if (Platform.OS !== 'web') return { audio: await new File(uri).base64(), format: 'm4a' };

  const blob = await (await fetch(uri)).blob();
  const subtype = (blob.type.split(';')[0] ?? '').split('/')[1];
  const format = WEB_FORMATS[subtype];
  if (!format) throw new Error(i18n.t('voice.unsupportedRecording'));
  const dataUrl = await new Promise<string>((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result));
    reader.onerror = () => reject(reader.error);
    reader.readAsDataURL(blob);
  });
  return { audio: dataUrl.slice(dataUrl.indexOf(',') + 1), format };
}

function discard(uri: string | null) {
  if (!uri) return;
  try {
    if (Platform.OS === 'web') URL.revokeObjectURL(uri);
    else new File(uri).delete();
  } catch { /* The recorder or the OS may already have removed the file. */ }
}

export function useVoiceNote({ onText, onError }: {
  onText: (text: string, send: boolean) => void;
  onError: (message: string) => void;
}): VoiceNote {
  const recorder = useAudioRecorder({ ...RecordingPresets.HIGH_QUALITY, isMeteringEnabled: true });
  const level = useSharedValue(0);
  const [state, setState] = useState<VoiceNoteState>('idle');
  const active = useRef<Recording | null>(null);
  const mounted = useRef(true);
  const cap = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  const meter = useRef<ReturnType<typeof setInterval> | undefined>(undefined);
  const callbacks = useRef({ onText, onError });
  callbacks.current = { onText, onError };

  const stop = useCallback((recording: Recording) => {
    clearTimeout(cap.current);
    clearInterval(meter.current);
    level.value = 0;
    recording.stop ??= (async () => {
      try {
        await recorder.stop();
        return recorder.uri;
      } finally {
        await setAudioModeAsync({ allowsRecording: false, playsInSilentMode: true }).catch(() => {});
      }
    })();
    return recording.stop;
  }, [level, recorder]);

  const reset = useCallback((recording: Recording) => {
    if (active.current !== recording) return;
    active.current = null;
    if (mounted.current) setState('idle');
  }, []);

  const finish = useCallback(async (send: boolean) => {
    const recording = active.current;
    if (!recording?.started || recording.cancelled || recording.stop) return;
    setState('sending');
    let uri: string | null = null;
    try {
      uri = await stop(recording);
      if (recording.cancelled) return;
      if (!uri) throw new Error(i18n.t('voice.noRecording'));
      const { audio, format } = await readRecording(uri);
      if (recording.cancelled) return;
      const { text } = await Mark.transcribe(audio, format);
      if (recording.cancelled) return;
      if (!text.trim()) throw new Error(i18n.t('voice.noSpeech'));
      callbacks.current.onText(text.trim(), send);
    } catch (e) {
      if (!recording.cancelled) callbacks.current.onError((e as Error).message);
    } finally {
      discard(uri);
      reset(recording);
    }
  }, [reset, stop]);

  const cancel = useCallback(() => {
    const recording = active.current;
    if (!recording || recording.cancelled) return;
    recording.cancelled = true;
    // A permission/prepare operation still in progress releases its own resources.
    if (recording.started && !recording.stop) {
      if (mounted.current) setState('sending');
      void stop(recording).then(discard, () => {}).finally(() => reset(recording));
    }
  }, [reset, stop]);

  useEffect(() => {
    mounted.current = true;
    return () => { mounted.current = false; cancel(); };
  }, [cancel]);

  const start = async () => {
    if (active.current) return;
    const recording: Recording = { cancelled: false, started: false };
    active.current = recording;
    setState('starting');
    let audioModeSet = false;
    try {
      const { granted } = await requestRecordingPermissionsAsync();
      if (recording.cancelled) return;
      if (!granted) throw new Error(i18n.t('voice.microphoneRequired'));
      await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
      audioModeSet = true;
      if (recording.cancelled) return;
      await recorder.prepareToRecordAsync();
      // Start and immediately stop a prepared recorder if focus changed during preparation.
      recorder.record();
      recording.started = true;
      if (recording.cancelled) {
        discard(await stop(recording));
        return;
      }
      meter.current = setInterval(() => {
        try {
          const db = recorder.getStatus().metering ?? -55;
          level.value = Math.min(1, Math.max(0, (db + 55) / 55)) ** 0.7;
        } catch { level.value = 0; }
      }, 90);
      cap.current = setTimeout(() => { void finish(false); }, MAX_RECORDING_MS);
      setState('recording');
    } catch (e) {
      if (!recording.cancelled) callbacks.current.onError((e as Error).message);
    } finally {
      if (!recording.started || recording.cancelled) {
        if (audioModeSet && !recording.stop) await setAudioModeAsync({ allowsRecording: false, playsInSilentMode: true }).catch(() => {});
        reset(recording);
      }
    }
  };

  return {
    state,
    level,
    start: () => { void start(); },
    stop: () => { void finish(false); },
    send: () => { void finish(true); },
    cancel,
  };
}

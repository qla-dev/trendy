import { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, StyleProp, Text, TextStyle } from 'react-native';

/**
 * Types its text out as it arrives, the way Lena's chat does.
 *
 * Reduce Motion turns it off outright and prints the whole line. An animation that cannot be
 * skipped is a wait, and someone who has asked the system to stop animating things has said they
 * do not want to wait for text to arrive.
 */
export function TypingText({ text, style, speed = 22, startDelay = 250, onDone }: {
  text: string;
  style?: StyleProp<TextStyle>;
  /** Milliseconds between characters. */
  speed?: number;
  startDelay?: number;
  /** Fired once the whole line is on screen — including when Reduce Motion skipped the typing. */
  onDone?: () => void;
}) {
  const [shown, setShown] = useState('');
  const [instant, setInstant] = useState(false);

  // Held in a ref because callers pass a fresh arrow on every render, and a changing callback in
  // the deps below would restart the typing from the first character each time.
  const done = useRef(onDone);
  useEffect(() => { done.current = onDone; });

  useEffect(() => {
    let alive = true;
    void AccessibilityInfo.isReduceMotionEnabled().then(on => { if (alive) setInstant(on); });
    const subscription = AccessibilityInfo.addEventListener('reduceMotionChanged', setInstant);

    return () => { alive = false; subscription.remove(); };
  }, []);

  useEffect(() => {
    if (instant || !text) {
      setShown(text);
      done.current?.();

      return;
    }

    setShown('');
    const tick = Math.max(speed, 16);
    const characters = text[Symbol.iterator]();
    let end = 0;
    const reveal = () => {
      const next = characters.next();
      if (next.done) {
        done.current?.();
        return;
      }
      end += next.value.length;
      setShown(text.slice(0, end));
      timer = end < text.length ? setTimeout(reveal, tick) : setTimeout(() => done.current?.(), 60);
    };
    let timer = setTimeout(reveal, startDelay + tick);

    return () => clearTimeout(timer);
  }, [text, instant, speed, startDelay]);

  return (
    // The full line is what screen readers get; the animation is decoration over it.
    <Text style={style} accessibilityLabel={text}>{shown}</Text>
  );
}

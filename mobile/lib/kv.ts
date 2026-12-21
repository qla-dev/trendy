import { createMMKV } from 'react-native-mmkv';

/**
 * Synchronous key/value store. On native this is MMKV (the reads happen during render, so an
 * async store would flash wrong UI). The web build resolves `kv.web.ts` instead, which backs the
 * same interface with `localStorage`, so MMKV's native module is never loaded in the browser.
 */
export type KV = {
  getString(key: string): string | undefined;
  getBoolean(key: string): boolean | undefined;
  getNumber(key: string): number | undefined;
  addOnValueChangedListener(listener: (key: string) => void): { remove(): void };
  set(key: string, value: string | boolean | number): void;
  remove(key: string): void;
  getAllKeys(): string[];
};

export function createKV(id: string): KV {
  return createMMKV({ id }) as unknown as KV;
}

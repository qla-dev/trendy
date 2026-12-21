import type { KV } from './kv';

/**
 * Web implementation of the sync KV store. `localStorage` is synchronous, so it matches MMKV's
 * contract without a native module. Keys are namespaced by store id so the separate MMKV ids
 * (`abc-doctor`, `abc-doctor-prefs`, `conversation-preferences`) stay isolated in one localStorage.
 */
export type { KV } from './kv';

const listeners = new Map<string, Set<(key: string) => void>>();

export function createKV(id: string): KV {
  const prefix = `${id}:`;
  const safe = typeof localStorage !== 'undefined';

  return {
    getString(key) {
      if (!safe) return undefined;
      const value = localStorage.getItem(prefix + key);
      return value === null ? undefined : value;
    },
    getBoolean(key) {
      if (!safe) return undefined;
      const value = localStorage.getItem(prefix + key);
      return value === null ? undefined : value === 'true';
    },
    getNumber(key) {
      const value = safe ? localStorage.getItem(prefix + key) : null;
      return value !== null && Number.isFinite(Number(value)) ? Number(value) : undefined;
    },
    addOnValueChangedListener(listener) {
      const group = listeners.get(id) ?? new Set();
      listeners.set(id, group);
      group.add(listener);
      return { remove: () => { group.delete(listener); } };
    },
    set(key, value) {
      if (!safe) return;
      localStorage.setItem(prefix + key, String(value));
      listeners.get(id)?.forEach(listener => listener(key));
    },
    remove(key) {
      if (!safe) return;
      localStorage.removeItem(prefix + key);
      listeners.get(id)?.forEach(listener => listener(key));
    },
    getAllKeys() {
      if (!safe) return [];
      const keys: string[] = [];
      for (let i = 0; i < localStorage.length; i++) {
        const k = localStorage.key(i);
        if (k && k.startsWith(prefix)) keys.push(k.slice(prefix.length));
      }
      return keys;
    },
  };
}

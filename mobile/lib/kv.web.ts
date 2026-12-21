import type { KV } from './kv';

/**
 * Web implementation of the sync KV store. `localStorage` is synchronous, so it matches MMKV's
 * contract without a native module. Keys are namespaced by store id so the separate MMKV ids
 * (`abc-doctor`, `abc-doctor-prefs`, `conversation-preferences`) stay isolated in one localStorage.
 */
export type { KV } from './kv';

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
    set(key, value) {
      if (safe) localStorage.setItem(prefix + key, String(value));
    },
    remove(key) {
      if (safe) localStorage.removeItem(prefix + key);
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

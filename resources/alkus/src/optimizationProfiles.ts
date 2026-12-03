import { useEffect, useState } from 'react';

type Profiles = Record<string, {
  supplier: string; aliases: string[]; samples: string; focus: string; rules: string[];
}>;

let cached: Profiles | undefined;
let request: Promise<Profiles> | undefined;

export function loadOptimizationProfiles() {
  return request ??= import('../invoice-optimizations.json').then(({ default: catalog }) => {
    cached = catalog;
    return catalog;
  }).catch((error) => {
    request = undefined;
    throw error;
  });
}

export function useOptimizationProfiles(enabled = true) {
  const [profiles, setProfiles] = useState(cached);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    if (!enabled || profiles) return;
    let active = true;
    setFailed(false);
    loadOptimizationProfiles().then((catalog) => { if (active) setProfiles(catalog); })
      .catch(() => { if (active) setFailed(true); });

    return () => { active = false; };
  }, [enabled, profiles]);

  return { profiles, failed, loading: enabled && !profiles && !failed };
}

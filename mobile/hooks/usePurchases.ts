import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';
import { useLanguage } from '@/context/LanguageContext';
import { localeFor } from '@/lib/dateLabel';
import { getStorePrices, fetchPurchaseState, type StorePrices, type PurchaseState } from '@/lib/purchases';

export function useStorePrices() {
  const { language } = useLanguage();
  const locale = localeFor(language);
  return useQuery<StorePrices>({
    queryKey: ['storePrices', locale],
    queryFn: () => getStorePrices(locale),
    staleTime: 15 * 60_000,
    retry: 1,
  });
}

export function usePurchaseState() {
  return useQuery<PurchaseState>({
    queryKey: ['purchaseState'],
    queryFn: fetchPurchaseState,
    staleTime: 30_000,
    refetchInterval: query => {
      const daily = query.state.data?.daily_messages;
      return daily?.limit ? Math.max(5_000, Date.parse(daily.resets_at) - Date.now() + 1000) : false;
    },
  });
}

export function activeSubscriptionTier(state: PurchaseState | undefined) {
  if (state?.subscription_expires_at && Date.parse(state.subscription_expires_at) <= Date.now()) return null;
  return state?.subscription_tier ?? null;
}

export function useInvalidatePurchaseState() {
  const qc = useQueryClient();
  return useCallback(() => qc.invalidateQueries({ queryKey: ['purchaseState'] }), [qc]);
}

export function priceLabel(prices: StorePrices | undefined, productId: string, listPrice: number, locale: string): string {
  if (prices?.[productId]) return prices[productId];
  return new Intl.NumberFormat(locale, { style: 'currency', currency: 'USD' }).format(listPrice);
}

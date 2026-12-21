import { useEffect, useState } from 'react';
import { useRootNavigationState, useRouter } from 'expo-router';
import * as Linking from 'expo-linking';

export function useVoucherLink(signedIn: boolean) {
  const [pendingCode, setPendingCode] = useState<string | null>(null);
  const router = useRouter();
  const navigationReady = Boolean(useRootNavigationState()?.key);

  useEffect(() => {
    let active = true;
    const accept = (url: string | null) => {
      if (!active || !url) return;
      const { scheme, hostname, path, queryParams } = Linking.parse(url);
      const isVoucher = (hostname === 'voucher' && !path) || (!hostname && path === 'voucher');
      const code = queryParams?.code;
      if (scheme !== 'abcdoctor' || !isVoucher || typeof code !== 'string' || !/^[a-f0-9]{24}$/i.test(code)) return;
      setPendingCode(code);
    };
    void Linking.getInitialURL().then(accept).catch(() => {});
    const subscription = Linking.addEventListener('url', ({ url }) => accept(url));
    return () => { active = false; subscription.remove(); };
  }, []);

  useEffect(() => {
    if (!signedIn || !navigationReady || pendingCode === null) return;
    router.navigate({ pathname: '/voucher', params: { code: pendingCode } });
    setPendingCode(null);
  }, [navigationReady, pendingCode, router, signedIn]);
}

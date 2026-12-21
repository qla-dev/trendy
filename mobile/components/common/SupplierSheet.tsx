import { useCallback, useEffect, useMemo, useRef, useState, type PropsWithChildren } from 'react';
import { BackHandler, Keyboard, Platform, Pressable, StyleSheet, Text, View } from 'react-native';
import { BottomSheetBackdrop, BottomSheetFlatList, BottomSheetModal, type BottomSheetBackdropProps } from '@gorhom/bottom-sheet';
import { FullWindowOverlay } from 'react-native-screens';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Check, X } from 'lucide-react-native';
import { matchesCatalogSearch } from '@/lib/catalogSearch';
import { useTheme } from '@/theme/ThemeProvider';
import { CatalogSearchField } from './CatalogSearchField';
import { HeaderCircleButton } from './HeaderCircleButton';

const sheetContainer = Platform.OS === 'ios'
  ? ({ children }: PropsWithChildren) => <FullWindowOverlay>{children}</FullWindowOverlay>
  : undefined;
const snapPoints = ['80%'];

export function SupplierSheet({ suppliers, selected, onSelect, onDismiss }: {
  suppliers: string[];
  selected?: string;
  onSelect: (supplier?: string) => void;
  onDismiss: () => void;
}) {
  const sheet = useRef<BottomSheetModal>(null);
  const { colors, resolvedMode } = useTheme();
  const insets = useSafeAreaInsets();
  const [query, setQuery] = useState('');
  const rows = useMemo(() => ['', ...suppliers.filter(name => name && matchesCatalogSearch(query, name))], [query, suppliers]);
  const dismiss = useCallback(() => {
    Keyboard.dismiss();
    sheet.current?.dismiss();
  }, []);
  useEffect(() => {
    sheet.current?.present();
    if (Platform.OS !== 'android') return;
    const back = BackHandler.addEventListener('hardwareBackPress', () => { dismiss(); return true; });
    return () => back.remove();
  }, [dismiss]);
  const backdrop = useCallback((props: BottomSheetBackdropProps) => (
    <BottomSheetBackdrop {...props} appearsOnIndex={0} disappearsOnIndex={-1}
      opacity={resolvedMode === 'dark' ? 0.7 : 0.5} pressBehavior="close" />
  ), [resolvedMode]);

  return (
    <BottomSheetModal ref={sheet} containerComponent={sheetContainer} backdropComponent={backdrop}
      snapPoints={snapPoints} enableDynamicSizing={false} enablePanDownToClose
      topInset={insets.top} bottomInset={0} keyboardBlurBehavior="restore" enableBlurKeyboardOnGesture
      backgroundStyle={{ backgroundColor: colors.card }} handleIndicatorStyle={{ backgroundColor: colors.muted }}
      onDismiss={onDismiss}>
      <View style={styles.header}>
        <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>Dobavljači</Text>
        <HeaderCircleButton accessibilityLabel="Zatvori" onPress={dismiss}>
          <X size={22} color={colors.text} />
        </HeaderCircleButton>
      </View>
      <CatalogSearchField rounded inBottomSheet value={query} onChangeText={setQuery} placeholder="Pretraži dobavljače" />
      <BottomSheetFlatList<string> data={rows} keyExtractor={name => 'supplier:' + name}
        keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: insets.bottom + 16 }}
        renderItem={({ item }) => {
          const checked = (selected ?? '') === item;
          return (
            <Pressable accessibilityRole="button" accessibilityState={{ selected: checked }}
              onPress={() => { onSelect(item || undefined); dismiss(); }}
              style={[styles.row, { borderBottomColor: colors.separator }]}>
              <Text style={[styles.name, { color: checked ? colors.blue : colors.text }]}>{item || 'Sve'}</Text>
              {checked && <Check size={18} color={colors.blue} />}
            </Pressable>
          );
        }}
      />
    </BottomSheetModal>
  );
}

const styles = StyleSheet.create({
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 12 },
  title: { fontSize: 19, fontWeight: '800', letterSpacing: -0.3 },
  row: { flexDirection: 'row', alignItems: 'center', minHeight: 48, gap: 12, borderBottomWidth: StyleSheet.hairlineWidth },
  name: { flex: 1, fontSize: 15, paddingVertical: 10 },
});

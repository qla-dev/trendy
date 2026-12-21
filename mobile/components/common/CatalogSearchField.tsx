import { useState } from 'react';
import { Keyboard, Platform, Pressable, StyleSheet, TextInput, View } from 'react-native';
import { BottomSheetTextInput } from '@gorhom/bottom-sheet';
import * as Haptics from 'expo-haptics';
import { Search, X } from 'lucide-react-native';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import { GlassPanel } from './GlassPanel';

export function CatalogSearchField({ value, onChangeText, placeholder, rounded = false, inBottomSheet = false }: {
  value: string;
  onChangeText: (value: string) => void;
  placeholder: string;
  rounded?: boolean;
  inBottomSheet?: boolean;
}) {
  const Input = inBottomSheet && Platform.OS !== 'web' ? BottomSheetTextInput : TextInput;
  const { t } = useLanguage();
  const { colors } = useTheme();
  const [focused, setFocused] = useState(false);

  return (
    <GlassPanel interactive radius={rounded ? 24 : 10} fallbackColor={colors.card} style={styles.field}>
      <View style={[styles.row, rounded && styles.rounded, { borderColor: focused ? colors.blue : 'transparent' }]}>
        <Search size={18} color={colors.muted} />
        <Input
          value={value}
          onChangeText={onChangeText}
          placeholder={placeholder}
          accessibilityLabel={placeholder}
          placeholderTextColor={colors.muted}
          onFocus={() => setFocused(true)}
          onBlur={() => setFocused(false)}
          returnKeyType="search"
          autoCapitalize="none"
          autoCorrect={false}
          clearButtonMode="never"
          selectionColor={colors.blue}
          onSubmitEditing={() => Keyboard.dismiss()}
          style={[styles.input, rounded && styles.roundedInput, { color: colors.text }]}
        />
        {value ? (
          <Pressable
            onPress={() => {
              void Haptics.selectionAsync().catch(() => {});
              onChangeText('');
              Keyboard.dismiss();
            }}
            accessibilityRole="button" accessibilityLabel={t('ai.clearSearch')} hitSlop={10}>
            <X size={18} color={colors.muted} />
          </Pressable>
        ) : null}
      </View>
    </GlassPanel>
  );
}

const styles = StyleSheet.create({
  field: { marginHorizontal: 16, marginBottom: 12 },
  row: { minHeight: 43, flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 12, borderRadius: 10, borderWidth: 1 },
  rounded: { minHeight: 48, borderRadius: 24, paddingHorizontal: 16, gap: 10 },
  roundedInput: { height: 46, paddingBottom: 0, outlineColor: 'transparent', outlineStyle: 'solid', outlineWidth: 0 },
  input: { flex: 1, minWidth: 0, height: 23, fontSize: 16, paddingTop: 0, paddingBottom: 2, paddingHorizontal: 0, includeFontPadding: false },
});

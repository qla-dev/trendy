import { useContext } from 'react';
import { Platform } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { NativeStackHeaderProps } from 'expo-router';
import { Header } from 'expo-router/build/react-navigation/elements/Header/Header';
import { ScreenPresentationContext } from 'expo-router/build/react-navigation/native-stack/utils/ScreenPresentationContext';
import { HEADER_CIRCLE_SIZE } from '@/components/common/HeaderCircleButton';

const usesSystemGlass = Platform.OS === 'ios' && Number.parseInt(String(Platform.Version), 10) >= 26;
const HEADER_HEIGHT = HEADER_CIRCLE_SIZE + 2 * 12;
const HEADER_EDGE_INSET = 16;

function PlainStackHeader({ back, options, route }: NativeStackHeaderProps) {
  const insets = useSafeAreaInsets();
  const presentation = useContext(ScreenPresentationContext) ?? options.presentation;
  const modal = presentation === 'modal' || presentation === 'formSheet' || presentation === 'pageSheet';
  const topInset = modal ? 0 : insets.top;
  const title = typeof options.headerTitle === 'string' ? options.headerTitle : options.title ?? route.name;
  return (
    <Header
      back={back}
      modal={modal}
      headerStatusBarHeight={topInset}
      title={title}
      headerTitle={options.headerTitle}
      headerTitleAlign={options.headerTitleAlign}
      headerTitleStyle={options.headerTitleStyle}
      headerTintColor={options.headerTintColor}
      headerStyle={[options.headerStyle, { height: HEADER_HEIGHT + topInset }]}
      headerShadowVisible={options.headerShadowVisible}
      headerBackButtonDisplayMode="minimal"
      headerLeft={props => options.headerLeft?.(props)}
      headerLeftContainerStyle={{ paddingStart: HEADER_EDGE_INSET }}
      headerRight={props => options.headerRight?.(props)}
      headerRightContainerStyle={{ paddingEnd: HEADER_EDGE_INSET }}
    />
  );
}

function renderPlainStackHeader(props: NativeStackHeaderProps) {
  return <PlainStackHeader {...props} />;
}

// UIKit applies glass to native bar items even if their content is a React view.
export function plainStackHeaderWhenGlassOff(glassActive: boolean) {
  return usesSystemGlass && !glassActive ? renderPlainStackHeader : undefined;
}

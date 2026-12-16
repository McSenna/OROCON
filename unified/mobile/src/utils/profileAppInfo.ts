import Constants from 'expo-constants';
import { requireOptionalNativeModule } from 'expo';
import { Platform } from 'react-native';

type ApplicationMetadata = {
  applicationId?: string;
  nativeApplicationVersion?: string;
  nativeBuildVersion?: string;
};

const text = (value: unknown) => typeof value === 'string' && value.trim() ? value.trim() : null;

/** Never substitute an Expo Go or remotely configured version for the installed binary. */
export function profileAppInfo() {
  const configurationVersion = text(Constants.expoConfig?.version);
  const unknown = { installedVersion: null, buildVersion: null, configurationVersion };
  if (Constants.executionEnvironment === 'storeClient' || Platform.OS === 'web') return unknown;
  const expectedId = Platform.OS === 'android'
    ? Constants.expoConfig?.android?.package
    : Constants.expoConfig?.ios?.bundleIdentifier;
  try {
    const native = requireOptionalNativeModule<ApplicationMetadata>('ExpoApplication');
    if (!expectedId || native?.applicationId !== expectedId) return unknown;
    return { installedVersion: text(native.nativeApplicationVersion), buildVersion: text(native.nativeBuildVersion), configurationVersion };
  } catch {
    return unknown;
  }
}

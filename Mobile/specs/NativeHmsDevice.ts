import type { TurboModule } from 'react-native';
import { TurboModuleRegistry } from 'react-native';

export interface Spec extends TurboModule {
  getVersionName(): string;
  getVersionCode(): number;

  // Values are encrypted with a key that never leaves the device.
  getSecret(key: string): Promise<string | null>;
  setSecret(key: string, value: string): Promise<void>;
  removeSecret(key: string): Promise<void>;

  // Downloads a release APK, checks its SHA-256, then opens Android's installer.
  installUpdate(url: string, sha256: string): Promise<void>;
}

export default TurboModuleRegistry.getEnforcing<Spec>('HmsDevice');

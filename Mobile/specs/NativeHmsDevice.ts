import type { TurboModule } from 'react-native';
import { TurboModuleRegistry } from 'react-native';

export interface Spec extends TurboModule {
  getVersionName(): string;
  getVersionCode(): number;

  // Values are encrypted with a key that never leaves the device.
  getSecret(key: string): Promise<string | null>;
  setSecret(key: string, value: string): Promise<void>;
  removeSecret(key: string): Promise<void>;

  // Opens Google's QR scanner. Resolves with the code's text, or null if cancelled.
  scanQr(): Promise<string | null>;
  // Opens the camera. Resolves with a smaller JPEG's file:// URI, or null if cancelled.
  takePhoto(): Promise<string | null>;
  // Deletes the photos this app saved on the device.
  clearPhotos(): Promise<void>;

  // Plays the notification sound and vibrates.
  alert(): void;
  // Keeps the screen on (during a shift) and dims it when idle.
  setScreen(keepOn: boolean, dim: boolean): void;
  // Turns the screen off to save battery (kiosk: the power button opens the app again).
  sleepNow(): void;

  // Kiosk mode. State is JSON: {owner, on, locked, home}.
  getKioskState(): Promise<string>;
  // Resolves "locked" (full kiosk) or "home" (test mode: set this app as the Home app).
  startKiosk(): Promise<string>;
  // These check the kiosk password: "ok", "wrong:<tries left>" or "locked:<seconds>".
  exitKiosk(password: string): Promise<string>;
  // Remove kiosk checks the administrator password instead.
  removeKiosk(password: string): Promise<string>;
  changeKioskPassword(current: string, next: string): Promise<string>;

  // Downloads a release APK, checks its SHA-256, then opens Android's installer.
  installUpdate(url: string, sha256: string): Promise<void>;
}

export default TurboModuleRegistry.getEnforcing<Spec>('HmsDevice');

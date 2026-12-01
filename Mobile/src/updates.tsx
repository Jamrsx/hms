import { useCallback, useEffect, useState } from 'react';
import { AppState, Text, View } from 'react-native';
import HmsDevice from '../specs/NativeHmsDevice';
import { Button, Message, styles } from './ui';

const LATEST_URL =
  'https://github.com/Jamrsx/hms-releases/releases/latest/download/latest-test.json';
const CHECK_EVERY_MS = 6 * 60 * 60 * 1000;

type Release = {
  versionCode: number;
  version: string;
  notes: string;
  url: string;
  sha256: string;
};

export const currentVersion = HmsDevice.getVersionName();

async function fetchLatest(): Promise<Release | null> {
  // The time stops Android from reusing an old copy.
  const response = await fetch(`${LATEST_URL}?t=${Date.now()}`, {
    headers: { 'Cache-Control': 'no-cache' },
  });

  if (!response.ok) {
    throw new Error('Update check failed');
  }

  const release = (await response.json()) as Release;

  return release.versionCode > HmsDevice.getVersionCode() ? release : null;
}

/** Checks when the app opens, when it comes back, and when the user asks. */
export function Updates() {
  const [release, setRelease] = useState<Release | null>(null);
  const [busy, setBusy] = useState<'checking' | 'downloading' | null>(null);
  const [message, setMessage] = useState<{
    text: string;
    error: boolean;
  } | null>(null);

  const check = useCallback(async (asked: boolean) => {
    if (asked) {
      setBusy('checking');
      setMessage(null);
    }

    try {
      const latest = await fetchLatest();
      setRelease(latest);

      if (asked && !latest) {
        setMessage({ text: 'You have the newest version.', error: false });
      }
    } catch {
      if (asked) {
        setMessage({
          text: "Couldn't check for updates. Check the internet and try again.",
          error: true,
        });
      }
    } finally {
      if (asked) {
        setBusy(null);
      }
    }
  }, []);

  useEffect(() => {
    let lastCheck = Date.now();
    check(false);

    const subscription = AppState.addEventListener('change', state => {
      if (state === 'active' && Date.now() - lastCheck > CHECK_EVERY_MS) {
        lastCheck = Date.now();
        check(false);
      }
    });

    return () => subscription.remove();
  }, [check]);

  const update = async () => {
    if (!release) {
      return;
    }

    setBusy('downloading');
    setMessage(null);

    try {
      await HmsDevice.installUpdate(release.url, release.sha256);
      setMessage({
        text: 'Downloaded. Tap Install or Update when Android asks.',
        error: false,
      });
    } catch (error) {
      setMessage({ text: (error as Error).message, error: true });
    } finally {
      setBusy(null);
    }
  };

  return (
    <View style={release ? styles.card : styles.updateRow}>
      {release ? (
        <>
          <Text style={styles.subtitle}>
            Version {release.version} is available
          </Text>
          <Text style={styles.body}>{release.notes}</Text>
          <Button
            title={busy === 'downloading' ? 'Downloading…' : 'Update'}
            onPress={update}
            busy={busy !== null}
          />
        </>
      ) : (
        <Button
          title={busy === 'checking' ? 'Checking…' : 'Check for updates'}
          onPress={() => check(true)}
          busy={busy !== null}
          plain
        />
      )}
      {message && <Message text={message.text} error={message.error} />}
      <Text style={styles.small}>HMS Test {currentVersion}</Text>
    </View>
  );
}

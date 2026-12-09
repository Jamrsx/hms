import { useCallback, useEffect, useState } from 'react';
import {
  KeyboardAvoidingView,
  Modal,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import HmsDevice from '../specs/NativeHmsDevice';
import {
  Button,
  Card,
  colors,
  Eyebrow,
  Field,
  Message,
  styles,
  Tag,
} from './ui';

type State = { on: boolean };

type Step = null | 'exit' | 'change';

/** "ok" stays as is; a refusal becomes a sentence the person can act on. */
function refusal(result: string): string | null {
  if (result === 'ok') {
    return null;
  }

  const [kind, value] = result.split(':');

  return kind === 'locked'
    ? `Too many wrong tries. Wait ${Math.ceil(
        Number(value) / 60,
      )} min, then try again.`
    : `Wrong password. ${value} ${value === '1' ? 'try' : 'tries'} left.`;
}

/**
 * Kiosk settings, protected by the kiosk password (it starts as "password"). Each device keeps its own
 * password, so it works without internet.
 */
export function KioskSettings({
  open,
  startStep = null,
  onClose,
}: {
  open: boolean;
  startStep?: Step;
  onClose: () => void;
}) {
  const insets = useSafeAreaInsets();
  const [state, setState] = useState<State | null>(null);
  const [step, setStep] = useState<Step>(null);
  const [password, setPassword] = useState('');
  const [next, setNext] = useState('');
  const [again, setAgain] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{
    text: string;
    error: boolean;
  } | null>(null);

  const refresh = useCallback(
    () => HmsDevice.getKioskState().then(json => setState(JSON.parse(json))),
    [],
  );

  useEffect(() => {
    if (open) {
      refresh();
      setStep(startStep);
    }
  }, [open, refresh, startStep]);

  const reset = () => {
    setStep(null);
    setPassword('');
    setNext('');
    setAgain('');
  };

  const close = () => {
    reset();
    setMessage(null);
    onClose();
  };

  const act = async (work: () => Promise<string | null>) => {
    setBusy(true);
    setMessage(null);

    try {
      const text = await work();

      if (text) {
        setMessage({ text, error: false });
      }
    } catch (error) {
      setMessage({ text: (error as Error).message, error: true });
    } finally {
      setBusy(false);
      refresh();
    }
  };

  const start = () =>
    act(async () => {
      const result = await HmsDevice.startKiosk();

      setTimeout(refresh, 1500);

      return result === 'pinned'
        ? 'Tap Got it on the Android prompt to pin the app.'
        : 'The app could not be pinned.';
    });

  const confirm = () =>
    act(async () => {
      if (step === 'change') {
        if (next.length < 6) {
          throw new Error('Use at least 6 characters for the new password.');
        }

        if (next !== again) {
          throw new Error("The new passwords don't match.");
        }
      }

      const result =
        step === 'exit'
          ? await HmsDevice.exitKiosk(password)
          : await HmsDevice.changeKioskPassword(password, next);
      const problem = refusal(result);

      if (problem) {
        throw new Error(problem);
      }

      const done =
        step === 'exit'
          ? 'The app is unpinned until someone pins it again.'
          : 'Kiosk password changed on this device.';
      reset();

      return done;
    });

  const mode = !state
    ? null
    : state.on
    ? { text: 'PINNED', tone: 'ready' as const }
    : { text: 'NOT PINNED', tone: 'neutral' as const };

  return (
    <Modal animationType="slide" onRequestClose={close} visible={open}>
      <View style={[local.page, { paddingTop: insets.top }]}>
        <View style={local.head}>
          <View style={styles.flex}>
            <Eyebrow>Settings</Eyebrow>
            <Text style={styles.title}>Kiosk mode</Text>
          </View>
          <Button title="Close" onPress={close} variant="ghost" small />
        </View>
        <KeyboardAvoidingView behavior="padding" style={styles.flex}>
          <ScrollView
            contentContainerStyle={[
              local.body,
              { paddingBottom: 24 + insets.bottom },
            ]}
            keyboardShouldPersistTaps="handled"
          >
            {message && <Message text={message.text} error={message.error} />}

            {step === null && (
              <Card>
                <View style={local.row}>
                  <Text style={[styles.subtitle, styles.flex]}>
                    This device
                  </Text>
                  {mode && <Tag text={mode.text} tone={mode.tone} />}
                </View>
                <Text style={styles.body}>
                  Pinning keeps this app on the screen. Unpinning it here needs
                  the kiosk password and works without internet.
                </Text>
                {!state?.on && (
                  <Button title="Pin app" onPress={start} busy={busy} />
                )}
                {state?.on && step === null && (
                  <Button
                    title="Unpin app"
                    onPress={() => setStep('exit')}
                    busy={busy}
                    plain
                  />
                )}
              </Card>
            )}

            {step === null && (
              <Card>
                <Text style={styles.subtitle}>Kiosk password</Text>
                <Text style={styles.body}>
                  Needed to unpin the app. It starts as "password": change it
                  before using the device.
                </Text>
                <Button
                  title="Change kiosk password"
                  onPress={() => setStep('change')}
                  busy={busy}
                  plain
                />
              </Card>
            )}

            {step !== null && (
              <Card>
                <Text style={styles.subtitle}>
                  {step === 'exit' ? 'Unpin app' : 'Change kiosk password'}
                </Text>
                <Field
                  label={
                    step === 'change'
                      ? 'Current kiosk password'
                      : 'Kiosk password'
                  }
                  password
                  autoFocus
                  onChangeText={setPassword}
                  value={password}
                />
                {step === 'change' && (
                  <>
                    <Field
                      label="New kiosk password"
                      password
                      onChangeText={setNext}
                      value={next}
                    />
                    <Field
                      label="New kiosk password again"
                      password
                      onChangeText={setAgain}
                      value={again}
                    />
                  </>
                )}
                <Button
                  title={busy ? 'Checking…' : 'Confirm'}
                  onPress={confirm}
                  busy={busy}
                  disabled={!password}
                />
                <Button title="Cancel" onPress={reset} variant="ghost" />
              </Card>
            )}
          </ScrollView>
        </KeyboardAvoidingView>
      </View>
    </Modal>
  );
}

const local = StyleSheet.create({
  page: { backgroundColor: colors.ground, flex: 1 },
  head: {
    alignItems: 'center',
    backgroundColor: colors.ivory,
    borderBottomColor: colors.line,
    borderBottomWidth: 1,
    flexDirection: 'row',
    gap: 12,
    padding: 16,
  },
  body: { gap: 14, padding: 16 },
  row: { alignItems: 'center', flexDirection: 'row', gap: 8 },
});

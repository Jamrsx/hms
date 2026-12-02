import { useState } from 'react';
import { Text, View } from 'react-native';
import type { Profile } from './api';
import { Button, Card, Eyebrow, Field, styles } from './ui';

type ScreenProps = { busy: boolean };

export function SetupScreen({
  busy,
  onSubmit,
}: ScreenProps & { onSubmit: (code: string) => void }) {
  const [code, setCode] = useState('');
  const digits = code.replace(/\D/g, '');

  return (
    <Card>
      <View style={styles.field}>
        <Eyebrow>First time on this device</Eyebrow>
        <Text style={styles.title}>Set up this device</Text>
        <Text style={styles.body}>
          Front Office opens Setup → Devices on the website and adds this
          device. Enter the 8-digit code they give you.
        </Text>
      </View>
      <Field
        label="Setup code"
        keyboardType="number-pad"
        maxLength={9}
        onChangeText={text => setCode(formatCode(text))}
        onSubmitEditing={() => onSubmit(digits)}
        placeholder="0000 0000"
        style={styles.codeInput}
        value={code}
      />
      <Button
        title={busy ? 'Setting up…' : 'Set up device'}
        onPress={() => onSubmit(digits)}
        busy={busy}
        disabled={digits.length !== 8}
      />
    </Card>
  );
}

export function LoginScreen({
  busy,
  onSubmit,
}: ScreenProps & { onSubmit: (email: string, password: string) => void }) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const submit = () => onSubmit(email.trim(), password);

  return (
    <Card>
      <View style={styles.field}>
        <Eyebrow>Housekeeping</Eyebrow>
        <Text style={styles.title}>Log in</Text>
      </View>
      <Field
        label="Email"
        autoComplete="email"
        keyboardType="email-address"
        onChangeText={setEmail}
        value={email}
      />
      <Field
        label="Password"
        password
        onChangeText={setPassword}
        onSubmitEditing={submit}
        value={password}
      />
      <Button
        title={busy ? 'Logging in…' : 'Log in'}
        onPress={submit}
        busy={busy}
        disabled={!email.trim() || !password}
      />
      <Text style={styles.small}>
        No account, or forgot your password? Ask your supervisor.
      </Text>
    </Card>
  );
}

export function PasswordScreen({
  busy,
  onSubmit,
  onLogout,
}: ScreenProps & {
  onSubmit: (password: string, confirmation: string) => void;
  onLogout: () => void;
}) {
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const submit = () => onSubmit(password, confirmation);

  return (
    <Card>
      <View style={styles.field}>
        <Eyebrow>One more step</Eyebrow>
        <Text style={styles.title}>Choose a new password</Text>
        <Text style={styles.body}>
          Use at least 8 characters. It can't be your temporary password.
        </Text>
      </View>
      <Field
        label="New password"
        password
        onChangeText={setPassword}
        value={password}
      />
      <Field
        label="New password again"
        password
        onChangeText={setConfirmation}
        onSubmitEditing={submit}
        value={confirmation}
      />
      <Button
        title={busy ? 'Saving…' : 'Save password'}
        onPress={submit}
        busy={busy}
        disabled={password.length < 8 || !confirmation}
      />
      <Button title="Log out" onPress={onLogout} busy={busy} variant="ghost" />
    </Card>
  );
}

/** Shown before the shift starts: rooms can only be assigned to people who are timed in. */
export function OffShiftScreen({
  busy,
  profile,
  onTimeIn,
}: ScreenProps & { profile: Profile; onTimeIn: () => void }) {
  return (
    <Card>
      <View style={styles.field}>
        <Eyebrow>{greeting()}</Eyebrow>
        <Text style={styles.title}>{profile.user.name}</Text>
        <Text style={styles.body}>
          Time in to start your shift. Your rooms appear here once you're
          assigned.
        </Text>
      </View>
      <Button
        title={busy ? 'Please wait…' : 'Time in'}
        onPress={onTimeIn}
        busy={busy}
      />
    </Card>
  );
}

function greeting(): string {
  const hour = new Date().getHours();

  return hour < 12
    ? 'Good morning'
    : hour < 18
    ? 'Good afternoon'
    : 'Good evening';
}

/** Adds the space while typing, so the code looks the same as on the website. */
function formatCode(text: string): string {
  return text
    .replace(/\D/g, '')
    .slice(0, 8)
    .replace(/^(\d{4})(\d)/, '$1 $2');
}

export function formatTime(value: string | null, timeZone: string): string {
  if (!value) {
    return '–';
  }

  return new Date(value).toLocaleTimeString('en-US', {
    timeZone,
    hour: 'numeric',
    minute: '2-digit',
  });
}

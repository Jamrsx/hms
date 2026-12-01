import { useState } from 'react';
import { Alert, Text, View } from 'react-native';
import type { Profile } from './api';
import { Button, Field, styles } from './ui';

type ScreenProps = { busy: boolean };

export function SetupScreen({
  busy,
  onSubmit,
}: ScreenProps & { onSubmit: (code: string) => void }) {
  const [code, setCode] = useState('');
  const digits = code.replace(/\D/g, '');

  return (
    <View style={styles.card}>
      <Text style={styles.title}>Set up this device</Text>
      <Text style={styles.body}>
        On the website, Front Office opens Setup, then Devices, and adds this
        device. Enter the 8-digit code here.
      </Text>
      <Field
        label="Setup code"
        keyboardType="number-pad"
        maxLength={9}
        onChangeText={text => setCode(formatCode(text))}
        onSubmitEditing={() => onSubmit(digits)}
        placeholder="0000 0000"
        style={[styles.input, styles.codeInput]}
        value={code}
      />
      <Button
        title={busy ? 'Setting up…' : 'Set up device'}
        onPress={() => onSubmit(digits)}
        busy={busy}
      />
    </View>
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
    <View style={styles.card}>
      <Text style={styles.title}>Log in</Text>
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
      />
      <Text style={styles.body}>
        No account, or forgot your password? Ask your supervisor.
      </Text>
    </View>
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
    <View style={styles.card}>
      <Text style={styles.title}>Choose a new password</Text>
      <Text style={styles.body}>
        Use at least 8 characters. It can't be your temporary password.
      </Text>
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
      />
      <Button title="Log out" onPress={onLogout} busy={busy} plain />
    </View>
  );
}

export function HomeScreen({
  busy,
  profile,
  onTimeIn,
  onTimeOut,
  onLogout,
}: ScreenProps & {
  profile: Profile;
  onTimeIn: () => void;
  onTimeOut: () => void;
  onLogout: () => void;
}) {
  const timedIn = profile.timed_in_at;

  const confirmTimeOut = () =>
    Alert.alert('Time out?', "You'll also be logged out.", [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Time out', onPress: onTimeOut },
    ]);

  const confirmLogout = () =>
    timedIn
      ? Alert.alert('Log out?', "You'll still be timed in.", [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Log out', onPress: onLogout },
        ])
      : onLogout();

  return (
    <View style={styles.card}>
      <View>
        <Text style={styles.title}>Hi, {profile.user.name}</Text>
        <Text style={styles.body}>{profile.device_name}</Text>
      </View>
      <Text style={[styles.status, timedIn ? styles.statusOn : null]}>
        {timedIn
          ? `Timed in since ${formatTime(timedIn, profile.hotel.timezone)}`
          : "You're not timed in"}
      </Text>
      <Text style={styles.body}>
        {timedIn
          ? 'You can now be assigned rooms. Rooms will appear here in the next version.'
          : 'Time in so you can be assigned rooms.'}
      </Text>
      {timedIn ? (
        <Button
          title={busy ? 'Please wait…' : 'Time out'}
          onPress={confirmTimeOut}
          busy={busy}
        />
      ) : (
        <Button
          title={busy ? 'Please wait…' : 'Time in'}
          onPress={onTimeIn}
          busy={busy}
        />
      )}
      <Button title="Log out" onPress={confirmLogout} busy={busy} plain />
    </View>
  );
}

/** Adds the space while typing, so the code looks the same as on the website. */
function formatCode(text: string): string {
  return text
    .replace(/\D/g, '')
    .slice(0, 8)
    .replace(/^(\d{4})(\d)/, '$1 $2');
}

function formatTime(value: string, timeZone: string): string {
  return new Date(value).toLocaleString('en-US', {
    timeZone,
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  });
}

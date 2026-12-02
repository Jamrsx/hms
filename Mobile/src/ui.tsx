import { useState } from 'react';
import type { ComponentProps } from 'react';
import {
  ActivityIndicator,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';

// The same colours as the web app.
export const colors = {
  walnut: '#2b2622',
  ground: '#f2efe9',
  ivory: '#fffdfa',
  brass: '#b08d57',
  ink: '#2b2622',
  muted: '#6b5f52',
  border: '#8a7d6e',
  line: '#ddd4c6',
  ready: '#2f7d5b',
  error: '#a3341f',
};

type ButtonProps = {
  title: string;
  onPress: () => void;
  busy?: boolean;
  plain?: boolean;
};

export function Button({ title, onPress, busy = false, plain }: ButtonProps) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: busy, busy }}
      disabled={busy}
      onPress={onPress}
      style={({ pressed }) => [
        styles.button,
        plain && styles.plainButton,
        (pressed || busy) && styles.pressed,
      ]}
    >
      {busy && <ActivityIndicator color={plain ? colors.ink : colors.ivory} />}
      <Text style={[styles.buttonText, plain && styles.plainButtonText]}>
        {title}
      </Text>
    </Pressable>
  );
}

type FieldProps = ComponentProps<typeof TextInput> & {
  label: string;
  password?: boolean;
};

export function Field({ label, password = false, ...props }: FieldProps) {
  const [visible, setVisible] = useState(false);

  return (
    <View style={styles.field}>
      <View style={styles.labelRow}>
        <Text style={styles.label}>{label}</Text>
        {password && (
          <Pressable
            accessibilityRole="button"
            hitSlop={12}
            onPress={() => setVisible(!visible)}
          >
            <Text style={styles.link}>
              {visible ? 'Hide' : 'Show'}
              <Text style={styles.hidden}> {label}</Text>
            </Text>
          </Pressable>
        )}
      </View>
      <TextInput
        accessibilityLabel={label}
        autoCapitalize="none"
        autoCorrect={false}
        placeholderTextColor={colors.muted}
        secureTextEntry={password && !visible}
        style={styles.input}
        {...props}
      />
    </View>
  );
}

export function Message({ text, error }: { text: string; error: boolean }) {
  return (
    <View
      accessibilityLiveRegion="assertive"
      accessibilityRole={error ? 'alert' : 'text'}
      style={[styles.message, error ? styles.messageError : styles.messageOk]}
    >
      <Text style={error ? styles.messageErrorText : styles.messageOkText}>
        {text}
      </Text>
    </View>
  );
}

export const styles = StyleSheet.create({
  app: { flex: 1, backgroundColor: colors.walnut },
  flex: { flex: 1 },
  header: {
    alignItems: 'center',
    backgroundColor: colors.walnut,
    paddingHorizontal: 20,
    paddingVertical: 20,
  },
  plate: {
    backgroundColor: colors.brass,
    borderRadius: 4,
    paddingHorizontal: 18,
    paddingVertical: 8,
  },
  plateText: {
    color: colors.walnut,
    fontSize: 22,
    fontWeight: '800',
    textAlign: 'center',
  },
  content: {
    alignSelf: 'center',
    flexGrow: 1,
    gap: 16,
    maxWidth: 560,
    padding: 16,
    width: '100%',
  },
  page: { backgroundColor: colors.ground, flex: 1 },
  center: { alignItems: 'center', justifyContent: 'center' },
  card: {
    backgroundColor: colors.ivory,
    borderColor: colors.line,
    borderRadius: 10,
    borderWidth: 1,
    gap: 16,
    padding: 20,
  },
  updateRow: { gap: 8 },
  title: { color: colors.ink, fontSize: 24, fontWeight: '700' },
  subtitle: { color: colors.ink, fontSize: 18, fontWeight: '700' },
  body: { color: colors.muted, fontSize: 16, lineHeight: 23 },
  small: { color: colors.muted, fontSize: 13, textAlign: 'center' },
  status: { color: colors.ink, fontSize: 20, fontWeight: '700' },
  statusOn: { color: colors.ready },
  field: { gap: 6 },
  labelRow: { flexDirection: 'row', justifyContent: 'space-between' },
  label: { color: colors.ink, fontSize: 15, fontWeight: '600' },
  link: { color: colors.ink, fontSize: 15, textDecorationLine: 'underline' },
  hidden: { color: 'transparent', fontSize: 1 },
  input: {
    backgroundColor: colors.ivory,
    borderColor: colors.border,
    borderRadius: 6,
    borderWidth: 1,
    color: colors.ink,
    fontSize: 18,
    minHeight: 52,
    paddingHorizontal: 14,
  },
  codeInput: {
    fontSize: 28,
    fontWeight: '700',
    letterSpacing: 4,
    textAlign: 'center',
  },
  button: {
    alignItems: 'center',
    backgroundColor: colors.walnut,
    borderColor: colors.walnut,
    borderRadius: 6,
    borderWidth: 1,
    flexDirection: 'row',
    gap: 10,
    justifyContent: 'center',
    minHeight: 54,
    paddingHorizontal: 20,
    paddingVertical: 12,
  },
  plainButton: { backgroundColor: colors.ivory, borderColor: colors.border },
  pressed: { opacity: 0.65 },
  buttonText: { color: colors.ivory, fontSize: 17, fontWeight: '700' },
  plainButtonText: { color: colors.ink },
  message: { borderRadius: 6, borderWidth: 1, padding: 14 },
  messageError: { backgroundColor: '#fbeeea', borderColor: colors.error },
  messageOk: { backgroundColor: '#eaf4ef', borderColor: colors.ready },
  messageErrorText: { color: colors.error, fontSize: 16, lineHeight: 22 },
  messageOkText: { color: '#1f5a40', fontSize: 16, lineHeight: 22 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    borderColor: colors.border,
    borderRadius: 6,
    borderWidth: 1,
    minHeight: 48,
    justifyContent: 'center',
    paddingHorizontal: 14,
    backgroundColor: colors.ivory,
  },
  chipOn: { backgroundColor: colors.walnut, borderColor: colors.walnut },
  chipText: { color: colors.ink, fontSize: 16, fontWeight: '600' },
  chipTextOn: { color: colors.ivory },
  roomRow: {
    borderColor: colors.line,
    borderRadius: 6,
    borderWidth: 1,
    padding: 14,
    backgroundColor: colors.ivory,
  },
  roomUrgent: { borderColor: colors.error, borderWidth: 2 },
  roomTitle: { gap: 2 },
  roomTitleRow: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  urgent: {
    backgroundColor: colors.error,
    borderRadius: 4,
    color: colors.ivory,
    fontSize: 13,
    fontWeight: '800',
    paddingHorizontal: 8,
    paddingVertical: 2,
  },
  sentBack: {
    backgroundColor: '#fbeeea',
    borderColor: colors.error,
    borderRadius: 6,
    borderWidth: 1,
    color: colors.error,
    fontSize: 16,
    padding: 12,
  },
  thumbs: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  thumb: { borderRadius: 6, height: 72, width: 72 },
  thumbFailed: { borderColor: colors.error, borderWidth: 3 },
});

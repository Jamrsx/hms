import { useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import {
  ActivityIndicator,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  useWindowDimensions,
  View,
} from 'react-native';

// The same colours as the web app.
export const colors = {
  walnut: '#2b2622',
  walnutSoft: '#3a332d',
  ground: '#f4f1ec',
  ivory: '#fffdfa',
  brass: '#b08d57',
  brassSoft: '#f3ead9',
  ink: '#2b2622',
  muted: '#6b5f52',
  faint: '#9a8f82',
  border: '#cfc5b6',
  line: '#e6dfd3',
  ready: '#2f7d5b',
  readySoft: '#e6f2ec',
  cleaning: '#2f5f8a',
  cleaningSoft: '#e5eef6',
  inspection: '#6b4f99',
  inspectionSoft: '#efe9f7',
  error: '#a3341f',
  errorSoft: '#fbeeea',
};

export type Tone =
  | 'neutral'
  | 'brass'
  | 'ready'
  | 'cleaning'
  | 'inspection'
  | 'error';

const TONES: Record<Tone, { text: string; background: string }> = {
  neutral: { text: colors.muted, background: colors.ground },
  brass: { text: '#7a5c2c', background: colors.brassSoft },
  ready: { text: colors.ready, background: colors.readySoft },
  cleaning: { text: colors.cleaning, background: colors.cleaningSoft },
  inspection: { text: colors.inspection, background: colors.inspectionSoft },
  error: { text: colors.error, background: colors.errorSoft },
};

export function toneColor(tone: Tone): string {
  return TONES[tone].text;
}

/** Tablets and wide screens get two columns and more room. */
export function useLayout() {
  const { width } = useWindowDimensions();
  const wide = width >= 720;

  return { wide, width, gutter: wide ? 24 : 16 };
}

type ButtonProps = {
  title: string;
  onPress: () => void;
  busy?: boolean;
  disabled?: boolean;
  /** Old name for variant="secondary". */
  plain?: boolean;
  variant?: 'primary' | 'secondary' | 'ghost' | 'danger';
  small?: boolean;
};

export function Button({
  title,
  onPress,
  busy = false,
  disabled = false,
  plain,
  variant = plain ? 'secondary' : 'primary',
  small,
}: ButtonProps) {
  const off = busy || disabled;
  const dark = variant === 'primary' || variant === 'danger';

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: off, busy }}
      disabled={off}
      onPress={onPress}
      style={({ pressed }) => [
        styles.button,
        small && styles.buttonSmall,
        variant === 'secondary' && styles.buttonSecondary,
        variant === 'ghost' && styles.buttonGhost,
        variant === 'danger' && styles.buttonDanger,
        disabled && styles.buttonDisabled,
        (pressed || busy) && styles.pressed,
      ]}
    >
      {busy && (
        <ActivityIndicator
          color={dark ? colors.ivory : colors.ink}
          size="small"
        />
      )}
      <Text
        style={[
          styles.buttonText,
          small && styles.buttonTextSmall,
          !dark && styles.buttonTextDark,
          variant === 'ghost' && styles.buttonTextGhost,
        ]}
      >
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
  const [focused, setFocused] = useState(false);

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
        onBlur={() => setFocused(false)}
        onFocus={() => setFocused(true)}
        placeholderTextColor={colors.faint}
        secureTextEntry={password && !visible}
        {...props}
        style={[styles.input, focused && styles.inputFocused, props.style]}
      />
    </View>
  );
}

export function Message({
  text,
  error,
  onClose,
}: {
  text: string;
  error: boolean;
  onClose?: () => void;
}) {
  return (
    <Pressable
      accessibilityLiveRegion="assertive"
      accessibilityRole={error ? 'alert' : 'text'}
      accessibilityHint={onClose ? 'Tap to close' : undefined}
      disabled={!onClose}
      onPress={onClose}
      style={[styles.message, error ? styles.messageError : styles.messageOk]}
    >
      <View
        style={[
          styles.messageMark,
          { backgroundColor: error ? colors.error : colors.ready },
        ]}
      />
      <Text
        style={[
          styles.messageText,
          { color: error ? colors.error : '#1f5a40' },
        ]}
      >
        {text}
      </Text>
    </Pressable>
  );
}

export function Card({
  children,
  style,
}: {
  children: ReactNode;
  style?: ComponentProps<typeof View>['style'];
}) {
  return <View style={[styles.card, style]}>{children}</View>;
}

export function Tag({ text, tone = 'neutral' }: { text: string; tone?: Tone }) {
  return (
    <View style={[styles.tag, { backgroundColor: TONES[tone].background }]}>
      <Text style={[styles.tagText, { color: TONES[tone].text }]}>{text}</Text>
    </View>
  );
}

/** Small uppercase label above a group, like "MY ROOMS". */
export function Eyebrow({ children }: { children: ReactNode }) {
  return <Text style={styles.eyebrow}>{children}</Text>;
}

export const styles = StyleSheet.create({
  app: { flex: 1, backgroundColor: colors.walnut },
  flex: { flex: 1 },
  page: { backgroundColor: colors.ground, flex: 1 },
  center: { alignItems: 'center', justifyContent: 'center' },

  // Top bar
  topBar: {
    alignItems: 'center',
    backgroundColor: colors.walnut,
    flexDirection: 'row',
    gap: 12,
    minHeight: 64,
    paddingVertical: 10,
  },
  topBrand: { flex: 1, gap: 2 },
  topHotel: { color: colors.ivory, fontSize: 18, fontWeight: '700' },
  topSub: { color: colors.brass, fontSize: 13, fontWeight: '600' },
  shiftPill: {
    alignItems: 'center',
    borderRadius: 999,
    flexDirection: 'row',
    gap: 6,
    paddingHorizontal: 12,
    paddingVertical: 6,
  },
  shiftDot: { borderRadius: 4, height: 8, width: 8 },
  shiftText: { fontSize: 13, fontWeight: '700' },
  menuButton: {
    alignItems: 'center',
    borderColor: colors.walnutSoft,
    borderRadius: 10,
    borderWidth: 1,
    gap: 4,
    height: 44,
    justifyContent: 'center',
    width: 44,
  },
  menuLine: {
    backgroundColor: colors.ivory,
    borderRadius: 1,
    height: 2,
    width: 18,
  },

  // Page content
  scroll: { flexGrow: 1 },
  content: {
    alignSelf: 'center',
    gap: 16,
    maxWidth: 560,
    paddingVertical: 20,
    width: '100%',
  },
  noticeWrap: { paddingTop: 12 },
  card: {
    backgroundColor: colors.ivory,
    borderColor: colors.line,
    borderRadius: 14,
    borderWidth: 1,
    gap: 16,
    padding: 20,
  },
  eyebrow: {
    color: colors.muted,
    fontSize: 12,
    fontWeight: '700',
    letterSpacing: 1.2,
    textTransform: 'uppercase',
  },
  title: { color: colors.ink, fontSize: 24, fontWeight: '700' },
  subtitle: { color: colors.ink, fontSize: 17, fontWeight: '700' },
  body: { color: colors.muted, fontSize: 15, lineHeight: 22 },
  small: { color: colors.faint, fontSize: 13, textAlign: 'center' },
  status: { color: colors.ink, fontSize: 20, fontWeight: '700' },
  statusOn: { color: colors.ready },

  // Forms
  field: { gap: 6 },
  labelRow: { flexDirection: 'row', justifyContent: 'space-between' },
  label: { color: colors.ink, fontSize: 14, fontWeight: '600' },
  link: { color: colors.ink, fontSize: 14, textDecorationLine: 'underline' },
  hidden: { color: 'transparent', fontSize: 1 },
  input: {
    backgroundColor: '#fff',
    borderColor: colors.border,
    borderRadius: 10,
    borderWidth: 1,
    color: colors.ink,
    fontSize: 17,
    minHeight: 52,
    paddingHorizontal: 14,
  },
  inputFocused: { borderColor: colors.brass, borderWidth: 2 },
  codeInput: {
    fontSize: 28,
    fontWeight: '700',
    letterSpacing: 4,
    textAlign: 'center',
  },

  // Buttons
  button: {
    alignItems: 'center',
    backgroundColor: colors.walnut,
    borderColor: colors.walnut,
    borderRadius: 12,
    borderWidth: 1,
    flexDirection: 'row',
    gap: 10,
    justifyContent: 'center',
    minHeight: 54,
    paddingHorizontal: 20,
    paddingVertical: 12,
  },
  buttonSmall: {
    borderRadius: 10,
    minHeight: 44,
    paddingHorizontal: 14,
    paddingVertical: 8,
  },
  buttonSecondary: {
    backgroundColor: colors.ivory,
    borderColor: colors.border,
  },
  buttonGhost: { backgroundColor: 'transparent', borderColor: 'transparent' },
  buttonDanger: { backgroundColor: colors.error, borderColor: colors.error },
  buttonDisabled: { backgroundColor: colors.line, borderColor: colors.line },
  pressed: { opacity: 0.7 },
  buttonText: { color: colors.ivory, fontSize: 17, fontWeight: '700' },
  buttonTextSmall: { fontSize: 15 },
  buttonTextDark: { color: colors.ink },
  buttonTextGhost: { color: colors.muted, textDecorationLine: 'underline' },

  // Messages and tags
  message: {
    alignItems: 'flex-start',
    borderRadius: 12,
    borderWidth: 1,
    flexDirection: 'row',
    gap: 12,
    padding: 14,
  },
  messageError: { backgroundColor: colors.errorSoft, borderColor: '#efc9bf' },
  messageOk: { backgroundColor: colors.readySoft, borderColor: '#bfdccd' },
  messageMark: { borderRadius: 2, marginTop: 3, minHeight: 16, width: 4 },
  messageText: { flex: 1, fontSize: 15, lineHeight: 21 },
  tag: {
    alignSelf: 'flex-start',
    borderRadius: 999,
    paddingHorizontal: 10,
    paddingVertical: 4,
  },
  tagText: { fontSize: 12, fontWeight: '800', letterSpacing: 0.4 },
});

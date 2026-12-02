import { Alert, Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { Profile } from './api';
import { formatTime } from './screens';
import { Button, colors, Eyebrow, styles, useLayout } from './ui';
import { UpdateCheck } from './updates';
import type { Updates } from './updates';

/** Hotel name, who is on this device, shift status and the menu button. */
export function TopBar({
  hotelName,
  profile,
  kioskOn,
  onKiosk,
  onMenu,
}: {
  hotelName: string;
  profile: Profile | null;
  /** Null until known, or on a device where kiosk isn't set up. */
  kioskOn: boolean | null;
  onKiosk: () => void;
  onMenu: () => void;
}) {
  const { gutter, roomy } = useLayout();
  const onShift = Boolean(profile?.timed_in_at);

  return (
    <View style={[styles.topBar, { paddingHorizontal: gutter }]}>
      <View style={styles.topBrand}>
        <Text numberOfLines={1} style={styles.topHotel}>
          {hotelName}
        </Text>
        <Text numberOfLines={1} style={styles.topSub}>
          {profile
            ? `${profile.user.name} · ${profile.device_name}`
            : 'Housekeeping'}
        </Text>
      </View>
      {profile && (
        <View
          style={[
            styles.shiftPill,
            { backgroundColor: onShift ? '#24402f' : colors.walnutSoft },
          ]}
        >
          <View
            style={[
              styles.shiftDot,
              { backgroundColor: onShift ? '#5fd39a' : colors.faint },
            ]}
          />
          <Text
            style={[
              styles.shiftText,
              { color: onShift ? '#bdf0d4' : colors.line },
            ]}
          >
            {onShift
              ? `On shift · ${formatTime(
                  profile.timed_in_at,
                  profile.hotel.timezone,
                )}`
              : 'Off shift'}
          </Text>
        </View>
      )}
      {kioskOn !== null && (
        <Pressable
          accessibilityLabel={
            kioskOn
              ? 'Kiosk is on. Tap to exit kiosk'
              : 'Kiosk is off. Tap to start kiosk'
          }
          accessibilityRole="button"
          hitSlop={6}
          onPress={onKiosk}
          style={({ pressed }) => [
            styles.shiftPill,
            styles.kioskPill,
            kioskOn && styles.kioskPillOn,
            pressed && styles.pressed,
          ]}
        >
          <View style={styles.kioskLock}>
            <View
              style={[styles.kioskShackle, !kioskOn && styles.kioskShackleOpen]}
            />
            <View style={styles.kioskBody} />
          </View>
          {roomy && (
            <Text style={[styles.shiftText, styles.kioskText]}>
              {kioskOn ? 'Kiosk on' : 'Kiosk off'}
            </Text>
          )}
        </Pressable>
      )}
      <Pressable
        accessibilityLabel="Menu"
        accessibilityRole="button"
        hitSlop={8}
        onPress={onMenu}
        style={({ pressed }) => [styles.menuButton, pressed && styles.pressed]}
      >
        <View style={styles.menuLine} />
        <View style={styles.menuLine} />
        <View style={styles.menuLine} />
      </Pressable>
    </View>
  );
}

/** Account and app actions, out of the way of the rooms. */
export function Menu({
  busy,
  open,
  profile,
  updates,
  onClose,
  onLogout,
  onTimeOut,
  onKiosk,
}: {
  busy: boolean;
  open: boolean;
  profile: Profile | null;
  updates: Updates;
  onClose: () => void;
  onLogout: () => void;
  onTimeOut: () => void;
  onKiosk: () => void;
}) {
  const insets = useSafeAreaInsets();
  const { roomy } = useLayout();
  const onShift = Boolean(profile?.timed_in_at);

  const then = (action: () => void) => () => {
    onClose();
    action();
  };

  const confirmTimeOut = () =>
    Alert.alert('Time out?', "You'll also be logged out.", [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Time out', onPress: then(onTimeOut) },
    ]);

  const confirmLogout = () =>
    onShift
      ? Alert.alert('Log out?', "You'll still be timed in.", [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Log out', onPress: then(onLogout) },
        ])
      : then(onLogout)();

  return (
    <Modal
      animationType="fade"
      onRequestClose={onClose}
      statusBarTranslucent
      transparent
      visible={open}
    >
      <Pressable
        accessibilityLabel="Close menu"
        onPress={onClose}
        style={sheet.backdrop}
      />
      <View
        style={[
          sheet.panel,
          roomy && sheet.panelWide,
          { paddingBottom: 20 + insets.bottom },
        ]}
      >
        <View style={sheet.handle} />
        {profile && (
          <View style={styles.field}>
            <Eyebrow>Signed in</Eyebrow>
            <Text style={styles.subtitle}>{profile.user.name}</Text>
            <Text style={styles.body}>
              {profile.user.email} · {profile.device_name}
            </Text>
          </View>
        )}
        {profile && onShift && (
          <Button title="Time out" onPress={confirmTimeOut} busy={busy} />
        )}
        {profile && (
          <Button title="Log out" onPress={confirmLogout} busy={busy} plain />
        )}
        <Button title="Kiosk settings" onPress={then(onKiosk)} plain />
        <UpdateCheck updates={updates} />
        <Button title="Close" onPress={onClose} variant="ghost" />
      </View>
    </Modal>
  );
}

const sheet = StyleSheet.create({
  backdrop: { backgroundColor: 'rgba(20, 16, 13, 0.45)', flex: 1 },
  panel: {
    backgroundColor: colors.ivory,
    borderTopLeftRadius: 20,
    borderTopRightRadius: 20,
    gap: 14,
    padding: 20,
  },
  panelWide: { alignSelf: 'center', maxWidth: 520, width: '100%' },
  handle: {
    alignSelf: 'center',
    backgroundColor: colors.border,
    borderRadius: 2,
    height: 4,
    width: 40,
  },
});

import { useCallback, useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  AppState,
  KeyboardAvoidingView,
  RefreshControl,
  ScrollView,
  StatusBar,
  View,
} from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import HmsDevice from './specs/NativeHmsDevice';
import { api, ApiError } from './src/api';
import { Rooms } from './src/cleaning';
import type { Credentials, Profile } from './src/api';
import { Menu, TopBar } from './src/chrome';
import { KioskSettings } from './src/kiosk';
import {
  LoginScreen,
  OffShiftScreen,
  PasswordScreen,
  SetupScreen,
} from './src/screens';
import { Button, colors, Message, styles, useLayout } from './src/ui';
import { UpdateBanner, useUpdates } from './src/updates';

const REFRESH_MS = 60000;
const IDLE_DIM_MS = 45000;
const IDLE_SLEEP_MS = 60000;
const NOTICE_MS = 4000;

type Notice = { text: string; error: boolean };

export default function App() {
  const [credentials, setCredentials] = useState<Credentials | null>(null);
  const [profile, setProfile] = useState<Profile | null>(null);
  const [hotelName, setHotelName] = useState('Hotel Management');
  const [notice, setNotice] = useState<Notice | null>(null);
  const [busy, setBusy] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const [kioskOpen, setKioskOpen] = useState(false);
  const [kioskStep, setKioskStep] = useState<'exit' | null>(null);
  const [kioskOn, setKioskOn] = useState<boolean | null>(null);

  const refreshKiosk = useCallback(
    () =>
      HmsDevice.getKioskState().then(json => {
        const state = JSON.parse(json) as { owner: boolean; on: boolean };
        setKioskOn(state.on);
      }),
    [],
  );

  useEffect(() => {
    refreshKiosk();
    const subscription = AppState.addEventListener('change', state => {
      if (state === 'active') {
        refreshKiosk();
      }
    });

    return () => subscription.remove();
  }, [refreshKiosk]);

  /** Top bar kiosk button: one tap starts kiosk; leaving it always asks for the password. */
  const toggleKiosk = () => {
    if (kioskOn) {
      setKioskStep('exit');
      setKioskOpen(true);
      return;
    }

    HmsDevice.startKiosk()
      .then(result => {
        setNotice({
          text:
            result === 'pinned'
              ? 'Tap Got it on the Android prompt to pin the app. Unpinning needs the kiosk password.'
              : 'The app could not be pinned.',
          error: false,
        });
        // Android's prompt answers a moment later.
        setTimeout(refreshKiosk, 1500);
        setTimeout(refreshKiosk, 5000);
      })
      .catch(error =>
        setNotice({ text: (error as Error).message, error: true }),
      );
  };
  const updates = useUpdates();
  const { gutter } = useLayout();
  const working = useRef(false);

  const signOut = useCallback(async () => {
    await HmsDevice.removeSecret('token');
    await HmsDevice.clearPhotos();
    setProfile(null);
    setCredentials(current => ({ deviceToken: current?.deviceToken }));
  }, []);

  const showProfile = useCallback((next: Profile) => {
    setProfile(next);
    setHotelName(next.hotel.name);
  }, []);

  /** Shows why something failed, and leaves a login or device that no longer works. */
  const fail = useCallback(
    async (error: unknown) => {
      const code = error instanceof ApiError ? error.code : 'app';

      setNotice({ text: (error as Error).message, error: true });

      if (code === 'device_not_allowed') {
        await HmsDevice.removeSecret('token');
        await HmsDevice.removeSecret('device');
        setProfile(null);
        setCredentials({});
      } else if (code === 'signed_out') {
        await signOut();
      } else if (code === 'password_change_required') {
        setProfile(
          current =>
            current && {
              ...current,
              user: { ...current.user, must_change_password: true },
            },
        );
      }
    },
    [signOut],
  );

  /** Runs one action at a time, so a double tap can't send it twice. */
  const run = useCallback(
    async (action: () => Promise<string | void>) => {
      if (working.current) {
        return;
      }

      working.current = true;
      setBusy(true);
      setNotice(null);

      try {
        const message = await action();

        if (message) {
          setNotice({ text: message, error: false });
          setTimeout(
            () =>
              setNotice(current =>
                current?.text === message && !current.error ? null : current,
              ),
            NOTICE_MS,
          );
        }
      } catch (error) {
        await fail(error);
      } finally {
        working.current = false;
        setBusy(false);
      }
    },
    [fail],
  );

  useEffect(() => {
    Promise.all([
      HmsDevice.getSecret('device'),
      HmsDevice.getSecret('token'),
      HmsDevice.getSecret('hotel'),
    ]).then(([deviceToken, token, hotel]) => {
      if (hotel) {
        setHotelName(hotel);
      }

      setCredentials({ deviceToken, token: deviceToken ? token : null });
    });
  }, []);

  const loadProfile = useCallback(
    (login: Credentials) =>
      run(async () => showProfile(await api<Profile>('GET', 'me', login))),
    [run, showProfile],
  );

  const needsProfile = Boolean(credentials?.token) && !profile;

  useEffect(() => {
    if (needsProfile && credentials) {
      loadProfile(credentials);
    }
  }, [needsProfile, credentials, loadProfile]);

  // Keep up with changes made elsewhere, such as a supervisor timing this person out.
  useEffect(() => {
    if (!credentials?.token) {
      return;
    }

    let current = true;

    const refresh = async () => {
      if (working.current || AppState.currentState !== 'active') {
        return;
      }

      try {
        const next = await api<Profile>('GET', 'me', credentials);

        if (current && !working.current) {
          showProfile(next);
        }
      } catch (error) {
        // A short internet problem isn't worth a message: the next check tries again.
        if (
          current &&
          !working.current &&
          error instanceof ApiError &&
          ['signed_out', 'device_not_allowed'].includes(error.code)
        ) {
          await fail(error);
        }
      }
    };

    const timer = setInterval(refresh, REFRESH_MS);
    const subscription = AppState.addEventListener('change', refresh);

    return () => {
      current = false;
      clearInterval(timer);
      subscription.remove();
    };
  }, [credentials, fail, showProfile]);

  const setUp = (code: string) =>
    run(async () => {
      const result = await api<{
        device_token: string;
        device_name: string;
        hotel_name: string;
      }>('POST', 'device/setup', {}, { code });

      await HmsDevice.setSecret('device', result.device_token);
      await HmsDevice.setSecret('hotel', result.hotel_name);
      setHotelName(result.hotel_name);
      setCredentials({ deviceToken: result.device_token });

      return `${result.device_name} is ready. You can now log in.`;
    });

  const logIn = (email: string, password: string) =>
    run(async () => {
      const { token, ...next } = await api<Profile & { token: string }>(
        'POST',
        'login',
        credentials!,
        { email, password },
      );

      await HmsDevice.setSecret('token', token);
      showProfile(next);
      setCredentials(current => ({ ...current, token }));

      return 'You are logged in.';
    });

  const changePassword = (password: string, confirmation: string) =>
    run(async () => {
      const { message, ...next } = await api<Profile & { message: string }>(
        'POST',
        'password',
        credentials!,
        { password, password_confirmation: confirmation },
      );

      showProfile(next);

      return message;
    });

  const timeIn = () =>
    run(async () => {
      const result = await api<{ message: string; timed_in_at: string }>(
        'POST',
        'shift/time-in',
        credentials!,
      );

      setProfile(
        current => current && { ...current, timed_in_at: result.timed_in_at },
      );

      return result.message;
    });

  /** For actions that end the login on the server too. */
  const leave = (path: 'shift/time-out' | 'logout') =>
    run(async () => {
      const result = await api<{ message: string }>('POST', path, credentials!);

      await signOut();

      return result.message;
    });

  const banner = <UpdateBanner updates={updates} />;

  // During a shift the screen stays on, dims after 45 seconds without a touch and turns off after a minute to save
  // battery. Rooms and alerts are checked again as soon as the screen is back on.
  const onShift = Boolean(profile?.timed_in_at);
  const idleTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const dimmed = useRef(false);

  const wake = useCallback(() => {
    if (!onShift) {
      return;
    }

    if (dimmed.current || idleTimer.current === null) {
      HmsDevice.setScreen(true, false);
      dimmed.current = false;
    }

    if (idleTimer.current) {
      clearTimeout(idleTimer.current);
    }

    idleTimer.current = setTimeout(() => {
      HmsDevice.setScreen(true, true);
      dimmed.current = true;
      idleTimer.current = setTimeout(() => {
        HmsDevice.sleepNow();
        dimmed.current = true;
      }, IDLE_SLEEP_MS - IDLE_DIM_MS);
    }, IDLE_DIM_MS);
  }, [onShift]);

  useEffect(() => {
    if (onShift) {
      wake();
    } else {
      HmsDevice.setScreen(false, false);
      dimmed.current = false;
    }

    // Waking the tablet with the power button counts as a touch.
    const subscription = AppState.addEventListener('change', state => {
      if (state === 'active') {
        wake();
      }
    });

    return () => {
      subscription.remove();
      if (idleTimer.current) {
        clearTimeout(idleTimer.current);
        idleTimer.current = null;
      }
    };
  }, [onShift, wake]);

  /** Something new arrived: sound, vibration, a bright screen and a message. */
  const alertUser = useCallback(
    (text: string) => {
      HmsDevice.alert();
      wake();
      setNotice({ text, error: false });
    },
    [wake],
  );
  const noticeView = notice && (
    <View style={[styles.noticeWrap, { paddingHorizontal: gutter }]}>
      <Message
        text={notice.text}
        error={notice.error}
        onClose={() => setNotice(null)}
      />
    </View>
  );

  let screen;

  if (credentials === null) {
    screen = <ActivityIndicator color={colors.walnut} size="large" />;
  } else if (!credentials.deviceToken) {
    screen = <SetupScreen busy={busy} onSubmit={setUp} />;
  } else if (!credentials.token) {
    screen = <LoginScreen busy={busy} onSubmit={logIn} />;
  } else if (!profile) {
    screen = busy ? (
      <ActivityIndicator color={colors.walnut} size="large" />
    ) : (
      <Button title="Try again" onPress={() => loadProfile(credentials)} />
    );
  } else if (profile.user.must_change_password) {
    screen = (
      <PasswordScreen
        busy={busy}
        onSubmit={changePassword}
        onLogout={() => leave('logout')}
      />
    );
  } else if (!profile.timed_in_at) {
    screen = <OffShiftScreen busy={busy} profile={profile} onTimeIn={timeIn} />;
  }

  // Rooms has its own scrolling and a fixed button at the bottom.
  const rooms = profile?.timed_in_at && !profile.user.must_change_password && (
    <Rooms
      banner={banner}
      busy={busy}
      credentials={credentials!}
      run={run}
      onAlert={alertUser}
      timeZone={profile.hotel.timezone}
    />
  );

  return (
    <SafeAreaProvider>
      <StatusBar barStyle="light-content" />
      <SafeAreaView
        edges={['top', 'left', 'right']}
        onTouchStart={wake}
        style={styles.app}
      >
        <TopBar
          hotelName={hotelName}
          profile={profile}
          kioskOn={kioskOn}
          onKiosk={toggleKiosk}
          onMenu={() => setMenuOpen(true)}
        />
        <KeyboardAvoidingView behavior="padding" style={styles.page}>
          {noticeView}
          {rooms || (
            <ScrollView
              contentContainerStyle={styles.scroll}
              refreshControl={
                credentials?.token ? (
                  <RefreshControl
                    colors={[colors.walnut]}
                    onRefresh={() => loadProfile(credentials)}
                    refreshing={false}
                  />
                ) : undefined
              }
              keyboardShouldPersistTaps="handled"
            >
              <View style={[styles.content, { paddingHorizontal: gutter }]}>
                {banner}
                {screen}
              </View>
            </ScrollView>
          )}
        </KeyboardAvoidingView>
        <Menu
          busy={busy}
          open={menuOpen}
          profile={profile}
          updates={updates}
          onClose={() => setMenuOpen(false)}
          onLogout={() => leave('logout')}
          onTimeOut={() => leave('shift/time-out')}
          onKiosk={() => {
            setKioskStep(null);
            setKioskOpen(true);
          }}
        />
        <KioskSettings
          open={kioskOpen}
          startStep={kioskStep}
          onClose={() => {
            setKioskOpen(false);
            setKioskStep(null);
            refreshKiosk();
          }}
        />
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

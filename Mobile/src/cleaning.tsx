import { useCallback, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import {
  Alert,
  AppState,
  Image,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import HmsDevice from '../specs/NativeHmsDevice';
import { api } from './api';
import { ProblemSheet } from './problem';
import { RequestsView } from './requests';
import type { StaffRequest } from './requests';
import type { Credentials } from './api';
import { formatTime } from './screens';
import { Button, Card, colors, Eyebrow, styles, Tag, useLayout } from './ui';
import type { Tone } from './ui';

const REFRESH_MS = 10000;
const ETA_CHOICES = [15, 30, 45, 60, 90, 120];

type Kind = 'before' | 'after';

export type Task = {
  id: number;
  room: {
    id: number;
    number: string;
    floor: string | null;
    is_urgent: boolean;
    urgent_note: string | null;
    urgent_until: string | null;
  };
  type: 'checkout' | 'stay_over';
  type_label: string;
  status: 'assigned' | 'cleaning' | 'inspection';
  status_label: string;
  eta_at: string | null;
  started_at: string | null;
  send_back_note: string | null;
  photos: {
    before: number;
    after: number;
    max: number;
    before_areas: string[];
    after_areas: string[];
  };
  areas: string[];
};

type LocalPhoto = { uri: string; kind: Kind; area: string; sent: boolean };

type Run = (action: () => Promise<string | void>) => Promise<void>;

const STATUS_TONE: Record<Task['status'], Tone> = {
  assigned: 'brass',
  cleaning: 'cleaning',
  inspection: 'inspection',
};

/**
 * The housekeeper's rooms and the cleaning steps: scan the room, before photos, ETA, start,
 * after photos, then scan the same room again to finish. Phones show the list or one room;
 * tablets show both side by side.
 */
export function Rooms({
  banner,
  busy,
  credentials,
  run,
  timeZone,
  onAlert,
}: {
  banner: ReactNode;
  busy: boolean;
  credentials: Credentials;
  run: Run;
  timeZone: string;
  onAlert: (text: string) => void;
}) {
  const { wide, roomy, gutter } = useLayout();
  const [tasks, setTasks] = useState<Task[] | null>(null);
  const [openId, setOpenId] = useState<number | null>(null);
  const [scanned, setScanned] = useState<{ id: number; code: string } | null>(
    null,
  );
  const [eta, setEta] = useState(30);
  const [photos, setPhotos] = useState<LocalPhoto[]>([]);

  const [requests, setRequests] = useState<StaffRequest[]>([]);
  const [tab, setTab] = useState<'rooms' | 'requests'>('rooms');
  const [problemRoom, setProblemRoom] = useState<{
    id: number;
    number: string;
  } | null>(null);
  // What the last check saw, to tell what is new. Null until the first check.
  const seen = useRef<{
    tasks: Map<number, Task>;
    requests: Map<number, StaffRequest>;
  } | null>(null);

  const load = useCallback(
    () =>
      api<{ tasks: Task[]; requests: StaffRequest[] }>(
        'GET',
        'poll',
        credentials,
      ).then(result => {
        const news = seen.current
          ? whatIsNew(seen.current, result.tasks, result.requests)
          : [];

        seen.current = {
          tasks: new Map(result.tasks.map(item => [item.id, item])),
          requests: new Map(result.requests.map(item => [item.id, item])),
        };
        setTasks(result.tasks);
        setRequests(result.requests);

        if (news.length > 0) {
          onAlert(news.join('\n'));
        }
      }),
    [credentials, onAlert],
  );

  // Check every 10 seconds, so a new room, urgent room or request shows up with a sound.
  useEffect(() => {
    load().catch(() => setTasks(current => current ?? []));
  }, [load]);

  useEffect(() => {
    const timer = setInterval(() => {
      if (!busy && AppState.currentState === 'active') {
        load().catch(() => {});
      }
    }, REFRESH_MS);

    return () => clearInterval(timer);
  }, [load, busy]);

  // Pull down on any list to check right away.
  const [refreshing, setRefreshing] = useState(false);
  const pull = () => {
    setRefreshing(true);
    load()
      .catch(() => {})
      .finally(() => setRefreshing(false));
  };
  const pullControl = (
    <RefreshControl
      colors={[colors.walnut]}
      onRefresh={pull}
      refreshing={refreshing}
    />
  );

  const replace = (next: Task) =>
    setTasks(current =>
      (current ?? []).map(task => (task.id === next.id ? next : task)),
    );

  const done = async () => {
    await HmsDevice.clearPhotos();
    setPhotos([]);
    setScanned(null);
    setOpenId(null);
    await load().catch(() => {});
  };

  const scanRoom = () =>
    run(async () => {
      const code = await HmsDevice.scanQr();

      if (!code) {
        return;
      }

      const { task } = await api<{ task: Task }>(
        'POST',
        'rooms/scan',
        credentials,
        { code },
      );

      replace(task);
      setOpenId(task.id);
      setScanned({ id: task.id, code });

      return `Room ${task.room.number} checked. You can start.`;
    });

  // A failed upload stays on the device, marked unsent, with a way to try again.
  const upload = async (task: Task, photo: LocalPhoto) => {
    const form = new FormData();
    form.append('kind', photo.kind);
    form.append('area', photo.area);
    form.append('photo', {
      uri: photo.uri,
      name: 'photo.jpg',
      type: 'image/jpeg',
    } as unknown as Blob);

    const result = await api<{ message: string; task: Task }>(
      'POST',
      `tasks/${task.id}/photos`,
      credentials,
      form,
    );

    replace(result.task);
    setPhotos(current =>
      current.map(item =>
        item.uri === photo.uri ? { ...item, sent: true } : item,
      ),
    );

    return `${photo.area} photo saved.`;
  };

  const takePhoto = (task: Task, kind: Kind, area: string) =>
    run(async () => {
      const uri = await HmsDevice.takePhoto();

      if (!uri) {
        return;
      }

      const photo = { uri, kind, area, sent: false };
      setPhotos(current => [...current, photo]);

      return upload(task, photo);
    });

  const start = (task: Task, code: string) =>
    run(async () => {
      const result = await api<{ message: string; task: Task }>(
        'POST',
        `tasks/${task.id}/start`,
        credentials,
        { code, eta_minutes: eta },
      );

      replace(result.task);

      return result.message;
    });

  const finish = (task: Task) =>
    run(async () => {
      const code = await HmsDevice.scanQr();

      if (!code) {
        return;
      }

      const result = await api<{ message: string }>(
        'POST',
        `tasks/${task.id}/finish`,
        credentials,
        { code },
      );

      await done();

      return result.message;
    });

  /** "Need more time": moves the finish time later so Front Office can tell the guest. */
  const extend = (task: Task, minutes: number) =>
    run(async () => {
      const result = await api<{ message: string; task: Task }>(
        'POST',
        `tasks/${task.id}/extend`,
        credentials,
        { minutes },
      );

      replace(result.task);

      return result.message;
    });

  const refuse = (task: Task) =>
    Alert.alert(
      `Room ${task.room.number}: guest declined?`,
      'Use this when the guest declines the make-up or has a Do Not Disturb sign.',
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Yes, record it',
          onPress: () =>
            run(async () => {
              const result = await api<{ message: string }>(
                'POST',
                `tasks/${task.id}/refuse`,
                credentials,
              );

              await done();

              return result.message;
            }),
        },
      ],
    );

  const current = tasks?.find(item => item.status === 'cleaning') ?? null;
  const task =
    tasks?.find(item => item.id === openId) ?? (wide ? current : null);
  const others = (tasks ?? []).filter(item => item.id !== current?.id);
  const columns = !wide && roomy ? 5 : 3;
  const waiting = requests.filter(
    item => item.incoming && item.status === 'open',
  ).length;

  const list = (
    <View style={wide ? local.listColumn : styles.flex}>
      <ScrollView
        contentContainerStyle={[local.listContent, { padding: gutter }]}
        refreshControl={pullControl}
      >
        {banner}
        <View style={local.tabs} accessibilityRole="tablist">
          {(
            [
              ['rooms', 'My rooms', tasks?.length ?? 0],
              ['requests', 'Requests', waiting],
            ] as const
          ).map(([value, label, count]) => (
            <Pressable
              key={value}
              accessibilityRole="tab"
              accessibilityState={{ selected: tab === value }}
              onPress={() => setTab(value)}
              style={[local.tab, tab === value && local.tabOn]}
            >
              <Text style={[local.tabText, tab === value && local.tabTextOn]}>
                {label}
              </Text>
              {count > 0 && (
                <View
                  style={[
                    local.badge,
                    value === 'requests' && local.badgeAlert,
                  ]}
                >
                  <Text style={local.badgeText}>{count}</Text>
                </View>
              )}
            </Pressable>
          ))}
        </View>
        {tab === 'requests' ? (
          <RequestsView
            busy={busy}
            credentials={credentials}
            requests={requests}
            rooms={(tasks ?? []).map(item => item.room)}
            run={run}
            timeZone={timeZone}
            onChange={next => {
              setRequests(next);
              if (seen.current) {
                seen.current.requests = new Map(
                  next.map(item => [item.id, item]),
                );
              }
            }}
          />
        ) : (
          <>
            {tasks === null && (
              <Text style={styles.body}>Loading your rooms…</Text>
            )}
            {tasks?.length === 0 && (
              <Card>
                <Text style={styles.body}>
                  Rooms appear here as soon as your supervisor or Front Office
                  assigns them to you.
                </Text>
              </Card>
            )}
            {current && (
              <NowCleaning
                task={current}
                timeZone={timeZone}
                onPress={() => setOpenId(current.id)}
              />
            )}
            {others.length > 0 && (
              <View style={local.tileGrid}>
                {others.map(item => (
                  <RoomTile
                    key={item.id}
                    columns={columns}
                    selected={wide && item.id === openId}
                    task={item}
                    onPress={() => setOpenId(item.id)}
                  />
                ))}
              </View>
            )}
          </>
        )}
      </ScrollView>
      {tab === 'rooms' && tasks !== null && tasks.length > 0 && (
        <Footer>
          <Button title="Scan room QR" onPress={scanRoom} busy={busy} />
        </Footer>
      )}
    </View>
  );

  const detail = task ? (
    <RoomDetail
      busy={busy}
      code={scanned?.id === task.id ? scanned.code : null}
      eta={eta}
      photos={photos}
      showBack={!wide}
      task={task}
      timeZone={timeZone}
      onBack={() => setOpenId(null)}
      onEta={setEta}
      onFinish={() => finish(task)}
      onRefuse={() => refuse(task)}
      onRetry={photo => run(() => upload(task, photo))}
      onProblem={() => setProblemRoom(task.room)}
      onExtend={minutes => extend(task, minutes)}
      pullControl={pullControl}
      onScan={scanRoom}
      onStart={code => start(task, code)}
      onTake={(kind, area) => takePhoto(task, kind, area)}
    />
  ) : (
    <View style={[styles.flex, styles.center, { padding: gutter }]}>
      <Text style={styles.subtitle}>Pick a room</Text>
      <Text style={[styles.body, local.centerText]}>
        Tap a room on the left, or scan the QR code inside the room.
      </Text>
    </View>
  );

  const sheet = (
    <ProblemSheet
      busy={busy}
      credentials={credentials}
      room={problemRoom}
      run={run}
      onClose={() => setProblemRoom(null)}
    />
  );

  if (!wide) {
    return (
      <>
        {task && tab === 'rooms' ? detail : list}
        {sheet}
      </>
    );
  }

  return (
    <View style={local.split}>
      {list}
      <View style={styles.flex}>{detail}</View>
      {sheet}
    </View>
  );
}

/** What a tile says: the one thing the housekeeper needs to know about the room. */
function tileLabel(task: Task): string {
  if (task.status === 'inspection') {
    return 'Inspection';
  }

  if (task.status === 'cleaning') {
    return 'Cleaning';
  }

  return task.send_back_note ? 'Sent back' : 'To do';
}

/** The room being cleaned right now, on top, with how much of the promised time is used. */
function NowCleaning({
  task,
  timeZone,
  onPress,
}: {
  task: Task;
  timeZone: string;
  onPress: () => void;
}) {
  const [now, setNow] = useState(Date.now());

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 30000);

    return () => clearInterval(timer);
  }, []);

  const start = task.started_at ? new Date(task.started_at).getTime() : now;
  const end = task.eta_at ? new Date(task.eta_at).getTime() : now;
  const used = end > start ? (now - start) / (end - start) : 0;
  const late = used > 1;
  const minutes = Math.max(0, Math.floor((now - start) / 60000));

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Now cleaning room ${task.room.number}. Open to continue.`}
      onPress={onPress}
      style={({ pressed }) => [local.now, pressed && styles.pressed]}
    >
      <View style={local.nowTop}>
        <View style={styles.flex}>
          <Eyebrow>Now cleaning</Eyebrow>
          <Text style={local.nowNumber}>Room {task.room.number}</Text>
        </View>
        {task.room.is_urgent && <Tag text="URGENT" tone="error" />}
      </View>
      <View style={local.nowTrack}>
        <View
          style={[
            local.nowBar,
            {
              width: `${Math.round(Math.min(1, Math.max(0.04, used)) * 100)}%`,
              backgroundColor: late ? colors.error : colors.brass,
            },
          ]}
        />
      </View>
      <View style={local.nowBottom}>
        <Text style={styles.body}>
          {minutes} min · done by {formatTime(task.eta_at, timeZone)}
          {late ? ' · late' : ''}
        </Text>
        <Text style={local.nowAction}>
          {task.photos.after} of {task.photos.max} after photos ›
        </Text>
      </View>
    </Pressable>
  );
}

const TILE_TONE: Record<string, { background: string; text: string }> = {
  'To do': { background: colors.brassSoft, text: '#7a5c2c' },
  'Sent back': { background: colors.errorSoft, text: colors.error },
  Cleaning: { background: colors.cleaningSoft, text: colors.cleaning },
  Inspection: { background: colors.inspectionSoft, text: colors.inspection },
};

/** One room as a colour tile, like the room board on the website. */
function RoomTile({
  columns,
  selected,
  task,
  onPress,
}: {
  columns: number;
  selected: boolean;
  task: Task;
  onPress: () => void;
}) {
  const label = tileLabel(task);
  const tone = TILE_TONE[label];

  return (
    <View style={[local.tileCell, { width: `${100 / columns}%` }]}>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`Room ${task.room.number}, ${label}${
          task.room.is_urgent ? ', urgent' : ''
        }`}
        onPress={onPress}
        style={({ pressed }) => [
          local.tile2,
          { backgroundColor: tone.background },
          task.room.is_urgent && local.tileUrgent,
          selected && local.tileSelected,
          pressed && styles.pressed,
        ]}
      >
        {task.room.is_urgent && <Text style={local.tileFlag}>URGENT</Text>}
        {task.room.is_urgent && task.room.urgent_until && (
          <Text style={local.tileUntil}>
            {countdown(task.room.urgent_until).replace('needed ', '')}
          </Text>
        )}
        <Text style={[local.tileNumber, { color: tone.text }]}>
          {task.room.number}
        </Text>
        <Text numberOfLines={1} style={[local.tileText, { color: tone.text }]}>
          {label}
        </Text>
        <Text numberOfLines={1} style={local.tileType}>
          {task.type === 'stay_over' ? 'Make-up' : 'Checkout'}
        </Text>
      </Pressable>
    </View>
  );
}

function RoomDetail({
  busy,
  code,
  eta,
  photos,
  showBack,
  task,
  timeZone,
  onBack,
  onEta,
  onFinish,
  onRefuse,
  onRetry,
  onScan,
  onStart,
  onTake,
  onProblem,
  onExtend,
  pullControl,
}: {
  busy: boolean;
  code: string | null;
  eta: number;
  photos: LocalPhoto[];
  showBack: boolean;
  task: Task;
  timeZone: string;
  onBack: () => void;
  onEta: (minutes: number) => void;
  onFinish: () => void;
  onRefuse: () => void;
  onRetry: (photo: LocalPhoto) => void;
  onScan: () => void;
  onStart: (code: string) => void;
  onTake: (kind: Kind, area: string) => void;
  onProblem: () => void;
  onExtend: (minutes: number) => void;
  pullControl: React.ReactElement<React.ComponentProps<typeof RefreshControl>>;
}) {
  const { gutter } = useLayout();
  const tone = STATUS_TONE[task.status];
  const kind: Kind = task.status === 'cleaning' ? 'after' : 'before';
  const mine = photos.filter(
    photo => photo.kind === kind && task.status !== 'inspection',
  );

  let action: ReactNode = null;
  let hint: string | null = null;

  if (task.status === 'assigned' && !code) {
    action = <Button title="Scan room QR" onPress={onScan} busy={busy} />;
    hint = `Go to Room ${task.room.number} and scan the QR code inside.`;
  } else if (task.status === 'assigned' && code) {
    action = (
      <Button
        title="Start cleaning"
        onPress={() => onStart(code)}
        busy={busy}
        disabled={task.photos.before === 0}
      />
    );
    hint = task.photos.before === 0 ? 'Take at least 1 before photo.' : null;
  } else if (task.status === 'cleaning') {
    action = (
      <Button
        title="Scan QR to finish"
        onPress={onFinish}
        busy={busy}
        disabled={task.photos.after === 0}
      />
    );
    hint =
      task.photos.after === 0
        ? 'Take at least 1 after photo.'
        : `Scan Room ${task.room.number}'s QR code again to finish.`;
  }

  return (
    <View style={styles.flex}>
      <ScrollView
        contentContainerStyle={[local.detailContent, { padding: gutter }]}
        refreshControl={pullControl}
      >
        {showBack && (
          <Pressable
            accessibilityRole="button"
            hitSlop={10}
            onPress={onBack}
            style={({ pressed }) => [local.back, pressed && styles.pressed]}
          >
            <Text style={local.backText}>‹ My rooms</Text>
          </Pressable>
        )}

        <View style={local.detailHeader}>
          <View style={styles.flex}>
            <Eyebrow>
              {[task.room.floor, task.type_label].filter(Boolean).join(' · ')}
            </Eyebrow>
            <Text style={local.detailNumber}>Room {task.room.number}</Text>
          </View>
          <View style={local.tagsColumn}>
            {task.room.is_urgent && <Tag text="URGENT" tone="error" />}
            <Tag text={task.status_label.toUpperCase()} tone={tone} />
          </View>
        </View>

        {task.room.is_urgent &&
          (task.room.urgent_note || task.room.urgent_until) && (
            <View style={local.urgentBanner}>
              <Text style={local.urgentTitle}>
                URGENT
                {task.room.urgent_until
                  ? ` · ${countdown(task.room.urgent_until)}`
                  : ''}
              </Text>
              {task.room.urgent_note && (
                <Text style={local.urgentText}>{task.room.urgent_note}</Text>
              )}
            </View>
          )}
        {task.send_back_note && task.status === 'assigned' && (
          <View style={local.sentBack}>
            <Text style={local.sentBackTitle}>Sent back</Text>
            <Text style={local.sentBackText}>{task.send_back_note}</Text>
          </View>
        )}

        {task.status === 'assigned' && (
          <>
            <Step
              number={1}
              title="Scan the room"
              done={Boolean(code)}
              text={
                code
                  ? `Room ${task.room.number} checked.`
                  : 'Scan the QR code inside the room to begin.'
              }
            />
            <Step
              number={2}
              title="Before photos"
              done={task.photos.before > 0}
              locked={!code}
              text={`${task.photos.before} of ${task.photos.max} · Tap an area to take its photo.`}
            >
              {code && (
                <AreaGrid
                  areas={task.areas}
                  busy={busy}
                  count={task.photos.before}
                  done={task.photos.before_areas}
                  local={mine}
                  max={task.photos.max}
                  onRetry={onRetry}
                  onTake={area => onTake('before', area)}
                />
              )}
            </Step>
            <Step
              number={3}
              title="How long will it take?"
              done={false}
              locked={!code}
            >
              {code && (
                <View style={local.chips}>
                  {ETA_CHOICES.map(minutes => (
                    <Pressable
                      key={minutes}
                      accessibilityRole="button"
                      accessibilityState={{ selected: eta === minutes }}
                      onPress={() => onEta(minutes)}
                      style={[local.chip, eta === minutes && local.chipOn]}
                    >
                      <Text
                        style={[
                          local.chipText,
                          eta === minutes && local.chipTextOn,
                        ]}
                      >
                        {minutes} min
                      </Text>
                    </Pressable>
                  ))}
                </View>
              )}
            </Step>
          </>
        )}

        {task.status === 'cleaning' && (
          <>
            <CleaningTimer task={task} timeZone={timeZone} />
            <View style={local.moreTime}>
              <Text style={styles.label}>Need more time?</Text>
              {[10, 15, 30].map(minutes => (
                <Button
                  key={minutes}
                  title={`+${minutes} min`}
                  onPress={() => onExtend(minutes)}
                  busy={busy}
                  small
                  plain
                />
              ))}
            </View>
            <Step
              number={1}
              title="After photos"
              done={task.photos.after > 0}
              text={`${task.photos.after} of ${task.photos.max} · Photograph the same areas as before.`}
            >
              <AreaGrid
                areas={orderAfter(task)}
                busy={busy}
                count={task.photos.after}
                done={task.photos.after_areas}
                local={mine}
                max={task.photos.max}
                suggested={task.photos.before_areas}
                onRetry={onRetry}
                onTake={area => onTake('after', area)}
              />
            </Step>
            <Step
              number={2}
              title="Scan to finish"
              done={false}
              locked={task.photos.after === 0}
              text={`Scan Room ${task.room.number}'s QR code again.`}
            />
          </>
        )}

        {task.status === 'inspection' && (
          <Card>
            <Text style={styles.subtitle}>Waiting for inspection</Text>
            <Text style={styles.body}>
              A supervisor or Front Office will check the room. If something
              needs fixing, it comes back here with a note.
            </Text>
          </Card>
        )}

        <View style={local.secondary}>
          <Button
            title="Report a problem"
            onPress={onProblem}
            busy={busy}
            small
            plain
          />
          {task.type === 'stay_over' && task.status !== 'inspection' && (
            <Button
              title="Guest declined"
              onPress={onRefuse}
              busy={busy}
              small
              plain
            />
          )}
        </View>
      </ScrollView>

      {action && (
        <Footer>
          {hint && <Text style={local.hint}>{hint}</Text>}
          {action}
        </Footer>
      )}
    </View>
  );
}

/** After photos suggest the areas photographed before, first. */
function orderAfter(task: Task): string[] {
  const seen = new Set<string>();

  return [...task.photos.before_areas, ...task.areas].filter(area => {
    const key = area.toLowerCase();

    if (seen.has(key)) {
      return false;
    }

    seen.add(key);

    return true;
  });
}

function Step({
  children,
  done,
  locked = false,
  number,
  text,
  title,
}: {
  children?: ReactNode;
  done: boolean;
  locked?: boolean;
  number: number;
  text?: string;
  title: string;
}) {
  return (
    <View style={[local.step, locked && local.stepLocked]}>
      <View style={local.stepHead}>
        <View style={[local.stepBadge, done && local.stepBadgeDone]}>
          <Text style={[local.stepBadgeText, done && local.stepBadgeTextDone]}>
            {done ? '✓' : number}
          </Text>
        </View>
        <View style={styles.flex}>
          <Text style={styles.subtitle}>{title}</Text>
          {text && <Text style={styles.body}>{text}</Text>}
        </View>
      </View>
      {children}
    </View>
  );
}

function CleaningTimer({ task, timeZone }: { task: Task; timeZone: string }) {
  const [now, setNow] = useState(Date.now());

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 30000);

    return () => clearInterval(timer);
  }, []);

  const started = task.started_at ? new Date(task.started_at).getTime() : now;
  const minutes = Math.max(0, Math.floor((now - started) / 60000));
  const late = task.eta_at !== null && now > new Date(task.eta_at).getTime();

  return (
    <View style={local.timer}>
      <View style={styles.flex}>
        <Eyebrow>Cleaning for</Eyebrow>
        <Text style={local.timerValue}>
          {minutes < 60
            ? `${minutes} min`
            : `${Math.floor(minutes / 60)} h ${minutes % 60} min`}
        </Text>
      </View>
      <View style={local.timerSide}>
        <Eyebrow>Done by</Eyebrow>
        <Text style={[local.timerEta, late && { color: colors.error }]}>
          {formatTime(task.eta_at, timeZone)}
        </Text>
      </View>
    </View>
  );
}

/** One tile per room area: tap to photograph it. "Other" asks for a name. */
function AreaGrid({
  areas,
  busy,
  count,
  done,
  local: taken,
  max,
  suggested = [],
  onRetry,
  onTake,
}: {
  areas: string[];
  busy: boolean;
  count: number;
  done: string[];
  local: LocalPhoto[];
  max: number;
  suggested?: string[];
  onRetry: (photo: LocalPhoto) => void;
  onTake: (area: string) => void;
}) {
  const { wide, roomy } = useLayout();
  const [other, setOther] = useState<string | null>(null);
  const full = count >= max;
  const doneKeys = new Set(done.map(area => area.toLowerCase()));
  const suggestedKeys = new Set(suggested.map(area => area.toLowerCase()));
  // Areas typed under "Other" get their own tile once photographed.
  const extra = taken
    .map(photo => photo.area)
    .concat(done)
    .filter(
      area => !areas.some(item => item.toLowerCase() === area.toLowerCase()),
    );
  const tiles = [...areas, ...new Set(extra)];
  const width = wide ? '23.5%' : roomy ? '31.5%' : '48%';

  return (
    <View style={local.areaWrap}>
      <View style={local.areaGrid}>
        {tiles.map(area => {
          const photo = [...taken]
            .reverse()
            .find(item => item.area.toLowerCase() === area.toLowerCase());
          const failed = photo !== undefined && !photo.sent;
          const isDone = doneKeys.has(area.toLowerCase()) && !failed;
          const disabled = busy || isDone || (full && !failed);

          return (
            <Pressable
              key={area}
              accessibilityRole="button"
              accessibilityLabel={
                isDone
                  ? `${area}, photo taken`
                  : failed
                  ? `${area}, photo not sent, tap to try again`
                  : `Take ${area} photo`
              }
              disabled={disabled}
              onPress={() => (failed && photo ? onRetry(photo) : onTake(area))}
              style={({ pressed }) => [
                local.tile,
                { width },
                isDone && local.tileDone,
                failed && local.tileFailed,
                disabled && !isDone && local.tileOff,
                pressed && styles.pressed,
              ]}
            >
              {photo ? (
                <Image source={{ uri: photo.uri }} style={local.tileImage} />
              ) : (
                <View style={local.tilePlaceholder}>
                  <Text style={local.tilePlus}>{isDone ? '✓' : '+'}</Text>
                </View>
              )}
              <View style={local.tileLabelRow}>
                <Text numberOfLines={1} style={local.tileLabel}>
                  {area}
                </Text>
                {isDone && <Text style={local.tileCheck}>✓</Text>}
              </View>
              {failed && <Text style={local.tileError}>Not sent · tap</Text>}
              {!isDone && !failed && suggestedKeys.has(area.toLowerCase()) && (
                <Text style={local.tileHint}>Taken before</Text>
              )}
            </Pressable>
          );
        })}

        {!full && (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Other area"
            disabled={busy}
            onPress={() => setOther(other === null ? '' : null)}
            style={({ pressed }) => [
              local.tile,
              local.tileOther,
              { width },
              pressed && styles.pressed,
            ]}
          >
            <View style={local.tilePlaceholder}>
              <Text style={local.tilePlus}>+</Text>
            </View>
            <View style={local.tileLabelRow}>
              <Text style={local.tileLabel}>Other…</Text>
            </View>
          </Pressable>
        )}
      </View>

      {other !== null && !full && (
        <View style={local.otherRow}>
          <TextInput
            accessibilityLabel="Area name"
            autoFocus
            maxLength={40}
            onChangeText={setOther}
            placeholder="Area name, e.g. Mini bar"
            placeholderTextColor={colors.faint}
            style={[styles.input, styles.flex]}
            value={other}
          />
          <Button
            title="Take"
            small
            busy={busy}
            disabled={!other.trim()}
            onPress={() => {
              onTake(other.trim());
              setOther(null);
            }}
          />
        </View>
      )}

      {full && (
        <Text style={styles.body}>
          All {max} photos taken. Retry any that weren't sent.
        </Text>
      )}
    </View>
  );
}

/** The main action, fixed at the bottom of the screen. */
function Footer({ children }: { children: ReactNode }) {
  const insets = useSafeAreaInsets();
  const { gutter, roomy } = useLayout();

  return (
    <View
      style={[
        local.footer,
        { paddingHorizontal: gutter, paddingBottom: 10 + insets.bottom },
      ]}
    >
      <View style={roomy ? local.footerWide : undefined}>{children}</View>
    </View>
  );
}

const local = StyleSheet.create({
  now: {
    backgroundColor: colors.ivory,
    borderColor: colors.cleaning,
    borderRadius: 12,
    borderWidth: 1.5,
    gap: 8,
    padding: 14,
  },
  nowTop: { alignItems: 'flex-start', flexDirection: 'row', gap: 8 },
  nowNumber: { color: colors.ink, fontSize: 22, fontWeight: '800' },
  nowTrack: {
    backgroundColor: colors.ground,
    borderRadius: 3,
    height: 6,
    overflow: 'hidden',
  },
  nowBar: { borderRadius: 3, height: 6 },
  nowBottom: {
    alignItems: 'center',
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
    justifyContent: 'space-between',
  },
  nowAction: { color: colors.cleaning, fontSize: 14, fontWeight: '700' },
  tileGrid: { flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -4 },
  tileCell: { padding: 4 },
  tile2: {
    alignItems: 'center',
    borderColor: 'transparent',
    borderRadius: 12,
    borderWidth: 2,
    gap: 2,
    minHeight: 86,
    justifyContent: 'center',
    paddingHorizontal: 4,
    paddingVertical: 10,
  },
  tileUrgent: { borderColor: colors.error },
  tileSelected: { borderColor: colors.walnut },
  tileFlag: {
    backgroundColor: colors.error,
    borderRadius: 4,
    color: colors.ivory,
    fontSize: 9,
    fontWeight: '800',
    marginBottom: 2,
    overflow: 'hidden',
    paddingHorizontal: 5,
  },
  tileNumber: { fontSize: 24, fontWeight: '800' },
  tileText: { fontSize: 13, fontWeight: '700' },
  tileType: { color: colors.muted, fontSize: 11 },
  moreTime: {
    alignItems: 'center',
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
  },
  urgentBanner: {
    backgroundColor: colors.errorSoft,
    borderColor: colors.error,
    borderRadius: 12,
    borderWidth: 1.5,
    gap: 2,
    padding: 12,
  },
  urgentTitle: { color: colors.error, fontSize: 14, fontWeight: '800' },
  urgentText: { color: colors.ink, fontSize: 15 },
  tileUntil: {
    color: colors.error,
    fontSize: 11,
    fontWeight: '700',
    textAlign: 'center',
  },
  split: { flex: 1, flexDirection: 'row' },
  tabs: {
    backgroundColor: colors.line,
    borderRadius: 12,
    flexDirection: 'row',
    gap: 4,
    padding: 4,
  },
  tab: {
    alignItems: 'center',
    borderRadius: 9,
    flex: 1,
    flexDirection: 'row',
    gap: 8,
    justifyContent: 'center',
    minHeight: 38,
  },
  tabOn: { backgroundColor: colors.ivory },
  tabText: { color: colors.muted, fontSize: 15, fontWeight: '700' },
  tabTextOn: { color: colors.ink },
  badge: {
    alignItems: 'center',
    backgroundColor: colors.muted,
    borderRadius: 10,
    minWidth: 20,
    paddingHorizontal: 6,
  },
  badgeAlert: { backgroundColor: colors.error },
  badgeText: { color: colors.ivory, fontSize: 12, fontWeight: '800' },
  listColumn: {
    borderRightColor: colors.line,
    borderRightWidth: 1,
    width: 340,
  },
  listContent: { gap: 12, paddingBottom: 24 },
  listHeader: { alignItems: 'flex-end', flexDirection: 'row', gap: 12 },
  centerText: { maxWidth: 320, textAlign: 'center' },

  roomCard: {
    alignItems: 'center',
    backgroundColor: colors.ivory,
    borderColor: colors.line,
    borderRadius: 14,
    borderWidth: 1,
    flexDirection: 'row',
    overflow: 'hidden',
  },
  roomCardSelected: { borderColor: colors.brass, borderWidth: 2 },
  roomStripe: { alignSelf: 'stretch', width: 6 },
  roomBody: { flex: 1, gap: 4, paddingHorizontal: 16, paddingVertical: 14 },
  roomTop: { alignItems: 'center', flexDirection: 'row', gap: 10 },
  roomNumber: { color: colors.ink, fontSize: 21, fontWeight: '800' },
  tags: { flex: 1, flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  tagsColumn: { alignItems: 'flex-end', gap: 6 },
  sentBackLine: { color: colors.error, fontSize: 14, fontWeight: '600' },
  chevron: { color: colors.faint, fontSize: 24, paddingRight: 14 },

  detailContent: {
    alignSelf: 'center',
    gap: 12,
    maxWidth: 760,
    paddingBottom: 24,
    width: '100%',
  },
  back: { alignSelf: 'flex-start', paddingVertical: 4 },
  backText: { color: colors.muted, fontSize: 16, fontWeight: '700' },
  detailHeader: { alignItems: 'flex-start', flexDirection: 'row', gap: 12 },
  detailNumber: { color: colors.ink, fontSize: 26, fontWeight: '800' },
  sentBack: {
    backgroundColor: colors.errorSoft,
    borderColor: '#efc9bf',
    borderRadius: 12,
    borderWidth: 1,
    gap: 4,
    padding: 14,
  },
  sentBackTitle: { color: colors.error, fontSize: 14, fontWeight: '800' },
  sentBackText: { color: colors.ink, fontSize: 16, lineHeight: 22 },

  step: {
    backgroundColor: colors.ivory,
    borderColor: colors.line,
    borderRadius: 14,
    borderWidth: 1,
    gap: 14,
    padding: 16,
  },
  stepLocked: { opacity: 0.5 },
  stepHead: { alignItems: 'flex-start', flexDirection: 'row', gap: 12 },
  stepBadge: {
    alignItems: 'center',
    borderColor: colors.border,
    borderRadius: 15,
    borderWidth: 2,
    height: 30,
    justifyContent: 'center',
    width: 30,
  },
  stepBadgeDone: { backgroundColor: colors.ready, borderColor: colors.ready },
  stepBadgeText: { color: colors.muted, fontSize: 14, fontWeight: '800' },
  stepBadgeTextDone: { color: colors.ivory },

  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    backgroundColor: '#fff',
    borderColor: colors.border,
    borderRadius: 10,
    borderWidth: 1,
    justifyContent: 'center',
    minHeight: 40,
    minWidth: 72,
    paddingHorizontal: 14,
  },
  chipOn: { backgroundColor: colors.walnut, borderColor: colors.walnut },
  chipText: {
    color: colors.ink,
    fontSize: 16,
    fontWeight: '600',
    textAlign: 'center',
  },
  chipTextOn: { color: colors.ivory },

  timer: {
    alignItems: 'center',
    backgroundColor: colors.cleaningSoft,
    borderColor: '#c9dbea',
    borderRadius: 14,
    borderWidth: 1,
    flexDirection: 'row',
    padding: 16,
  },
  timerValue: { color: colors.cleaning, fontSize: 24, fontWeight: '800' },
  timerSide: { alignItems: 'flex-end' },
  timerEta: { color: colors.ink, fontSize: 17, fontWeight: '700' },

  areaWrap: { gap: 12 },
  areaGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 10,
    justifyContent: 'flex-start',
  },
  tile: {
    backgroundColor: '#fff',
    borderColor: colors.border,
    borderRadius: 12,
    borderWidth: 1,
    gap: 6,
    overflow: 'hidden',
    paddingBottom: 10,
  },
  tileDone: { backgroundColor: colors.readySoft, borderColor: colors.ready },
  tileFailed: { borderColor: colors.error, borderWidth: 2 },
  tileOff: { opacity: 0.45 },
  tileOther: { borderStyle: 'dashed' },
  tileImage: { height: 80, width: '100%' },
  tilePlaceholder: {
    alignItems: 'center',
    backgroundColor: colors.ground,
    height: 80,
    justifyContent: 'center',
  },
  tilePlus: { color: colors.muted, fontSize: 24, fontWeight: '300' },
  tileLabelRow: {
    alignItems: 'center',
    flexDirection: 'row',
    gap: 6,
    paddingHorizontal: 10,
  },
  tileLabel: {
    color: colors.ink,
    flexShrink: 1,
    fontSize: 15,
    fontWeight: '700',
    paddingHorizontal: 0,
  },
  tileCheck: { color: colors.ready, fontSize: 15, fontWeight: '800' },
  tileError: {
    color: colors.error,
    fontSize: 13,
    fontWeight: '700',
    paddingHorizontal: 10,
  },
  tileHint: { color: colors.muted, fontSize: 12, paddingHorizontal: 10 },
  otherRow: { alignItems: 'center', flexDirection: 'row', gap: 10 },

  secondary: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  footerWide: { alignSelf: 'flex-end', gap: 6, maxWidth: 360, width: '100%' },
  footer: {
    backgroundColor: colors.ivory,
    borderTopColor: colors.line,
    borderTopWidth: 1,
    gap: 8,
    paddingTop: 12,
  },
  hint: { color: colors.muted, fontSize: 14, textAlign: 'center' },
});

/** Short messages for what changed since the last check. */
function whatIsNew(
  before: { tasks: Map<number, Task>; requests: Map<number, StaffRequest> },
  tasks: Task[],
  requests: StaffRequest[],
): string[] {
  const news: string[] = [];

  for (const task of tasks) {
    const old = before.tasks.get(task.id);

    if (!old) {
      news.push(
        `New room: Room ${task.room.number}${
          task.room.is_urgent ? ' (URGENT)' : ''
        }`,
      );
    } else if (task.room.is_urgent && !old.room.is_urgent) {
      news.push(
        `Room ${task.room.number} is now URGENT${
          task.room.urgent_note ? `: ${task.room.urgent_note}` : ''
        }`,
      );
    } else if (old.status === 'inspection' && task.status === 'assigned') {
      news.push(
        `Room ${task.room.number} was sent back: ${task.send_back_note ?? ''}`,
      );
    }
  }

  for (const [id, old] of before.tasks) {
    if (old.status === 'inspection' && !tasks.some(task => task.id === id)) {
      news.push(`Room ${old.room.number} was approved. Good job!`);
    }
  }

  for (const item of requests) {
    const old = before.requests.get(item.id);

    if (!old && item.incoming && item.status === 'open') {
      news.push(`New request from ${item.from}: ${item.message}`);
    } else if (
      old &&
      !item.incoming &&
      old.status === 'open' &&
      item.status === 'declined'
    ) {
      news.push(
        `${item.confirmed_by ?? 'Someone'} declined your request: ${
          item.reply ?? item.message
        }`,
      );
    } else if (
      old &&
      !item.incoming &&
      old.status === 'open' &&
      item.status === 'confirmed'
    ) {
      news.push(
        item.reply
          ? `${item.confirmed_by ?? 'Someone'} replied: ${item.reply}`
          : `${item.confirmed_by ?? 'Someone'} got your request: ${
              item.message
            }`,
      );
    }
  }

  return news;
}

/** "needed in 12 min", or "needed now" once the time has passed. */
function countdown(until: string): string {
  const minutes = Math.round((new Date(until).getTime() - Date.now()) / 60000);

  return minutes > 0 ? `needed in ${minutes} min` : 'needed now';
}

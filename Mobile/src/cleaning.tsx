import { useCallback, useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Alert, AppState, Image, Pressable, Text, View } from 'react-native';
import HmsDevice from '../specs/NativeHmsDevice';
import { api } from './api';
import type { Credentials } from './api';
import { Button, styles } from './ui';

const REFRESH_MS = 30000;
const ETA_CHOICES = [15, 30, 45, 60, 90, 120];

type Kind = 'before' | 'after';

export type Task = {
  id: number;
  room: { id: number; number: string; floor: string | null; is_urgent: boolean };
  type: 'checkout' | 'stay_over';
  type_label: string;
  status: 'assigned' | 'cleaning' | 'inspection';
  status_label: string;
  eta_at: string | null;
  started_at: string | null;
  send_back_note: string | null;
  photos: { before: number; after: number; max: number };
};

type LocalPhoto = { uri: string; kind: Kind; sent: boolean };

type Run = (action: () => Promise<string | void>) => Promise<void>;

/**
 * The housekeeper's rooms and the cleaning steps: scan the room, before photos, ETA, start,
 * after photos, then scan the same room again to finish.
 */
export function Rooms({
  busy,
  children,
  credentials,
  run,
  timeZone,
}: {
  busy: boolean;
  children: ReactNode;
  credentials: Credentials;
  run: Run;
  timeZone: string;
}) {
  const [tasks, setTasks] = useState<Task[] | null>(null);
  const [openId, setOpenId] = useState<number | null>(null);
  const [scanned, setScanned] = useState<{ id: number; code: string } | null>(
    null,
  );
  const [eta, setEta] = useState(30);
  const [photos, setPhotos] = useState<Record<number, LocalPhoto[]>>({});

  const load = useCallback(
    () =>
      api<{ tasks: Task[] }>('GET', 'rooms', credentials).then(result =>
        setTasks(result.tasks),
      ),
    [credentials],
  );

  // Keep the list fresh, so a room assigned on the web shows up without a tap.
  useEffect(() => {
    load().catch(() => setTasks(current => current ?? []));

    const refresh = () => {
      if (!busy && AppState.currentState === 'active') {
        load().catch(() => {});
      }
    };
    const timer = setInterval(refresh, REFRESH_MS);

    return () => clearInterval(timer);
  }, [load, busy]);

  const replace = (next: Task) =>
    setTasks(current =>
      (current ?? []).map(task => (task.id === next.id ? next : task)),
    );

  const done = async () => {
    await HmsDevice.clearPhotos();
    setPhotos({});
    setScanned(null);
    setOpenId(null);
    await load().catch(() => {});
  };

  /** Opens the scanner; returns the code, or null when the scan was cancelled. */
  const scan = async () => HmsDevice.scanQr();

  const scanRoom = () =>
    run(async () => {
      const code = await scan();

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

      return `This is Room ${task.room.number}.`;
    });

  const upload = async (task: Task, photo: LocalPhoto) => {
    const form = new FormData();
    form.append('kind', photo.kind);
    form.append('photo', {
      uri: photo.uri,
      name: 'photo.jpg',
      type: 'image/jpeg',
    } as unknown as Blob);

    // A failed upload stays on the device, marked unsent, with a button to try again.
    const result = await api<{ message: string; task: Task }>(
      'POST',
      `tasks/${task.id}/photos`,
      credentials,
      form,
    );

    replace(result.task);
    setPhotos(current => ({
      ...current,
      [task.id]: (current[task.id] ?? []).map(item =>
        item.uri === photo.uri ? { ...item, sent: true } : item,
      ),
    }));

    return result.message;
  };

  const takePhoto = (task: Task, kind: Kind) =>
    run(async () => {
      const uri = await HmsDevice.takePhoto();

      if (!uri) {
        return;
      }

      const photo = { uri, kind, sent: false };
      setPhotos(current => ({
        ...current,
        [task.id]: [...(current[task.id] ?? []), photo],
      }));

      return upload(task, photo);
    });

  const retry = (task: Task, photo: LocalPhoto) =>
    run(() => upload(task, photo));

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
      const code = await scan();

      if (!code) {
        return;
      }

      const result = await api<{ message: string; task: Task }>(
        'POST',
        `tasks/${task.id}/finish`,
        credentials,
        { code },
      );

      await done();

      return result.message;
    });

  const refuse = (task: Task) =>
    Alert.alert(
      `Room ${task.room.number}: Do Not Disturb?`,
      'Use this when the guest has a Do Not Disturb sign or refuses cleaning.',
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

  const task = tasks?.find(item => item.id === openId);

  if (task) {
    const code = scanned?.id === task.id ? scanned.code : null;
    const local = (photos[task.id] ?? []).filter(photo =>
      task.status === 'assigned'
        ? photo.kind === 'before'
        : photo.kind === 'after',
    );

    return (
      <View style={styles.card}>
        <Button
          title="‹ All my rooms"
          onPress={() => setOpenId(null)}
          busy={busy}
          plain
        />
        <RoomTitle task={task} />

        {task.send_back_note && task.status === 'assigned' && (
          <Text style={styles.sentBack}>Sent back: {task.send_back_note}</Text>
        )}

        {task.status === 'assigned' && !code && (
          <>
            <Text style={styles.body}>
              Go to Room {task.room.number} and scan the QR code inside.
            </Text>
            <Button title="Scan room QR" onPress={scanRoom} busy={busy} />
          </>
        )}

        {task.status === 'assigned' && code && (
          <>
            <PhotoStep
              busy={busy}
              count={task.photos.before}
              kind="before"
              local={local}
              max={task.photos.max}
              onRetry={photo => retry(task, photo)}
              onTake={() => takePhoto(task, 'before')}
            />
            <Text style={styles.subtitle}>How long will it take?</Text>
            <View style={styles.chips}>
              {ETA_CHOICES.map(minutes => (
                <Pressable
                  key={minutes}
                  accessibilityRole="button"
                  accessibilityState={{ selected: eta === minutes }}
                  onPress={() => setEta(minutes)}
                  style={[styles.chip, eta === minutes && styles.chipOn]}
                >
                  <Text
                    style={[
                      styles.chipText,
                      eta === minutes && styles.chipTextOn,
                    ]}
                  >
                    {minutes} min
                  </Text>
                </Pressable>
              ))}
            </View>
            <Button
              title={busy ? 'Please wait…' : 'Start cleaning'}
              onPress={() => start(task, code)}
              busy={busy}
            />
          </>
        )}

        {task.status === 'cleaning' && (
          <>
            <Text style={[styles.status, styles.statusOn]}>
              Cleaning since {formatTime(task.started_at, timeZone)}
            </Text>
            <Text style={styles.body}>
              Done by {formatTime(task.eta_at, timeZone)}
            </Text>
            <PhotoStep
              busy={busy}
              count={task.photos.after}
              kind="after"
              local={local}
              max={task.photos.max}
              onRetry={photo => retry(task, photo)}
              onTake={() => takePhoto(task, 'after')}
            />
            <Text style={styles.body}>
              When you're done, scan Room {task.room.number}'s QR code again.
            </Text>
            <Button
              title={busy ? 'Please wait…' : 'Scan QR to finish'}
              onPress={() => finish(task)}
              busy={busy}
            />
          </>
        )}

        {task.status === 'inspection' && (
          <Text style={styles.body}>
            Done. Waiting for a supervisor or Front Office to check it.
          </Text>
        )}

        {task.type === 'stay_over' && task.status !== 'inspection' && (
          <Button
            title="Do Not Disturb / refused"
            onPress={() => refuse(task)}
            busy={busy}
            plain
          />
        )}
      </View>
    );
  }

  return (
    <>
      {children}
      <View style={styles.card}>
        <Text style={styles.title}>My rooms</Text>
        {tasks === null ? (
          <Text style={styles.body}>Loading your rooms…</Text>
        ) : tasks.length === 0 ? (
          <Text style={styles.body}>
            No rooms yet. They appear here when you're assigned one.
          </Text>
        ) : (
          tasks.map(item => (
            <Pressable
              key={item.id}
              accessibilityRole="button"
              onPress={() => setOpenId(item.id)}
              style={({ pressed }) => [
                styles.roomRow,
                item.room.is_urgent && styles.roomUrgent,
                pressed && styles.pressed,
              ]}
            >
              <RoomTitle task={item} />
            </Pressable>
          ))
        )}
        {tasks !== null && tasks.length > 0 && (
          <Button title="Scan room QR" onPress={scanRoom} busy={busy} />
        )}
        <Button
          title="Refresh"
          onPress={() =>
            run(async () => {
              await load();
            })
          }
          busy={busy}
          plain
        />
      </View>
    </>
  );
}

function RoomTitle({ task }: { task: Task }) {
  return (
    <View style={styles.roomTitle}>
      <View style={styles.roomTitleRow}>
        <Text style={styles.title}>Room {task.room.number}</Text>
        {task.room.is_urgent && <Text style={styles.urgent}>URGENT</Text>}
      </View>
      <Text style={styles.body}>
        {[task.room.floor, task.type_label, task.status_label]
          .filter(Boolean)
          .join(' · ')}
      </Text>
    </View>
  );
}

function PhotoStep({
  busy,
  count,
  kind,
  local,
  max,
  onRetry,
  onTake,
}: {
  busy: boolean;
  count: number;
  kind: Kind;
  local: LocalPhoto[];
  max: number;
  onRetry: (photo: LocalPhoto) => void;
  onTake: () => void;
}) {
  const failed = local.filter(photo => !photo.sent);

  return (
    <View style={styles.field}>
      <Text style={styles.subtitle}>
        {kind === 'before' ? 'Before' : 'After'} photos: {count} of {max}
      </Text>
      <Text style={styles.body}>
        {kind === 'before'
          ? 'Take 1 to 5 photos of the room before you clean.'
          : 'Take 1 to 5 photos of the clean room.'}
      </Text>
      {local.length > 0 && (
        <View style={styles.thumbs}>
          {local.map(photo => (
            <Image
              key={photo.uri}
              source={{ uri: photo.uri }}
              style={[styles.thumb, !photo.sent && styles.thumbFailed]}
            />
          ))}
        </View>
      )}
      {failed.map(photo => (
        <Button
          key={photo.uri}
          title="Photo not sent. Try again"
          onPress={() => onRetry(photo)}
          busy={busy}
        />
      ))}
      {count < max && (
        <Button
          title={`Take ${kind} photo`}
          onPress={onTake}
          busy={busy}
          plain
        />
      )}
    </View>
  );
}

function formatTime(value: string | null, timeZone: string): string {
  if (!value) {
    return '–';
  }

  return new Date(value).toLocaleTimeString('en-US', {
    timeZone,
    hour: 'numeric',
    minute: '2-digit',
  });
}

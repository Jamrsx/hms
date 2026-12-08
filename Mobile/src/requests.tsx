import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { api } from './api';
import type { Credentials } from './api';
import { formatTime } from './screens';
import { Button, Card, colors, Eyebrow, styles, Tag } from './ui';
import type { Tone } from './ui';

export type StaffRequest = {
  id: number;
  incoming: boolean;
  message: string;
  room: string | null;
  status: 'open' | 'confirmed' | 'declined' | 'done';
  from: string;
  to: string;
  confirmed_by: string | null;
  reply: string | null;
  created_at: string | null;
  can_confirm: boolean;
  can_complete: boolean;
};

type Run = (action: () => Promise<string | void>) => Promise<void>;

const STATUS: Record<StaffRequest['status'], { label: string; tone: Tone }> = {
  open: { label: 'WAITING', tone: 'brass' },
  confirmed: { label: 'CONFIRMED', tone: 'cleaning' },
  declined: { label: 'DECLINED', tone: 'error' },
  done: { label: 'DONE', tone: 'ready' },
};

const QUICK = [
  'Need towels',
  'Need toiletries',
  'Need bed linens',
  'Need cleaning supplies',
];

/** Two-way requests: send one to a supervisor or Front Office, and confirm the ones sent to you. */
export function RequestsView({
  busy,
  credentials,
  requests,
  rooms,
  run,
  timeZone,
  onChange,
}: {
  busy: boolean;
  credentials: Credentials;
  requests: StaffRequest[];
  rooms: { id: number; number: string }[];
  run: Run;
  timeZone: string;
  onChange: (next: StaffRequest[]) => void;
}) {
  const [side, setSide] = useState<'housekeeping' | 'front_office'>(
    'housekeeping',
  );
  const [message, setMessage] = useState('');
  const [roomId, setRoomId] = useState<number | null>(null);
  const incoming = requests.filter(item => item.incoming);
  const sent = requests.filter(item => !item.incoming);

  const send = () =>
    run(async () => {
      const result = await api<{ message: string; requests: StaffRequest[] }>(
        'POST',
        'requests',
        credentials,
        { to_side: side, message: message.trim(), room_id: roomId },
      );

      onChange(result.requests);
      setMessage('');
      setRoomId(null);

      return result.message;
    });

  const act = (item: StaffRequest, action: 'confirm' | 'complete') =>
    run(async () => {
      const result = await api<{ message: string; requests: StaffRequest[] }>(
        'POST',
        `requests/${item.id}/${action}`,
        credentials,
      );

      onChange(result.requests);

      return result.message;
    });

  return (
    <>
      {incoming.length > 0 && (
        <View style={local.group}>
          <Eyebrow>For you</Eyebrow>
          {incoming.map(item => (
            <RequestCard key={item.id} item={item} timeZone={timeZone}>
              {item.can_confirm && (
                <Button
                  title="Got it"
                  onPress={() => act(item, 'confirm')}
                  busy={busy}
                  small
                />
              )}
              {item.can_complete && (
                <Button
                  title="Mark done"
                  onPress={() => act(item, 'complete')}
                  busy={busy}
                  small
                  plain
                />
              )}
            </RequestCard>
          ))}
        </View>
      )}

      <Card>
        <View style={styles.field}>
          <Eyebrow>New request</Eyebrow>
          <Text style={styles.subtitle}>Ask for something</Text>
        </View>
        <View style={local.segment} accessibilityRole="radiogroup">
          {(
            [
              ['housekeeping', 'My supervisor'],
              ['front_office', 'Front Office'],
            ] as const
          ).map(([value, label]) => (
            <Pressable
              key={value}
              accessibilityRole="radio"
              accessibilityState={{ checked: side === value }}
              onPress={() => setSide(value)}
              style={[local.segmentItem, side === value && local.segmentOn]}
            >
              <Text
                style={[
                  local.segmentText,
                  side === value && local.segmentTextOn,
                ]}
              >
                {label}
              </Text>
            </Pressable>
          ))}
        </View>
        <View style={local.quick}>
          {QUICK.map(text => (
            <Pressable
              key={text}
              accessibilityRole="button"
              onPress={() => setMessage(text)}
              style={({ pressed }) => [
                local.quickChip,
                pressed && styles.pressed,
              ]}
            >
              <Text style={local.quickText}>{text}</Text>
            </Pressable>
          ))}
        </View>
        <TextInput
          accessibilityLabel="Request message"
          maxLength={500}
          multiline
          onChangeText={setMessage}
          placeholder="Type what you need…"
          placeholderTextColor={colors.faint}
          style={[styles.input, local.message]}
          value={message}
        />
        {rooms.length > 0 && (
          <View style={local.quick}>
            <Text style={styles.label}>For room (optional):</Text>
            {rooms.map(room => (
              <Pressable
                key={room.id}
                accessibilityRole="radio"
                accessibilityState={{ checked: roomId === room.id }}
                onPress={() => setRoomId(roomId === room.id ? null : room.id)}
                style={[local.roomChip, roomId === room.id && local.segmentOn]}
              >
                <Text
                  style={[
                    local.segmentText,
                    roomId === room.id && local.segmentTextOn,
                  ]}
                >
                  {room.number}
                </Text>
              </Pressable>
            ))}
          </View>
        )}
        <Button
          title={busy ? 'Sending…' : 'Send request'}
          onPress={send}
          busy={busy}
          disabled={!message.trim()}
        />
      </Card>

      {sent.length > 0 && (
        <View style={local.group}>
          <Eyebrow>Sent by you</Eyebrow>
          {sent.map(item => (
            <RequestCard key={item.id} item={item} timeZone={timeZone}>
              {item.can_complete && (
                <Button
                  title="Mark done"
                  onPress={() => act(item, 'complete')}
                  busy={busy}
                  small
                  plain
                />
              )}
            </RequestCard>
          ))}
        </View>
      )}
    </>
  );
}

function RequestCard({
  children,
  item,
  timeZone,
}: {
  children?: React.ReactNode;
  item: StaffRequest;
  timeZone: string;
}) {
  const status = STATUS[item.status];
  const waiting = item.incoming && item.status === 'open';

  return (
    <View style={[local.card, waiting && local.cardNew]}>
      <View style={local.cardTop}>
        <Tag text={status.label} tone={status.tone} />
        {item.room && <Tag text={`ROOM ${item.room}`} />}
        <Text style={local.time}>{formatTime(item.created_at, timeZone)}</Text>
      </View>
      <Text style={local.cardMessage}>{item.message}</Text>
      <Text style={styles.body}>
        {item.incoming ? `From ${item.from}` : `To ${item.to}`}
        {item.confirmed_by && item.status !== 'open'
          ? ` · ${item.status === 'declined' ? 'Declined' : 'Confirmed'} by ${
              item.confirmed_by
            }`
          : ''}
      </Text>
      {item.reply ? (
        <Text
          style={[
            local.reply,
            item.status === 'declined' && local.replyDeclined,
          ]}
        >
          {item.status === 'declined' ? 'Reason: ' : 'Reply: '}
          {item.reply}
        </Text>
      ) : null}
      {children && <View style={local.actions}>{children}</View>}
    </View>
  );
}

const local = StyleSheet.create({
  group: { gap: 10 },
  card: {
    backgroundColor: colors.ivory,
    borderColor: colors.line,
    borderRadius: 14,
    borderWidth: 1,
    gap: 8,
    padding: 16,
  },
  cardNew: { borderColor: colors.brass, borderWidth: 2 },
  cardTop: { alignItems: 'center', flexDirection: 'row', gap: 8 },
  time: { color: colors.faint, flex: 1, fontSize: 13, textAlign: 'right' },
  cardMessage: { color: colors.ink, fontSize: 17, fontWeight: '600' },
  reply: {
    backgroundColor: colors.ground,
    borderRadius: 10,
    color: colors.ink,
    fontSize: 15,
    fontWeight: '600',
    padding: 10,
  },
  replyDeclined: { backgroundColor: colors.errorSoft, color: colors.error },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  segment: {
    backgroundColor: colors.ground,
    borderRadius: 12,
    flexDirection: 'row',
    gap: 4,
    padding: 4,
  },
  segmentItem: {
    alignItems: 'center',
    borderRadius: 9,
    flex: 1,
    justifyContent: 'center',
    minHeight: 38,
  },
  segmentOn: { backgroundColor: colors.walnut },
  segmentText: { color: colors.ink, fontSize: 15, fontWeight: '700' },
  segmentTextOn: { color: colors.ivory },
  quick: {
    alignItems: 'center',
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
  },
  quickChip: {
    backgroundColor: colors.brassSoft,
    borderRadius: 999,
    minHeight: 40,
    justifyContent: 'center',
    paddingHorizontal: 14,
  },
  quickText: { color: '#7a5c2c', fontSize: 14, fontWeight: '700' },
  roomChip: {
    alignItems: 'center',
    borderColor: colors.border,
    borderRadius: 10,
    borderWidth: 1,
    justifyContent: 'center',
    minHeight: 40,
    minWidth: 48,
    paddingHorizontal: 10,
  },
  message: { minHeight: 88, paddingTop: 12, textAlignVertical: 'top' },
});

import { useState } from 'react';
import {
  Image,
  KeyboardAvoidingView,
  Modal,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import HmsDevice from '../specs/NativeHmsDevice';
import { api } from './api';
import type { Credentials } from './api';
import { Button, colors, Eyebrow, styles } from './ui';

const MAX_PHOTOS = 3;
const QUICK = ['Broken', 'Leaking', 'Not working', 'Stained', 'Missing'];

/** Missing items stand out on the website: Front Office may need to charge or report them. */
const KINDS = [
  ['damaged', 'Damaged'],
  ['missing', 'Missing item'],
  ['repair', 'Needs repair'],
  ['other', 'Other'],
] as const;

type Run = (action: () => Promise<string | void>) => Promise<void>;

/** Report a problem in a room, with up to 3 photos. Front Office sees it on the website. */
export function ProblemSheet({
  busy,
  credentials,
  room,
  run,
  onClose,
}: {
  busy: boolean;
  credentials: Credentials;
  room: { id: number; number: string } | null;
  run: Run;
  onClose: () => void;
}) {
  const insets = useSafeAreaInsets();
  const [description, setDescription] = useState('');
  const [kind, setKind] = useState<(typeof KINDS)[number][0]>('damaged');
  const [photos, setPhotos] = useState<string[]>([]);

  const close = () => {
    setDescription('');
    setKind('damaged');
    setPhotos([]);
    onClose();
  };

  const take = () =>
    run(async () => {
      const uri = await HmsDevice.takePhoto();

      if (uri) {
        setPhotos(current => [...current, uri].slice(0, MAX_PHOTOS));
      }
    });

  const submit = () =>
    run(async () => {
      if (!room) {
        return;
      }

      const form = new FormData();
      form.append('room_id', String(room.id));
      form.append('description', description.trim());
      form.append('kind', kind);
      photos.forEach((uri, index) =>
        form.append('photos[]', {
          uri,
          name: `problem-${index}.jpg`,
          type: 'image/jpeg',
        } as unknown as Blob),
      );

      const result = await api<{ message: string }>(
        'POST',
        'problems',
        credentials,
        form,
      );

      close();

      return result.message;
    });

  return (
    <Modal animationType="slide" onRequestClose={close} visible={room !== null}>
      <View style={[local.page, { paddingTop: insets.top }]}>
        <View style={local.head}>
          <View style={styles.flex}>
            <Eyebrow>Report a problem</Eyebrow>
            <Text style={styles.title}>Room {room?.number}</Text>
          </View>
          <Button title="Cancel" onPress={close} variant="ghost" small />
        </View>
        <KeyboardAvoidingView behavior="padding" style={styles.flex}>
          <ScrollView
            contentContainerStyle={local.body}
            keyboardShouldPersistTaps="handled"
          >
            <Text style={styles.body}>
              Describe what is wrong, for example a broken lamp or a leaking
              tap. Front Office and your supervisor will see it.
            </Text>
            <Text style={styles.label}>Type of problem</Text>
            <View style={local.kinds} accessibilityRole="radiogroup">
              {KINDS.map(([value, label]) => (
                <Pressable
                  key={value}
                  accessibilityRole="radio"
                  accessibilityState={{ checked: kind === value }}
                  onPress={() => setKind(value)}
                  style={[local.kind, kind === value && local.kindOn]}
                >
                  <Text
                    style={[local.kindText, kind === value && local.kindTextOn]}
                  >
                    {label}
                  </Text>
                </Pressable>
              ))}
            </View>
            <View style={local.quick}>
              {QUICK.map(word => (
                <Pressable
                  key={word}
                  accessibilityRole="button"
                  onPress={() =>
                    setDescription(current =>
                      current
                        ? `${current.trim()} ${word.toLowerCase()}`
                        : word,
                    )
                  }
                  style={({ pressed }) => [
                    local.chip,
                    pressed && styles.pressed,
                  ]}
                >
                  <Text style={local.chipText}>{word}</Text>
                </Pressable>
              ))}
            </View>
            <TextInput
              accessibilityLabel="What is wrong"
              autoFocus
              maxLength={1000}
              multiline
              onChangeText={setDescription}
              placeholder="What is wrong, and where?"
              placeholderTextColor={colors.faint}
              style={[styles.input, local.input]}
              value={description}
            />
            <Text style={styles.subtitle}>
              Photos ({photos.length} of {MAX_PHOTOS})
            </Text>
            <View style={local.photos}>
              {photos.map(uri => (
                <Image key={uri} source={{ uri }} style={local.photo} />
              ))}
              {photos.length < MAX_PHOTOS && (
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel="Take a photo of the problem"
                  disabled={busy}
                  onPress={take}
                  style={({ pressed }) => [
                    local.add,
                    pressed && styles.pressed,
                  ]}
                >
                  <Text style={local.addPlus}>+</Text>
                  <Text style={local.addText}>Photo</Text>
                </Pressable>
              )}
            </View>
          </ScrollView>
          <View style={[local.foot, { paddingBottom: 12 + insets.bottom }]}>
            <Button
              title={busy ? 'Sending…' : 'Send report'}
              onPress={submit}
              busy={busy}
              disabled={!description.trim()}
            />
          </View>
        </KeyboardAvoidingView>
      </View>
    </Modal>
  );
}

const local = StyleSheet.create({
  kinds: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  kind: {
    backgroundColor: colors.ivory,
    borderColor: colors.border,
    borderRadius: 10,
    borderWidth: 1,
    justifyContent: 'center',
    minHeight: 40,
    paddingHorizontal: 14,
  },
  kindOn: { backgroundColor: colors.walnut, borderColor: colors.walnut },
  kindText: { color: colors.ink, fontSize: 14, fontWeight: '700' },
  kindTextOn: { color: colors.ivory },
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
  quick: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    backgroundColor: colors.errorSoft,
    borderRadius: 999,
    justifyContent: 'center',
    minHeight: 40,
    paddingHorizontal: 14,
  },
  chipText: { color: colors.error, fontSize: 14, fontWeight: '700' },
  input: { minHeight: 110, paddingTop: 12, textAlignVertical: 'top' },
  photos: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  photo: { borderRadius: 10, height: 96, width: 96 },
  add: {
    alignItems: 'center',
    backgroundColor: colors.ivory,
    borderColor: colors.border,
    borderRadius: 10,
    borderStyle: 'dashed',
    borderWidth: 1.5,
    height: 96,
    justifyContent: 'center',
    width: 96,
  },
  addPlus: { color: colors.muted, fontSize: 24, fontWeight: '300' },
  addText: { color: colors.muted, fontSize: 13, fontWeight: '700' },
  foot: {
    backgroundColor: colors.ivory,
    borderTopColor: colors.line,
    borderTopWidth: 1,
    paddingHorizontal: 16,
    paddingTop: 12,
  },
});

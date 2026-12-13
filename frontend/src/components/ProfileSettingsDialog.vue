<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { avatars, genres, themes, type AvatarKey, type ProfileSettings, type SettingsSection } from '../lib/profile'
import ProfileAvatar from './ProfileAvatar.vue'
import ProfileCard from './ProfileCard.vue'

const props = defineProps<{
  profile: ProfileSettings & { name: string }
  initialSection: SettingsSection
  saving: boolean
  error: string
  fieldErrors: Record<string, string[]>
}>()
const emit = defineEmits<{ close: []; save: [settings: ProfileSettings] }>()

const sections = [
  { id: 'appearance', label: 'Оформление', fields: ['avatar_key', 'profile_theme'] },
  { id: 'profile', label: 'Профиль', fields: ['bio', 'favorite_artist', 'favorite_genres'] },
  { id: 'privacy', label: 'Приватность', fields: ['is_profile_public'] },
] as const
const avatarOptions = [
  { key: null, label: 'Маскот Encore' },
  ...(Object.keys(avatars) as AvatarKey[]).map(key => ({ key, label: avatars[key] })),
]
const bioLimit = 280

const { bio, favorite_artist, favorite_genres, profile_theme, avatar_key, is_profile_public } = props.profile
const draft = ref<ProfileSettings>({
  bio, favorite_artist, favorite_genres: [...favorite_genres], profile_theme, avatar_key: avatar_key ?? null, is_profile_public,
})
const activeSection = ref(props.initialSection)
const dialog = ref<HTMLDialogElement | null>(null)
const title = ref<HTMLHeadingElement | null>(null)
const errorNotice = ref<HTMLParagraphElement | null>(null)
const content = ref<HTMLDivElement | null>(null)

const genreError = computed(() => [...new Set(Object.entries(props.fieldErrors)
  .filter(([field]) => field === 'favorite_genres' || field.startsWith('favorite_genres.'))
  .flatMap(([, errors]) => errors))].join(' '))

onMounted(() => {
  dialog.value?.showModal()
  title.value?.focus()
})

onBeforeUnmount(() => dialog.value?.close())

function selectSection(section: SettingsSection): void {
  if (activeSection.value === section) return
  activeSection.value = section
  if (content.value) content.value.scrollTop = 0
}

watch(() => props.error, async (error) => {
  if (!error) return
  const invalidFields = Object.keys(props.fieldErrors).map(field => field.split('.')[0])
  const invalidSections = sections.filter(section => section.fields.some(field => invalidFields.includes(field)))
  const target = invalidSections.find(section => section.id === activeSection.value) ?? invalidSections[0]
  if (target) selectSection(target.id)
  await nextTick()
  errorNotice.value?.focus()
})

function close(): void {
  if (!props.saving) emit('close')
}
</script>

<template>
  <Teleport to="body">
    <dialog ref="dialog" class="profile-settings rounded-(--radius) border border-(--border) bg-(--surface) text-(--text) shadow-2xl"
      aria-labelledby="profile-settings-title" @cancel.prevent="close">
      <form class="grid min-h-0 grid-rows-[auto_minmax(0,1fr)_auto]" @submit.prevent="emit('save', draft)">
        <div class="flex items-center justify-between gap-3 border-b border-(--border) px-4 py-3 sm:px-6">
          <h2 id="profile-settings-title" ref="title" tabindex="-1" class="section-title">Настройки профиля</h2>
          <button type="button" class="button button-secondary size-11 shrink-0 rounded-full! p-0! text-xl!"
            aria-label="Закрыть настройки" :disabled="saving" @click="close">×</button>
        </div>

        <div class="grid min-h-0 grid-rows-[auto_minmax(0,1fr)] md:grid-cols-[11rem_minmax(0,1fr)] md:grid-rows-1">
          <nav aria-label="Разделы настроек"
            class="grid grid-cols-3 gap-1 border-b border-(--border) p-2 md:flex md:flex-col md:border-r md:border-b-0 md:p-3">
            <button v-for="section in sections" :key="section.id" type="button" :aria-pressed="activeSection === section.id"
              class="min-h-11 rounded-lg px-1 text-[.8rem] font-semibold text-(--muted) hover:bg-(--surface-raised) aria-pressed:bg-(--on-accent) aria-pressed:text-(--accent-strong) md:px-3 md:text-left md:text-sm"
              @click="selectSection(section.id)">{{ section.label }}</button>
          </nav>

          <div ref="content" class="min-h-0 overflow-y-auto overscroll-contain px-4 py-4 sm:px-6 sm:py-5">
            <fieldset :disabled="saving" class="grid gap-4">
              <section v-if="activeSection === 'appearance'" class="grid gap-5">
                <div class="grid gap-2">
                  <h3 class="font-bold">Предпросмотр</h3>
                  <ProfileCard :name="profile.name" :bio="null" :theme="draft.profile_theme" :avatar-key="draft.avatar_key" preview />
                </div>
                <fieldset :aria-describedby="fieldErrors.avatar_key ? 'avatar-error' : undefined">
                  <legend class="mb-2 font-bold">Аватар</legend>
                  <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,5rem),1fr))] gap-2">
                    <label v-for="option in avatarOptions" :key="option.key ?? 'mascot'" class="profile-option rounded-xl p-2">
                      <input v-model="draft.avatar_key" type="radio" name="avatar_key" :value="option.key" class="sr-only">
                      <ProfileAvatar :avatar-key="option.key" class="w-10 border border-white/15" />
                      <span>{{ option.label }}</span>
                    </label>
                  </div>
                  <p v-if="fieldErrors.avatar_key" id="avatar-error" class="notice notice-error mt-2">{{ fieldErrors.avatar_key[0] }}</p>
                </fieldset>
                <fieldset :aria-describedby="fieldErrors.profile_theme ? 'theme-error' : undefined">
                  <legend class="mb-2 font-bold">Обложка</legend>
                  <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <label v-for="(label, theme) in themes" :key="theme" class="profile-option rounded-xl p-2">
                      <input v-model="draft.profile_theme" type="radio" name="profile_theme" :value="theme" class="sr-only">
                      <span class="profile-cover h-7 w-full rounded-md border border-white/15" :data-profile-theme="theme" aria-hidden="true" />
                      <span>{{ label }}</span>
                    </label>
                  </div>
                  <p v-if="fieldErrors.profile_theme" id="theme-error" class="notice notice-error mt-2">{{ fieldErrors.profile_theme[0] }}</p>
                </fieldset>
              </section>

              <section v-else-if="activeSection === 'profile'" class="grid gap-4" aria-label="О себе и музыкальный вкус">
                <div class="grid gap-2">
                  <label for="profile-bio" class="field">О себе</label>
                  <textarea id="profile-bio" v-model="draft.bio" class="input" name="bio" :maxlength="bioLimit" rows="3"
                    :aria-invalid="!!fieldErrors.bio" :aria-describedby="fieldErrors.bio ? 'bio-limit bio-error' : 'bio-limit'" />
                  <span id="bio-limit" class="muted justify-self-end text-sm tabular-nums">
                    <span class="sr-only">Символов в описании: </span>{{ draft.bio?.length ?? 0 }}/{{ bioLimit }}
                  </span>
                  <span v-if="fieldErrors.bio" id="bio-error" class="notice notice-error">{{ fieldErrors.bio[0] }}</span>
                </div>
                <label class="field">
                  Любимый исполнитель
                  <input v-model="draft.favorite_artist" class="input" name="favorite_artist" maxlength="100"
                    :aria-invalid="!!fieldErrors.favorite_artist" :aria-describedby="fieldErrors.favorite_artist ? 'artist-error' : undefined">
                  <span v-if="fieldErrors.favorite_artist" id="artist-error" class="notice notice-error">{{ fieldErrors.favorite_artist[0] }}</span>
                </label>
                <fieldset :aria-describedby="genreError ? 'genre-limit genre-error' : 'genre-limit'">
                  <legend class="mb-1 text-sm font-semibold">Любимые жанры</legend>
                  <p id="genre-limit" class="muted mb-2 text-sm">Выберите до трёх жанров</p>
                  <div class="flex flex-wrap gap-2">
                    <label v-for="(label, genre) in genres" :key="genre" class="profile-option min-h-11 content-center rounded-full px-3 py-2">
                      <input v-model="draft.favorite_genres" type="checkbox" name="favorite_genres" :value="genre" class="sr-only"
                        :disabled="draft.favorite_genres.length >= 3 && !draft.favorite_genres.includes(genre)">
                      <span>{{ label }}</span>
                    </label>
                  </div>
                  <p v-if="genreError" id="genre-error" class="notice notice-error mt-2">{{ genreError }}</p>
                </fieldset>
              </section>

              <section v-else aria-label="Видимость профиля">
                <label class="panel-raised flex cursor-pointer items-start gap-3">
                  <input v-model="draft.is_profile_public" type="checkbox" name="is_profile_public" class="mt-1 size-4 shrink-0 accent-(--accent)"
                    :aria-describedby="fieldErrors.is_profile_public ? 'visibility-hint visibility-error' : 'visibility-hint'">
                  <span>
                    <strong>Показывать профиль участникам Encore</strong>
                    <small id="visibility-hint" class="muted mt-1 block">Участники увидят карточку, общие итоги игр и опубликованные квизы.</small>
                  </span>
                </label>
                <p v-if="fieldErrors.is_profile_public" id="visibility-error" class="notice notice-error mt-2">{{ fieldErrors.is_profile_public[0] }}</p>
              </section>
            </fieldset>
          </div>
        </div>

        <div class="grid gap-2 border-t border-(--border) px-4 py-3 sm:px-6">
          <p v-if="error" ref="errorNotice" role="alert" tabindex="-1" class="notice notice-error">{{ error }}</p>
          <button type="submit" class="button button-primary justify-self-end" :disabled="saving">{{ saving ? 'Сохранение…' : 'Сохранить' }}</button>
        </div>
      </form>
    </dialog>
  </Teleport>
</template>

<style scoped>
.profile-settings {
  position: fixed;
  inset: 0;
  width: min(54rem, 100% - 1rem);
  height: min(40rem, 100dvh - 1rem);
  margin: auto;
  overflow: hidden;
}
.profile-settings[open] { display: grid; }
.profile-settings::backdrop { background: rgb(10 9 16 / 76%); }
:global(body:has(.profile-settings[open])) { overflow: hidden; }
.profile-option {
  display: grid;
  justify-items: center;
  gap: .375rem;
  border: 1px solid var(--border);
  background: var(--surface-raised);
  cursor: pointer;
  text-align: center;
  font-size: .8125rem;
}
.profile-option:has(:checked) {
  border-color: var(--accent);
  box-shadow: inset 0 0 0 1px var(--accent);
}
.profile-option:has(:focus-visible) {
  outline: 3px solid var(--accent);
  outline-offset: 3px;
}
.profile-option:has(:disabled) {
  cursor: not-allowed;
  opacity: .6;
}
</style>

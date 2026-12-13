<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import ProfileCard from '../components/ProfileCard.vue'
import ProfileSettingsDialog from '../components/ProfileSettingsDialog.vue'
import ProfileStatistics from '../components/ProfileStatistics.vue'
import { api } from '../lib/api'
import { genres, type ProfileSettings, type SettingsSection } from '../lib/profile'
import { useAuthStore } from '../stores/auth'

interface Profile extends ProfileSettings {
  id: number
  name: string
  statistics: {
    published_quiz_count: number
    ranked_game_count: number
    correct_percentage: number | null
  }
  quizzes: Array<{ id: number; title: string; publication_mode: 'ranked' | 'guest' }>
}

interface ProfileResponse {
  data: Profile
}

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const isOwn = computed(() => auth.user !== null && route.params.id === String(auth.user.id))
const endpoint = computed(() => {
  if (!auth.user) return null
  if (isOwn.value) return '/profile'
  const id = route.params.id
  return typeof id === 'string' && /^[1-9][0-9]*$/.test(id) ? `/profiles/${id}` : null
})
const profile = ref<Profile | null>(null)
const settingsSection = ref<SettingsSection | null>(null)
const loading = ref(false)
const saving = ref(false)
const unavailable = ref(false)
const loadError = ref('')
const saveError = ref('')
const fieldErrors = ref<Record<string, string[]>>({})
const saved = ref(false)
const signingOut = ref(false)
const signOutError = ref('')
const settingsButton = ref<HTMLButtonElement | null>(null)
const dismissNoticeButton = ref<HTMLButtonElement | null>(null)
let settingsTrigger: HTMLButtonElement | null = null
let generation = 0

const hasTaste = computed(() => Boolean(profile.value?.favorite_artist || profile.value?.favorite_genres.length))

async function load(): Promise<void> {
  const current = ++generation
  loading.value = true
  profile.value = null
  settingsSection.value = null
  settingsTrigger = null
  saving.value = false
  unavailable.value = false
  loadError.value = ''
  saveError.value = ''
  fieldErrors.value = {}
  saved.value = false

  try {
    if (!endpoint.value) {
      unavailable.value = true
      loadError.value = 'Профиль недоступен.'
      return
    }
    const response = await api.get<ProfileResponse>(endpoint.value)
    if (generation === current) profile.value = response.data.data
  } catch (error) {
    if (generation !== current) return
    if (axios.isAxiosError(error) && error.response?.status === 404) {
      unavailable.value = true
      loadError.value = 'Профиль недоступен.'
    } else {
      loadError.value = 'Не удалось загрузить профиль.'
    }
  } finally {
    if (generation === current) loading.value = false
  }
}

watch(endpoint, () => { void load() }, { immediate: true })
watch(saved, (visible, _, onCleanup) => {
  if (!visible) return
  const timer = setTimeout(dismissSavedNotice, 5000)
  onCleanup(() => clearTimeout(timer))
})
onBeforeUnmount(() => { generation++ })

function dismissSavedNotice(): void {
  if (document.activeElement === dismissNoticeButton.value) settingsButton.value?.focus()
  saved.value = false
}

function openSettings(section: SettingsSection, event: MouseEvent): void {
  if (!isOwn.value || !profile.value) return
  settingsTrigger = event.currentTarget instanceof HTMLButtonElement ? event.currentTarget : settingsButton.value
  settingsSection.value = section
  saved.value = false
}

async function closeSettings(): Promise<void> {
  const trigger = settingsTrigger
  settingsTrigger = null
  settingsSection.value = null
  saveError.value = ''
  fieldErrors.value = {}
  await nextTick()
  const focusTarget = trigger?.isConnected ? trigger : settingsButton.value
  focusTarget?.focus()
}

async function save(draft: ProfileSettings): Promise<void> {
  if (!isOwn.value || !settingsSection.value || saving.value) return
  const current = generation
  const settings = { ...draft, bio: draft.bio?.trim() || null, favorite_artist: draft.favorite_artist?.trim() || null }
  saving.value = true
  saveError.value = ''
  fieldErrors.value = {}

  try {
    const response = await api.patch<ProfileResponse>('/profile', settings)
    if (generation !== current) return
    profile.value = response.data.data
    saved.value = true
    await closeSettings()
  } catch (error) {
    if (generation !== current) return
    if (axios.isAxiosError(error) && error.response?.status === 422) {
      fieldErrors.value = error.response.data?.errors ?? {}
      saveError.value = 'Проверьте поля профиля и повторите сохранение.'
    } else {
      saveError.value = 'Не удалось сохранить профиль. Попробуйте ещё раз.'
    }
  } finally {
    if (generation === current) saving.value = false
  }
}

async function signOut(): Promise<void> {
  if (signingOut.value) return
  signingOut.value = true
  signOutError.value = ''

  try {
    await auth.logout()
    await router.replace({ name: 'login' })
  } catch {
    signOutError.value = 'Не удалось выйти. Проверьте подключение и повторите попытку.'
  } finally {
    signingOut.value = false
  }
}
</script>

<template>
  <section class="page-stack">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <Breadcrumbs :items="[{ label: isOwn ? 'Профиль' : 'Профиль игрока' }]" />
      <button v-if="isOwn" type="button" class="text-link" :disabled="signingOut" @click="signOut">Выйти</button>
    </div>
    <p v-if="isOwn && signOutError" role="alert" class="notice notice-error">{{ signOutError }}</p>

    <p v-if="loading" role="status" class="panel muted">Загрузка профиля…</p>
    <div v-else-if="loadError" class="panel page-stack">
      <h1 class="section-title" role="alert">{{ loadError }}</h1>
      <div>
        <RouterLink v-if="unavailable" :to="{ name: 'quiz-catalog' }" class="button button-secondary">В каталог</RouterLink>
        <button v-else type="button" class="button button-secondary" @click="load">Повторить</button>
      </div>
    </div>

    <template v-else-if="profile">
      <Transition leave-active-class="transition-opacity duration-200 motion-reduce:transition-none" leave-to-class="opacity-0">
        <div v-if="saved" class="notice notice-success flex items-center justify-between gap-3">
          <p role="status">Профиль сохранён.</p>
          <button ref="dismissNoticeButton" type="button" class="grid size-8 shrink-0 place-items-center rounded-lg text-xl hover:bg-(--surface-input)"
            aria-label="Закрыть уведомление" @click="dismissSavedNotice">×</button>
        </div>
      </Transition>
      <div class="grid items-start gap-4 min-[768px]:grid-cols-[minmax(13rem,1fr)_minmax(0,2fr)] min-[1100px]:grid-cols-[minmax(0,1.05fr)_minmax(0,1.85fr)_minmax(0,1.2fr)]">
        <header class="min-w-0">
          <ProfileCard :name="profile.name" :bio="profile.bio" :theme="profile.profile_theme" :avatar-key="profile.avatar_key">
            <div v-if="isOwn" class="mt-4 grid justify-items-start gap-3 border-t border-(--border) pt-3">
              <p class="muted text-xs">{{ profile.is_profile_public ? 'Виден участникам Encore' : 'Закрытый профиль' }}</p>
              <button ref="settingsButton" type="button" class="button button-secondary profile-settings-trigger" aria-haspopup="dialog"
                @click="openSettings('appearance', $event)">Настройки</button>
            </div>
          </ProfileCard>
        </header>

        <div class="grid min-w-0 gap-4">
          <ProfileStatistics :statistics="profile.statistics" :is-own="isOwn" />

          <section v-if="hasTaste || isOwn" class="panel grid gap-4 p-4! sm:p-5!" aria-labelledby="profile-taste-title">
            <h2 id="profile-taste-title" class="section-title">Музыкальный вкус</h2>
            <div v-if="profile.favorite_artist" class="panel-raised flex items-start gap-3 p-3!">
              <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-(--on-accent) text-xl text-(--accent)" aria-hidden="true">♪</span>
              <div class="min-w-0">
                <p class="muted text-xs">Любимый исполнитель</p>
                <p class="text-xl leading-snug font-extrabold wrap-anywhere">{{ profile.favorite_artist }}</p>
              </div>
            </div>
            <div v-if="profile.favorite_genres.length" class="grid gap-2">
              <h3 class="muted text-sm font-medium">Любимые жанры</h3>
              <ul class="flex flex-wrap gap-2">
                <li v-for="genre in profile.favorite_genres" :key="genre"
                  class="rounded-full border border-(--border) bg-(--surface-raised) px-3 py-1 text-sm">{{ genres[genre] }}</li>
              </ul>
            </div>
            <div v-if="!hasTaste" class="grid justify-items-start gap-2">
              <p class="muted text-sm">Расскажите, кого и что вы любите слушать.</p>
              <button type="button" class="text-link inline-flex min-h-11 items-center" aria-haspopup="dialog"
                @click="openSettings('profile', $event)">Указать музыкальный вкус</button>
            </div>
          </section>
        </div>

        <section class="panel grid min-w-0 gap-4 p-4! sm:p-5! min-[768px]:col-span-2 min-[1100px]:col-span-1"
          aria-labelledby="profile-quizzes-title">
          <h2 id="profile-quizzes-title" class="section-title">Квизы автора</h2>
          <ul v-if="profile.quizzes.length" class="grid gap-2 min-[768px]:grid-cols-2 min-[1100px]:grid-cols-1">
            <li v-for="quiz in profile.quizzes" :key="quiz.id"
              class="flex min-w-0 items-center justify-between gap-2 rounded-xl bg-(--surface-raised) py-1.5 pr-2 pl-3">
              <h3 class="text-sm font-bold wrap-anywhere">{{ quiz.title }}</h3>
              <RouterLink class="inline-flex min-h-11 shrink-0 items-center gap-1 rounded-lg px-2 text-sm font-bold text-(--accent) hover:bg-(--surface-input) hover:text-(--accent-strong)"
                :to="{ name: quiz.publication_mode === 'guest' ? 'quiz-guest-play' : 'quiz-play', params: { id: quiz.id } }"
                :aria-label="`Играть в квиз «${quiz.title}»`">
                Играть <span aria-hidden="true">→</span>
              </RouterLink>
            </li>
          </ul>
          <p v-else class="muted text-sm">Пока нет опубликованных квизов.</p>
        </section>
      </div>

      <ProfileSettingsDialog v-if="isOwn && settingsSection" :profile="profile" :initial-section="settingsSection"
        :saving="saving" :error="saveError" :field-errors="fieldErrors" @save="save" @close="closeSettings" />
    </template>
  </section>
</template>

<style scoped>
.profile-settings-trigger:focus:not(:focus-visible) { outline: none; }
</style>

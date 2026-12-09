<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import QuizAuthorStatistics from '../components/QuizAuthorStatistics.vue'
import { api } from '../lib/api'
import { useAuthStore } from '../stores/auth'

const genres = {
  pop: 'Поп', rock: 'Рок', 'hip-hop': 'Хип-хоп', electronic: 'Электроника', indie: 'Инди',
  jazz: 'Джаз', classical: 'Классика', metal: 'Метал', folk: 'Фолк', soundtracks: 'Саундтреки',
} as const
const themes = { violet: 'Сиреневая', mint: 'Мятная', sunset: 'Закатная', blue: 'Синяя' } as const
type Genre = keyof typeof genres
type Theme = keyof typeof themes

interface ProfileSettings {
  bio: string | null
  favorite_artist: string | null
  favorite_genres: Genre[]
  profile_theme: Theme
  is_profile_public: boolean
}

interface Profile extends ProfileSettings {
  id: number
  name: string
  statistics: {
    published_quiz_count: number
    ranked_game_count: number
    correct_percentage: number | null
  }
  quizzes: Array<{ id: number; title: string }>
}

interface ProfileResponse {
  data: Profile
}

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const isOwn = computed(() => route.name === 'my-profile')
const endpoint = computed(() => {
  if (isOwn.value) return '/profile'
  const id = route.params.id
  return typeof id === 'string' && /^[1-9][0-9]*$/.test(id) ? `/profiles/${id}` : null
})
const profile = ref<Profile | null>(null)
const draft = ref<ProfileSettings | null>(null)
const loading = ref(false)
const saving = ref(false)
const unavailable = ref(false)
const loadError = ref('')
const saveError = ref('')
const fieldErrors = ref<Record<string, string[]>>({})
const saved = ref(false)
const signingOut = ref(false)
const signOutError = ref('')
const editButton = ref<HTMLButtonElement | null>(null)
const bioInput = ref<HTMLTextAreaElement | null>(null)
let generation = 0

const initials = computed(() => profile.value?.name.trim().split(/\s+/).slice(0, 2)
  .map(word => Array.from(word)[0] ?? '').join('').toLocaleUpperCase('ru') || '♪')
const genreError = computed(() => [...new Set(Object.entries(fieldErrors.value)
  .filter(([field]) => field === 'favorite_genres' || field.startsWith('favorite_genres.'))
  .flatMap(([, errors]) => errors))].join(' '))

async function load(): Promise<void> {
  const current = ++generation
  loading.value = true
  profile.value = null
  draft.value = null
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
onBeforeUnmount(() => { generation++ })

async function edit(): Promise<void> {
  if (!profile.value) return
  const { bio, favorite_artist, favorite_genres, profile_theme, is_profile_public } = profile.value
  draft.value = { bio, favorite_artist, favorite_genres: [...favorite_genres], profile_theme, is_profile_public }
  saved.value = false
  await nextTick()
  bioInput.value?.focus()
}

async function closeEditor(): Promise<void> {
  draft.value = null
  saveError.value = ''
  fieldErrors.value = {}
  await nextTick()
  editButton.value?.focus()
}

async function save(): Promise<void> {
  if (!draft.value || saving.value) return
  const current = generation
  const settings = { ...draft.value, bio: draft.value.bio?.trim() || null, favorite_artist: draft.value.favorite_artist?.trim() || null }
  saving.value = true
  saveError.value = ''
  fieldErrors.value = {}

  try {
    const response = await api.patch<ProfileResponse>('/profile', settings)
    if (generation !== current) return
    profile.value = response.data.data
    saved.value = true
    await closeEditor()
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
    <div class="profile-page-bar">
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
      <header class="profile-card panel">
        <div class="profile-cover" :data-theme="profile.profile_theme" aria-hidden="true">
          <div class="profile-record"><span>{{ initials }}</span></div>
        </div>
        <div class="profile-content">
          <div class="page-heading">
            <div class="profile-name">
              <p v-if="isOwn" class="muted text-sm">{{ profile.is_profile_public ? 'Виден участникам Encore' : 'Закрытый профиль' }}</p>
              <h1 class="page-title">{{ profile.name }}</h1>
            </div>
            <button v-if="isOwn && !draft" ref="editButton" type="button" class="button button-secondary" @click="edit">Редактировать</button>
          </div>
          <p v-if="profile.bio" class="profile-bio">{{ profile.bio }}</p>
          <p v-if="profile.favorite_artist" class="profile-artist">
            <span class="muted">Любимый исполнитель</span>
            <strong>{{ profile.favorite_artist }}</strong>
          </p>
          <ul v-if="profile.favorite_genres.length" class="profile-choices" aria-label="Любимые жанры">
            <li v-for="genre in profile.favorite_genres" :key="genre" class="profile-tag">{{ genres[genre] }}</li>
          </ul>
        </div>
      </header>

      <p v-if="saved" role="status" class="panel">Профиль сохранён.</p>
      <form v-if="draft" class="panel profile-form" aria-labelledby="profile-edit-title" @submit.prevent="save">
        <h2 id="profile-edit-title" class="section-title">Редактирование профиля</h2>
        <fieldset :disabled="saving" class="profile-form">
          <label class="field">
            О себе
            <textarea ref="bioInput" v-model="draft.bio" class="input" name="bio" maxlength="280" rows="3"
              :aria-invalid="!!fieldErrors.bio" :aria-describedby="fieldErrors.bio ? 'bio-error' : 'bio-limit'" />
            <span id="bio-limit" class="muted text-sm">До 280 символов</span>
            <span v-if="fieldErrors.bio" id="bio-error" class="notice notice-error">{{ fieldErrors.bio[0] }}</span>
          </label>
          <label class="field">
            Любимый исполнитель
            <input v-model="draft.favorite_artist" class="input" name="favorite_artist" maxlength="100"
              :aria-invalid="!!fieldErrors.favorite_artist" :aria-describedby="fieldErrors.favorite_artist ? 'artist-error' : undefined">
            <span v-if="fieldErrors.favorite_artist" id="artist-error" class="notice notice-error">{{ fieldErrors.favorite_artist[0] }}</span>
          </label>
          <fieldset class="profile-option-group" :aria-describedby="genreError ? 'genre-limit genre-error' : 'genre-limit'">
            <legend>Любимые жанры</legend>
            <p id="genre-limit" class="muted text-sm">Выберите до трёх жанров</p>
            <div class="profile-choices">
              <label v-for="(label, genre) in genres" :key="genre" class="profile-choice">
                <input v-model="draft.favorite_genres" type="checkbox" name="favorite_genres" :value="genre"
                  :disabled="draft.favorite_genres.length >= 3 && !draft.favorite_genres.includes(genre)">
                <span>{{ label }}</span>
              </label>
            </div>
            <p v-if="genreError" id="genre-error" class="notice notice-error">{{ genreError }}</p>
          </fieldset>
          <fieldset class="profile-option-group" :aria-describedby="fieldErrors.profile_theme ? 'theme-error' : undefined">
            <legend>Обложка</legend>
            <div class="profile-choices">
              <label v-for="(label, theme) in themes" :key="theme" class="profile-choice">
                <input v-model="draft.profile_theme" type="radio" name="profile_theme" :value="theme">
                <span><i class="profile-swatch" :data-theme="theme" aria-hidden="true" />{{ label }}</span>
              </label>
            </div>
            <p v-if="fieldErrors.profile_theme" id="theme-error" class="notice notice-error">{{ fieldErrors.profile_theme[0] }}</p>
          </fieldset>
          <label class="profile-visibility">
            <input v-model="draft.is_profile_public" type="checkbox" name="is_profile_public" aria-describedby="visibility-hint">
            <span>
              Показывать профиль участникам Encore
              <small id="visibility-hint" class="muted">Участники увидят карточку, общие итоги игр и опубликованные квизы.</small>
            </span>
          </label>
          <p v-if="fieldErrors.is_profile_public" class="notice notice-error">{{ fieldErrors.is_profile_public[0] }}</p>
          <p v-if="saveError" role="alert" class="notice notice-error">{{ saveError }}</p>
          <div class="editor-actions">
            <button type="submit" class="button button-primary">{{ saving ? 'Сохранение…' : 'Сохранить' }}</button>
            <button type="button" class="button button-secondary" @click="closeEditor">Отмена</button>
          </div>
        </fieldset>
      </form>

      <section class="panel page-stack" aria-labelledby="profile-stats-title">
        <h2 id="profile-stats-title" class="section-title">Статистика игрока</h2>
        <dl class="dashboard-stats">
          <div class="dashboard-stat"><dt class="muted">Опубликованные квизы</dt><dd>{{ profile.statistics.published_quiz_count }}</dd></div>
          <div class="dashboard-stat"><dt class="muted">Зачётные игры в опубликованных квизах</dt><dd>{{ profile.statistics.ranked_game_count }}</dd></div>
          <div class="dashboard-stat">
            <dt class="muted">Точность ответов</dt>
            <dd>{{ profile.statistics.correct_percentage === null ? '—' : `${profile.statistics.correct_percentage}%` }}</dd>
          </div>
        </dl>
      </section>

      <section class="panel page-stack" aria-labelledby="profile-quizzes-title">
        <h2 id="profile-quizzes-title" class="section-title">Квизы автора</h2>
        <ul v-if="profile.quizzes.length" class="profile-quizzes">
          <li v-for="quiz in profile.quizzes" :key="quiz.id">
            <RouterLink class="text-link" :to="{ name: 'quiz-play', params: { id: quiz.id } }">{{ quiz.title }}</RouterLink>
          </li>
        </ul>
        <p v-else class="muted">Пока нет опубликованных квизов.</p>
      </section>
    </template>
    <QuizAuthorStatistics v-if="isOwn" />
  </section>
</template>

<style scoped>
[data-theme="violet"] { --cover-light: #b991f2; --cover-dark: #52328d; }
[data-theme="mint"] { --cover-light: #89e0c3; --cover-dark: #16695a; }
[data-theme="sunset"] { --cover-light: #ffc386; --cover-dark: #ae4b55; }
[data-theme="blue"] { --cover-light: #87c4ff; --cover-dark: #28559a; }
.profile-page-bar { display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
.profile-card { padding: 0; overflow: hidden; }
.profile-cover {
  display: grid;
  min-height: clamp(9rem, 24vw, 14rem);
  place-items: center;
  background:
    repeating-linear-gradient(120deg, transparent 0 17px, rgb(255 255 255 / 12%) 17px 18px),
    linear-gradient(120deg, var(--cover-dark), var(--cover-light), var(--cover-dark));
}
.profile-record {
  display: grid;
  width: clamp(6.5rem, 16vw, 9.5rem);
  aspect-ratio: 1;
  place-items: center;
  border: 1px solid #898490;
  border-radius: 50%;
  background: repeating-radial-gradient(circle, #18171e 0 4px, #2e2b36 4px 5px, #18171e 5px 7px);
  box-shadow: .2rem .65rem 1.7rem #17121c8c;
}
.profile-record span {
  display: grid;
  width: 49%;
  aspect-ratio: 1;
  place-items: center;
  border-radius: 50%;
  background: var(--cover-light);
  color: #14111b;
  font-size: clamp(1.15rem, 3vw, 1.85rem);
  font-weight: 900;
}
.profile-content { display: grid; gap: .9rem; padding: clamp(1rem, 3vw, 2rem); }
.profile-name, .profile-bio, .profile-artist, .profile-quizzes { overflow-wrap: anywhere; }
.profile-bio { max-width: 70ch; white-space: pre-wrap; }
.profile-artist, .profile-form, .profile-option-group { display: grid; gap: .65rem; min-width: 0; }
.profile-form { gap: 1rem; }
.profile-option-group legend { margin-bottom: .45rem; font-weight: 700; }
.profile-choices { display: flex; flex-wrap: wrap; gap: .5rem; }
.profile-tag, .profile-choice {
  border: 1px solid var(--border);
  border-radius: 999px;
  background: var(--surface-raised);
  padding: .35rem .7rem;
  font-size: .9rem;
}
.profile-choice, .profile-choice span, .profile-visibility { display: flex; align-items: center; gap: .45rem; }
.profile-choice:has(:checked) { border-color: var(--accent); }
.profile-choice:has(:disabled) { opacity: .65; }
.profile-choice input, .profile-visibility input { accent-color: var(--accent); }
.profile-swatch { width: .9rem; height: .9rem; border: 1px solid currentColor; border-radius: 50%; background: var(--cover-light); }
.profile-visibility { align-items: baseline; }
.profile-visibility small { display: block; margin-top: .2rem; }
.profile-quizzes { display: grid; gap: .55rem; }
.profile-quizzes a { display: block; padding: .7rem .85rem; border-radius: .65rem; background: var(--surface-raised); }
</style>

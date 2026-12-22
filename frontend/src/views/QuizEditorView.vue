<script setup lang="ts">
import axios from 'axios'
import SuccessNotice from '../components/SuccessNotice.vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowReactive, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import draggable from 'vuedraggable'
import ConfirmDialog from '../components/ConfirmDialog.vue'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import OptionDropdown from '../components/OptionDropdown.vue'
import DeezerSearch from '../components/DeezerSearch.vue'
import QuestionCard from '../components/QuestionCard.vue'
import { api } from '../lib/api'
import { SOURCE_AUDIO_ACCEPT } from '../lib/audio'
import type { AudioTags } from '../lib/audioTags'
import { useConfirm } from '../lib/confirm'
import { deleteDraft, newQuestion, prepareQuestion, readDraft, useQuizDraft, writeDraft, type EditorQuestion, type QuizDraft } from '../lib/quizDraft'
import { useAuthStore } from '../stores/auth'
import { DAILY_QUIZ_QUESTION_COUNT, useQuizStore, type DeezerTrack, type QuizAnswerMode, type QuizQuestion } from '../stores/quiz'

const route = useRoute()
const router = useRouter()
const store = useQuizStore()
const auth = useAuthStore()
const { title, description, answerMode, questions, serverUpdatedAt, populate, snapshot, restore } = useQuizDraft()
const answerModes: { value: QuizAnswerMode; label: string }[] = [
  { value: 'choice', label: 'Выбор варианта' },
  { value: 'text', label: 'Ввод исполнителя' },
]
const loading = ref(false)
const ready = ref(false)
const reservedUntil = ref<string | null>()
const reservedDate = ref<string | null>()
const scheduling = ref(false)
const questionsLocked = ref(false)
const saving = ref(false)
const processing = ref(false)
const searchOpen = ref(false)
const audioDirty = ref(false)
const error = ref('')
const draftError = ref('')
const saved = ref(false)
const showSavedNotice = ref(false)
const activeKey = ref<string | null>(null)
const pendingDraft = ref<QuizDraft | null>(null)
const draftConflict = ref(false)
const questionListMessage = ref('')
const deezerPreviews = new Map<string, string>()
const sourceFiles = shallowReactive(new Map<string, File>())
const titleInput = ref<HTMLInputElement | null>(null)
const descriptionInput = ref<HTMLTextAreaElement | null>(null)
const errorNotice = ref<HTMLElement | null>(null)
const { confirmation, requestConfirmation, finish: finishConfirm } = useConfirm()
let quizId: number | undefined
let starterQuestionKey: string | undefined
let draftKey = ''
let timer: ReturnType<typeof setTimeout> | undefined
let writesInProgress = 0
let pendingWrite = false
let suspendWrites = true
let writeQueue: Promise<void> = Promise.resolve()

const activeIndex = computed(() => questions.value.findIndex((item) => item.key === activeKey.value))
const activeQuestion = computed(() => questions.value[activeIndex.value])
const questionLimit = computed(() => reservedUntil.value ? DAILY_QUIZ_QUESTION_COUNT : 10)
const titleInvalid = computed(() => error.value === 'Укажите название квиза.' || error.value.startsWith('Название квиза не должно'))
const descriptionInvalid = computed(() => error.value.startsWith('Описание квиза не должно'))
const releaseDateFormat = new Intl.DateTimeFormat('ru', {
  day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Europe/Moscow',
})
const reservationDateFormat = new Intl.DateTimeFormat('ru', {
  day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Moscow',
})

function keyFor(id?: number): string {
  return `${auth.user?.id}:quiz:${id ?? 'new'}`
}

function queueDraft(): void {
  if (suspendWrites || !draftKey) return
  pendingWrite = true
  clearTimeout(timer)
  timer = setTimeout(() => { void flushDraft() }, 300)
}

function flushDraft(): Promise<void> {
  clearTimeout(timer)
  if (!pendingWrite || suspendWrites) return writeQueue
  pendingWrite = false
  const data = snapshot()
  const key = draftKey
  writesInProgress += 1
  writeQueue = writeQueue.then(async () => {
    try {
      await writeDraft(key, data)
      draftError.value = ''
    } catch {
      draftError.value = 'Не удалось сохранить черновик в браузере. Восстановление изменений не гарантировано.'
    }
  }).finally(() => { writesInProgress -= 1 })
  return writeQueue
}

watch(answerMode, (mode) => {
  for (const { question } of questions.value) prepareQuestion(question, mode)
})

watch([title, description, answerMode, questions], () => {
  saved.value = false
  showSavedNotice.value = false
  queueDraft()
}, { deep: true, flush: 'sync' })

onMounted(async () => {
  if (!auth.user) {
    error.value = 'Не удалось определить пользователя для сохранения черновика.'
    return
  }
  if (route.params.id) {
    const id = Number(route.params.id)
    if (!Number.isSafeInteger(id) || id < 1) {
      error.value = 'Некорректный адрес квиза.'
      return
    }
    quizId = id
    loading.value = true
    try {
      const loaded = await store.load(id)
      questionsLocked.value = loaded.questions_locked === true
      reservedUntil.value = loaded.reserved_until
      reservedDate.value = loaded.reserved_date
      populate(loaded)
    } catch {
      error.value = 'Не удалось загрузить квиз.'
      return
    } finally {
      loading.value = false
    }
  } else {
    const starter = newQuestion()
    starterQuestionKey = starter.key
    questions.value = [starter]
  }
  draftKey = keyFor(quizId)
  try {
    const draft = await readDraft(draftKey)
    if (draft) {
      pendingDraft.value = draft
      draftConflict.value = !!quizId && draft.serverUpdatedAt !== serverUpdatedAt.value
      return
    }
  } catch {
    draftError.value = 'Не удалось прочитать черновик в браузере. Восстановление изменений не гарантировано.'
  }
  beginEditing()
})

function beginEditing(): void {
  pendingDraft.value = null
  suspendWrites = false
  ready.value = true
}

function restoreDraft(): void {
  if (!pendingDraft.value) return
  const draft = pendingDraft.value
  restore(questionsLocked.value
    ? { ...draft, answerMode: answerMode.value, questions: questions.value }
    : draft)
  beginEditing()
}

async function discardDraft(): Promise<void> {
  try {
    await deleteDraft(draftKey)
    deezerPreviews.clear()
    beginEditing()
  } catch {
    draftError.value = 'Не удалось удалить черновик из браузера.'
  }
}

function isBlankStarter(item: EditorQuestion): boolean {
  const { question, audio, key } = item
  const answer = question.text_answer
  return key === starterQuestionKey && !sourceFiles.has(key) && !item.sourceName && !audio && !question.text && !question.audio_path &&
    (question.options.length === 2 || (answerMode.value === 'text' && question.options.length === 0)) &&
    question.options.every((option, index) => !option.text && option.is_correct === (index === 0)) &&
    (!answer || (!answer.artist && !answer.song_title && !answer.alternatives.length && !answer.excluded.length))
}

function addDeezerQuestion(track: DeezerTrack, preview: string): void {
  if (questions.value.length >= questionLimit.value || activeKey.value || questionsLocked.value || saving.value || processing.value) return
  const item = newQuestion(answerMode.value)
  item.question.deezer_track = track
  deezerPreviews.set(item.key, preview)
  if (item.question.text_answer) {
    item.question.text_answer.artist = track.artist
    item.question.text_answer.song_title = track.title
  }
  const first = questions.value[0]
  if (questions.value.length === 1 && first && isBlankStarter(first)) {
    questions.value = [item]
  } else {
    questions.value.push(item)
  }
  activeKey.value = item.key
}

function importAudio(event: Event): void {
  if (questions.value.length >= questionLimit.value || !(event.target instanceof HTMLInputElement) || questionsLocked.value || saving.value || processing.value) return
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return

  const [first] = questions.value
  const item = questions.value.length === 1 && first && isBlankStarter(first) ? first : newQuestion(answerMode.value)
  item.sourceName = file.name
  sourceFiles.set(item.key, file)
  if (item !== first) questions.value.push(item)
  activeKey.value = item.key
}

function confirmAudio(audio: Blob, sourceName?: string, sourceTags?: AudioTags): void {
  const item = activeQuestion.value
  if (!item) return
  item.audio = audio
  if (sourceName !== undefined) item.sourceName = sourceName
  if (sourceTags) item.sourceTags = sourceTags
  else delete item.sourceTags
  sourceFiles.delete(item.key)
}

function cancelAudioReplacement(): void {
  const item = activeQuestion.value
  if (!item) return
  item.audio = null
  delete item.sourceName
  delete item.sourceTags
}

async function returnToList(): Promise<void> {
  if (processing.value) return
  if (audioDirty.value && !await requestConfirmation('Неподтверждённое выделение аудио будет потеряно.', 'Вернуться к вопросам')) return
  audioDirty.value = false
  activeKey.value = null
}

async function removeQuestion(index: number): Promise<void> {
  const key = questions.value[index]?.key
  if (!key || !await requestConfirmation('Удалить вопрос из квиза?', 'Удалить вопрос')) return
  const currentIndex = questions.value.findIndex((question) => question.key === key)
  if (currentIndex !== -1) {
    questions.value.splice(currentIndex, 1)
    sourceFiles.delete(key)
    deezerPreviews.delete(key)
  }
}

async function moveQuestion(index: number, direction: -1 | 1): Promise<void> {
  const target = index + direction
  if (target < 0 || target >= questions.value.length) return
  const handle = document.activeElement
  const item = questions.value.splice(index, 1)[0]
  if (item) {
    questions.value.splice(target, 0, item)
    questionListMessage.value = `Вопрос перемещён на позицию ${target + 1}.`
    await nextTick()
    if (handle instanceof HTMLElement && handle.isConnected) handle.focus()
  }
}

function validAnswer(question: QuizQuestion): boolean {
  if (answerMode.value === 'text') {
    const answer = question.text_answer
    return !!answer && [answer.artist, answer.song_title].every(value => value.trim() && value.length <= 255) &&
      [answer.alternatives, answer.excluded].every(list =>
        list.length <= 20 && list.every(value => value.trim() && value.length <= 255))
  }
  return question.options.length >= 2 && question.options.length <= 6 &&
    question.options.every(option => option.text.trim() && option.text.length <= 255) &&
    question.options.filter(option => option.is_correct).length === 1
}

async function uploadAudio(blob: Blob): Promise<string> {
  const response = await api.post<{ data: { upload_url: string; object_key: string; headers: Record<string, string> } }>(
    '/audio/upload-url', { size: blob.size, mime_type: 'audio/wav' },
  )
  const upload = response.data.data
  const result = await fetch(upload.upload_url, { method: 'PUT', body: blob, headers: upload.headers })
  if (!result.ok) throw new Error('Не удалось загрузить аудиофрагмент в хранилище.')
  return upload.object_key
}

async function schedule() {
  if (!quizId || scheduling.value) return
  scheduling.value = true
  try {
    if (!saved.value) await save()
    if (!saved.value) return
    await api.put('/quizzes/' + quizId + '/schedule', { date: reservedDate.value })
    await router.push({ name: 'quizzes' })
  } catch (caught) {
    error.value = axios.isAxiosError(caught) && caught.response?.data.message || 'Не удалось назначить выпуск.'
  } finally { scheduling.value = false }
}

async function release() {
  try {
    await api.delete('/quizzes/' + quizId + '/reservation', { data: { date: reservedDate.value } })
    reservedDate.value = null
  } catch { error.value = 'Не удалось снять бронь.' }
}

async function save(): Promise<void> {
  error.value = ''
  saved.value = false
  showSavedNotice.value = false
  if (!title.value.trim()) {
    error.value = 'Укажите название квиза.'
    await nextTick()
    titleInput.value?.focus()
    return
  }
  if (title.value.length > 255) {
    error.value = 'Название квиза не должно превышать 255 символов.'
    await nextTick()
    titleInput.value?.focus()
    return
  }
  if (description.value.length > 2000) {
    error.value = 'Описание квиза не должно превышать 2000 символов.'
    await nextTick()
    descriptionInput.value?.focus()
    return
  }
  if (!questions.value.length) {
    error.value = 'Добавьте хотя бы один вопрос.'
    await nextTick()
    errorNotice.value?.focus()
    return
  }
  const invalid = questions.value.findIndex(({ question, audio }) =>
    !question.text.trim() || (!question.audio_path && !audio && !question.deezer_track) || !validAnswer(question),
  )
  if (invalid !== -1) {
    const item = questions.value[invalid]
    if (item) activeKey.value = item.key
    error.value = answerMode.value === 'text'
      ? `Проверьте вопрос ${invalid + 1}: заполните текст, добавьте аудио, укажите исполнителя и название песни. В каждом списке может быть до 20 ответов по 255 символов.`
      : `Проверьте вопрос ${invalid + 1}: заполните текст и варианты, добавьте аудио и выберите один правильный ответ.`
    await nextTick()
    errorNotice.value?.focus()
    return
  }
  saving.value = true
  await flushDraft()
  try {
    const payload: QuizQuestion[] = []
    for (const [index, { question: { text_answer, options, ...question }, audio }] of questions.value.entries()) {
      try {
        payload.push({
          ...question,
          audio_path: audio ? await uploadAudio(audio) : question.audio_path,
          ...(answerMode.value === 'text' ? { options: [], text_answer } : { options }),
        })
      } catch {
        activeKey.value = questions.value[index]?.key ?? null
        throw new Error(`Не удалось загрузить аудио вопроса ${index + 1}. Проверьте подключение и повторите попытку.`)
      }
    }
    const quiz = await store.save({
      title: title.value, description: description.value || null, answer_mode: answerMode.value, questions: payload,
    }, quizId)
    suspendWrites = true
    pendingWrite = false
    await writeQueue
    try {
      await deleteDraft(draftKey)
      draftError.value = ''
    } catch {
      draftError.value = 'Квиз сохранён, но удалить старый черновик не удалось.'
    }
    quizId = quiz.id
    questionsLocked.value = quiz.questions_locked === true
    deezerPreviews.clear()
    populate(quiz)
    draftKey = keyFor(quizId)
    activeKey.value = null
    saved.value = true
    showSavedNotice.value = true
    if (route.name === 'quiz-friends') {
      try {
        await router.replace({ name: 'quiz-edit', params: { id: quiz.id }, query: route.query })
      } catch {
        error.value = 'Квиз сохранён, но не удалось перейти на страницу редактирования.'
      }
    }
    suspendWrites = false
  } catch (caught) {
    if (axios.isAxiosError(caught) && caught.response?.status === 422) {
      const errors = caught.response.data.errors as Record<string, string[]> | undefined
      error.value = errors ? Object.entries(errors).map(([field, messages]) => `${field}: ${messages.join(' ')}`).join(' ') : 'Проверьте данные квиза.'
      const questionField = errors && Object.keys(errors).find((field) => /^questions\.\d+/.test(field))
      const index = questionField?.match(/^questions\.(\d+)/)?.[1]
      if (index !== undefined) activeKey.value = questions.value[Number(index)]?.key ?? null
    } else if (caught instanceof Error && caught.message.startsWith('Не удалось загрузить аудио вопроса')) {
      error.value = caught.message
    } else {
      error.value = 'Не удалось загрузить аудио или сохранить квиз. Проверьте подключение и повторите попытку.'
    }
  } finally {
    suspendWrites = false
    saving.value = false
  }
}

function beforeUnload(event: BeforeUnloadEvent): void {
  if (sourceFiles.size || audioDirty.value || processing.value || saving.value || pendingWrite || writesInProgress > 0 || draftError.value) {
    event.preventDefault()
    event.returnValue = ''
  }
}

onBeforeRouteLeave(async () => {
  if ((saving.value && !saved.value) || processing.value) {
    error.value = 'Дождитесь окончания обработки или сохранения.'
    return false
  }
  if (sourceFiles.size || audioDirty.value) {
    const message = sourceFiles.size
      ? 'После выхода файлы для неподтверждённых фрагментов придётся выбрать повторно.'
      : 'Неподтверждённое выделение аудио будет потеряно.'
    if (!await requestConfirmation(message, 'Покинуть редактор')) return false
  }
  await flushDraft()
  if (draftError.value && !await requestConfirmation('Черновик не удалось сохранить. При выходе изменения будут потеряны.', 'Покинуть редактор')) return false
  return true
})

onMounted(() => window.addEventListener('beforeunload', beforeUnload))
onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', beforeUnload)
  clearTimeout(timer)
  sourceFiles.clear()
  deezerPreviews.clear()
})
</script>

<template>
  <section class="page-stack">
    <ConfirmDialog v-if="confirmation" v-bind="confirmation" @resolve="finishConfirm" />
    <Breadcrumbs :items="[
      { label: 'Мои квизы', to: { path: '/quizzes', query: route.query } },
      { label: activeQuestion ? `Вопрос ${activeIndex + 1}` : quizId ? 'Редактирование квиза' : 'Новый квиз' },
    ]" />
    <div class="page-heading">
      <div>
        <h1 class="page-title">{{ activeQuestion ? `Вопрос ${activeIndex + 1}` : quizId ? 'Редактирование квиза' : 'Новый квиз' }}</h1>
        <p v-if="!activeQuestion" class="page-description">Настройте квиз и добавьте музыкальные вопросы.</p>
      </div>
      <button v-if="activeQuestion" type="button" class="text-link text-sm" :disabled="processing" @click="returnToList">К вопросам</button>
    </div>
    <p v-if="loading" role="status" class="panel muted">Загрузка…</p>
    <p v-if="error" id="quiz-editor-error" ref="errorNotice" role="alert" tabindex="-1" class="notice notice-error">{{ error }}</p>
    <p v-if="draftError" role="alert" class="notice notice-error">{{ draftError }}</p>
    <SuccessNotice v-if="showSavedNotice" @dismiss="showSavedNotice = false">Квиз сохранён.</SuccessNotice>
    <div v-if="pendingDraft" class="panel space-y-4">
      <h2 class="section-title">Найден черновик</h2>
      <p class="muted">Восстановить изменения, сохранённые в этом браузере?</p>
      <p v-if="questionsLocked" class="muted">После блокировки вопросов из черновика можно восстановить название и описание квиза.</p>
      <p v-if="draftConflict" class="notice notice-error">Квиз на сервере изменился после создания черновика. Восстановление может перезаписать новые данные.</p>
      <div class="editor-actions">
        <button type="button" class="button button-primary" @click="restoreDraft">Восстановить</button>
        <button type="button" class="button button-secondary" @click="discardDraft">Удалить черновик</button>
      </div>
    </div>
    <p v-if="questionsLocked" class="notice">Рейтинговое прохождение уже началось. Можно изменить название и описание квиза.</p>
    <p v-else-if="quizId && !activeQuestion" class="muted">После начала первого рейтингового прохождения формат ответа, вопросы и аудио будут заблокированы.</p>
    <div v-if="ready && reservedUntil" class="panel space-y-3 border-l-4 border-l-(--accent)">
      <dl v-if="reservedDate" class="flex flex-wrap gap-x-8 gap-y-3">
        <div>
          <dt class="eyebrow">Дата выпуска</dt>
          <dd class="mt-1 text-lg font-bold">
            <time :datetime="reservedDate">{{ releaseDateFormat.format(new Date(reservedDate + 'T00:00:00+03:00')) }}</time>
          </dd>
        </div>
        <div>
          <dt class="eyebrow">Бронь до</dt>
          <dd class="mt-1 text-lg font-bold">
            <time :datetime="reservedUntil">{{ reservationDateFormat.format(new Date(reservedUntil)) }} МСК</time>
          </dd>
        </div>
      </dl>
      <RouterLink class="text-link" :to="{ name: 'quiz-create', query: { draft: quizId } }">Выбрать другую дату</RouterLink>
      <button v-if="reservedDate" class="text-link ml-4" @click="release">Освободить дату</button>
    </div>
    <form v-if="ready" class="space-y-6" novalidate @submit.prevent="!activeQuestion && save()">
      <fieldset :disabled="saving || processing" class="space-y-6">
        <template v-if="activeQuestion">
          <QuestionCard :key="activeQuestion.key" :question="activeQuestion.question" :number="activeIndex + 1"
            :audio="activeQuestion.audio" :answer-mode="answerMode" :disabled="saving || processing || questionsLocked"
            :source-file="sourceFiles.get(activeQuestion.key)" :source-name="activeQuestion.sourceName"
            :source-tags="activeQuestion.sourceTags" :deezer-preview="deezerPreviews.get(activeQuestion.key)"
            @use-deezer-preview="deezerPreviews.delete(activeQuestion.key)"
            @prepared="confirmAudio" @cancel-replacement="cancelAudioReplacement"
            @processing="processing = $event" @dirty="audioDirty = $event" />
        </template>
        <template v-else>
          <div class="panel space-y-5">
            <h2 class="section-title">О квизе</h2>
            <label class="field">Название
              <input ref="titleInput" v-model.trim="title" required maxlength="255" class="input"
                :aria-invalid="titleInvalid" :aria-describedby="titleInvalid ? 'quiz-editor-error' : undefined" />
            </label>
            <label class="field">Описание
              <textarea ref="descriptionInput" v-model.trim="description" maxlength="2000" class="input"
                :aria-invalid="descriptionInvalid" :aria-describedby="descriptionInvalid ? 'quiz-editor-error' : undefined" />
            </label>
            <OptionDropdown label="Формат ответа" :value="answerMode" :options="answerModes"
              :disabled="questionsLocked || saving || processing" :disabled-text="questionsLocked ? 'Заблокировано' : undefined"
              @select="answerMode = $event" />
          </div>
          <div class="panel space-y-4">
            <div class="space-y-3">
              <h2 class="section-title">Вопросы</h2>
              <div class="editor-actions">
                <label v-if="!questionsLocked && questions.length < questionLimit" class="button button-secondary w-full cursor-pointer sm:w-auto">
                  Аудиофайл с компьютера
                  <input class="sr-only" type="file"
                    :accept="SOURCE_AUDIO_ACCEPT" @change="importAudio" />
                </label>
                <button v-if="auth.user?.deezer_enabled && questions.length < questionLimit && !questionsLocked" type="button" class="button button-secondary" :aria-expanded="searchOpen" @click="searchOpen = !searchOpen">Найти в Deezer</button>
              </div>
            </div>
            <DeezerSearch v-if="auth.user?.deezer_enabled && questions.length < questionLimit && searchOpen && !questionsLocked" @select="addDeezerQuestion" />
            <p class="muted text-sm">Вопросы: {{ questions.length }} / {{ questionLimit }}</p>
            <p v-if="!questions.length" class="muted">Вопросов пока нет. Для публикации нужно {{ questionLimit }}.</p>
            <p v-else-if="!questionsLocked && questions.length > 1" class="muted text-sm">Перетаскивайте вопросы за ручку или используйте стрелки на клавиатуре.</p>
            <draggable v-model="questions" item-key="key" handle=".question-drag-handle" :animation="150"
              :disabled="saving || processing || questionsLocked" class="space-y-3" @end="questionListMessage = 'Порядок вопросов изменён.'">
              <template #item="{ element, index }">
                <div class="panel-raised question-row">
                  <button type="button" class="question-drag-handle"
                    :disabled="questionsLocked"
                    :aria-label="`Вопрос ${index + 1}: перетащите или используйте стрелки вверх и вниз для сортировки`"
                    aria-keyshortcuts="ArrowUp ArrowDown"
                    @keydown.up.prevent="moveQuestion(index, -1)" @keydown.down.prevent="moveQuestion(index, 1)">⠿</button>
                  <div class="question-summary">
                    <p class="eyebrow">Вопрос {{ index + 1 }}</p>
                    <p class="mt-1">{{ element.question.text || 'Новый вопрос' }}</p>
                    <p v-if="element.sourceName" class="muted mt-1 text-sm">
                      {{ element.audio ? 'Фрагмент подтверждён' :
                        sourceFiles.has(element.key) ? 'Фрагмент не подтверждён' : 'Выберите файл повторно' }}
                    </p>
                  </div>
                  <div class="editor-actions">
                    <button type="button" class="text-link" @click="activeKey = element.key">{{ questionsLocked ? 'Посмотреть' : 'Редактировать' }}</button>
                    <button v-if="!questionsLocked" type="button" class="danger-link" @click="removeQuestion(index)">Удалить</button>
                  </div>
                </div>
              </template>
            </draggable>
            <p class="sr-only" role="status">{{ questionListMessage }}</p>
          </div>
          <div class="editor-actions">
            <button v-if="reservedDate" type="button" class="button button-primary" :disabled="questions.length !== questionLimit || scheduling" @click="schedule">Запланировать на {{ reservedDate }}</button>
            <button type="submit" class="button button-primary">{{ saving ? 'Сохранение…' : 'Сохранить квиз' }}</button>
          </div>
        </template>
      </fieldset>
    </form>
  </section>
</template>

<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import draggable from 'vuedraggable'
import ConfirmDialog from '../components/ConfirmDialog.vue'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import OptionDropdown from '../components/OptionDropdown.vue'
import QuestionCard from '../components/QuestionCard.vue'
import { api } from '../lib/api'
import { useConfirm } from '../lib/confirm'
import { deleteDraft, newQuestion, prepareQuestion, readDraft, useQuizDraft, writeDraft, type QuizDraft } from '../lib/quizDraft'
import { useAuthStore } from '../stores/auth'
import { useQuizStore, type QuizAnswerMode, type QuizQuestion } from '../stores/quiz'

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
const questionsLocked = ref(false)
const saving = ref(false)
const processing = ref(false)
const audioDirty = ref(false)
const error = ref('')
const draftError = ref('')
const saved = ref(false)
const activeKey = ref<string | null>(null)
const pendingDraft = ref<QuizDraft | null>(null)
const draftConflict = ref(false)
const reorderMessage = ref('')
const titleInput = ref<HTMLInputElement | null>(null)
const descriptionInput = ref<HTMLTextAreaElement | null>(null)
const errorNotice = ref<HTMLElement | null>(null)
const { confirmation, requestConfirmation, finish: finishConfirm } = useConfirm()
let quizId: number | undefined
let draftKey = ''
let timer: ReturnType<typeof setTimeout> | undefined
let writesInProgress = 0
let pendingWrite = false
let suspendWrites = true
let writeQueue: Promise<void> = Promise.resolve()

const activeIndex = computed(() => questions.value.findIndex((item) => item.key === activeKey.value))
const activeQuestion = computed(() => questions.value[activeIndex.value])
const titleInvalid = computed(() => error.value === 'Укажите название квиза.' || error.value.startsWith('Название квиза не должно'))
const descriptionInvalid = computed(() => error.value.startsWith('Описание квиза не должно'))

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
      populate(loaded)
    } catch {
      error.value = 'Не удалось загрузить квиз.'
      return
    } finally {
      loading.value = false
    }
  } else {
    questions.value = [newQuestion()]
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
    beginEditing()
  } catch {
    draftError.value = 'Не удалось удалить черновик из браузера.'
  }
}

function addQuestion(): void {
  const item = newQuestion(answerMode.value)
  questions.value.push(item)
  activeKey.value = item.key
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
  if (currentIndex !== -1) questions.value.splice(currentIndex, 1)
}

async function moveQuestion(index: number, direction: -1 | 1): Promise<void> {
  const target = index + direction
  if (target < 0 || target >= questions.value.length) return
  const handle = document.activeElement
  const item = questions.value.splice(index, 1)[0]
  if (item) {
    questions.value.splice(target, 0, item)
    reorderMessage.value = `Вопрос перемещён на позицию ${target + 1}.`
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

async function save(): Promise<void> {
  error.value = ''
  saved.value = false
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
    !question.text.trim() || (!question.audio_path && !audio) || !validAnswer(question),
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
    populate(quiz)
    draftKey = keyFor(quizId)
    activeKey.value = null
    saved.value = true
    if (route.name === 'quiz-create') {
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
  if (audioDirty.value || processing.value || saving.value || pendingWrite || writesInProgress > 0 || draftError.value) {
    event.preventDefault()
    event.returnValue = ''
  }
}

onBeforeRouteLeave(async () => {
  if ((saving.value && !saved.value) || processing.value) {
    error.value = 'Дождитесь окончания обработки или сохранения.'
    return false
  }
  if (audioDirty.value && !await requestConfirmation('Неподтверждённое выделение аудио будет потеряно.', 'Покинуть редактор')) return false
  await flushDraft()
  if (draftError.value && !await requestConfirmation('Черновик не удалось сохранить. При выходе изменения будут потеряны.', 'Покинуть редактор')) return false
  return true
})

onMounted(() => window.addEventListener('beforeunload', beforeUnload))
onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', beforeUnload)
  clearTimeout(timer)
})
</script>

<template>
  <section class="page-stack">
    <ConfirmDialog v-if="confirmation" v-bind="confirmation" @resolve="finishConfirm" />
    <Breadcrumbs :items="[
      { label: 'Мои квизы', to: { path: '/quizzes', query: route.query } },
      { label: activeQuestion ? `Вопрос ${activeIndex + 1}` : quizId ? 'Редактирование квиза' : 'Новый квиз' },
    ]" />
    <div>
      <button v-if="activeQuestion" type="button" class="text-link text-sm" @click="returnToList">← К вопросам</button>
      <h1 class="page-title">{{ activeQuestion ? `Вопрос ${activeIndex + 1}` : quizId ? 'Редактирование квиза' : 'Новый квиз' }}</h1>
      <p class="page-description">{{ activeQuestion ? 'Настройте вопрос, аудиофрагмент и ответ.' : 'Настройте квиз и добавьте музыкальные вопросы.' }}</p>
    </div>
    <p v-if="loading" role="status" class="panel muted">Загрузка…</p>
    <p v-if="error" id="quiz-editor-error" ref="errorNotice" role="alert" tabindex="-1" class="notice notice-error">{{ error }}</p>
    <p v-if="draftError" role="alert" class="notice notice-error">{{ draftError }}</p>
    <p v-if="saved" role="status" class="notice notice-success">Квиз сохранён.</p>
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
    <p v-else-if="quizId" class="muted">После начала первого рейтингового прохождения формат ответа, вопросы и аудио будут заблокированы.</p>
    <form v-if="ready" class="space-y-6" novalidate @submit.prevent="!activeQuestion && save()">
      <fieldset :disabled="saving || processing" class="space-y-6">
        <template v-if="activeQuestion">
          <QuestionCard :key="activeQuestion.key" :question="activeQuestion.question" :number="activeIndex + 1"
            :audio="activeQuestion.audio" :answer-mode="answerMode" :disabled="saving || processing || questionsLocked"
            @prepared="activeQuestion.audio = $event" @cancel-replacement="activeQuestion.audio = null"
            @processing="processing = $event" @dirty="audioDirty = $event" />
          <button type="button" class="button button-secondary" @click="returnToList">К вопросам</button>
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
            <div class="page-heading">
              <h2 class="section-title">Вопросы</h2>
              <button type="button" class="button button-secondary" :disabled="questionsLocked" @click="addQuestion">Добавить вопрос</button>
            </div>
            <p v-if="!questions.length" class="muted">Вопросов пока нет.</p>
            <p v-else-if="!questionsLocked" class="muted text-sm">Перетаскивайте вопросы за ручку или используйте стрелки на клавиатуре.</p>
            <draggable v-model="questions" item-key="key" handle=".question-drag-handle" :animation="150"
              :disabled="saving || processing || questionsLocked" class="space-y-3" @end="reorderMessage = 'Порядок вопросов изменён.'">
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
                  </div>
                  <div class="editor-actions">
                    <button type="button" class="text-link" @click="activeKey = element.key">{{ questionsLocked ? 'Посмотреть' : 'Редактировать' }}</button>
                    <button v-if="!questionsLocked" type="button" class="danger-link" @click="removeQuestion(index)">Удалить</button>
                  </div>
                </div>
              </template>
            </draggable>
            <p class="sr-only" role="status">{{ reorderMessage }}</p>
          </div>
          <button type="submit" class="button button-primary">{{ saving ? 'Сохранение…' : 'Сохранить квиз' }}</button>
        </template>
      </fieldset>
    </form>
  </section>
</template>

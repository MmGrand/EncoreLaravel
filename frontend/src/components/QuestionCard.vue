<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { api } from '../lib/api'
import AudioEditor from './AudioEditor.vue'
import AudioPlayer from './AudioPlayer.vue'
import ConfirmDialog from './ConfirmDialog.vue'
import type { AudioTags } from '../lib/audioTags'
import { useConfirm } from '../lib/confirm'
import type { QuizAnswerMode, QuizQuestion } from '../stores/quiz'

const props = defineProps<{
  question: QuizQuestion
  number: number
  audio: Blob | null
  sourceFile?: File
  deezerPreview?: string
  sourceName?: string
  sourceTags?: AudioTags
  answerMode: QuizAnswerMode
  disabled: boolean
}>()
const emit = defineEmits<{
  prepared: [audio: Blob, sourceName?: string, sourceTags?: AudioTags]
  cancelReplacement: []
  useDeezerPreview: []
  processing: [active: boolean]
  dirty: [active: boolean]
}>()

const replacing = ref(!props.question.audio_path && !props.audio)
const editingDirty = ref(false)
const editingSourceName = ref<string | null>(null)
const editingTags = ref<AudioTags | null>(null)
const sourceTags = computed(() => editingSourceName.value ? editingTags.value : props.sourceTags)
const suggestedAnswer = computed(() => {
  const answer = props.question.text_answer
  const tags = sourceTags.value
  if (!answer || !tags) return {}
  return {
    artist: !answer.artist.trim() && tags.artist && tags.artist.length <= 255 ? tags.artist : undefined,
    title: !answer.song_title.trim() && tags.title && tags.title.length <= 255 ? tags.title : undefined,
  }
})
const { confirmation, requestConfirmation, finish: finishConfirm } = useConfirm()
const alternatives = ref(props.question.text_answer?.alternatives.join('; ') ?? '')
const excluded = ref(props.question.text_answer?.excluded.join('; ') ?? '')

watch([alternatives, excluded], ([nextAlternatives, nextExcluded], [previousAlternatives, previousExcluded]) => {
  const answer = props.question.text_answer
  if (!answer) return
  if (nextAlternatives !== previousAlternatives) answer.alternatives = splitAnswers(nextAlternatives)
  if (nextExcluded !== previousExcluded) answer.excluded = splitAnswers(nextExcluded)
})

function splitAnswers(value: string): string[] {
  return value.split(';').map(answer => answer.trim()).filter(Boolean)
}

function setDirty(value: boolean): void {
  editingDirty.value = value
  emit('dirty', value)
}

function selectFile(name: string): void {
  editingSourceName.value = name
  editingTags.value = null
}

async function closeEditor(): Promise<void> {
  if (editingDirty.value && !await requestConfirmation('Неподтверждённое выделение аудио будет потеряно.', 'Сбросить выделение')) return
  editingSourceName.value = null
  replacing.value = false
}

function prepared(audio: Blob): void {
  emit('prepared', audio, editingSourceName.value ?? props.sourceName, sourceTags.value ?? undefined)
  editingSourceName.value = null
  replacing.value = false
}

async function loadDeezerPreview(): Promise<string> {
  const track = props.question.deezer_track
  if (!track) throw new Error('Вопрос недоступен.')
  if (props.deezerPreview) {
    emit('useDeezerPreview')
    return props.deezerPreview
  }
  return (await api.get<{ playback_url: string }>(`/deezer/tracks/${track.id}/preview`)).data.playback_url
}

function applyTags(): void {
  const answer = props.question.text_answer
  if (!answer) return
  const { artist, title } = suggestedAnswer.value
  if (artist) answer.artist = artist
  if (title) answer.song_title = title
}

function selectCorrect(index: number): void {
  props.question.options.forEach((option, i) => { option.is_correct = i === index })
}

function moveOption(index: number, direction: -1 | 1): void {
  const target = index + direction
  const options = props.question.options
  if (target < 0 || target >= options.length) return
  const item = options.splice(index, 1)[0]
  if (item) options.splice(target, 0, item)
}
</script>

<template>
  <article class="min-w-0 space-y-5">
    <ConfirmDialog v-if="confirmation" v-bind="confirmation" @resolve="finishConfirm" />
    <label class="panel field">
      Текст вопроса
      <textarea v-model="question.text" rows="2" required :disabled="disabled" class="input" />
    </label>
    <div class="grid min-w-0 items-start gap-5 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
      <div class="min-w-0">
        <section v-if="question.deezer_track" class="panel space-y-3">
          <h2 class="section-title">Превью Deezer</h2>
          <p>{{ question.deezer_track.artist }} — {{ question.deezer_track.title }}</p>
          <AudioPlayer :saved-path="String(question.deezer_track.id)" :audio="null"
            :load-playback-url="loadDeezerPreview" />
        </section>
        <div v-else-if="replacing" class="space-y-3">
          <p v-if="sourceName && !sourceFile && !audio && !editingSourceName" class="notice">Выберите файл повторно.</p>
          <AudioEditor :initial-file="sourceFile" @prepared="prepared" @file-selected="selectFile"
            @tags-read="editingTags = $event" @processing="emit('processing', $event)" @dirty="setDirty" />
          <button v-if="question.audio_path || audio" type="button" class="text-link text-sm" @click="closeEditor">
            Отменить выбор файла
          </button>
        </div>
        <section v-else class="panel space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="section-title">Аудиофрагмент</h2>
              <p v-if="audio" class="muted mt-1 text-sm">Новый фрагмент будет сохранён вместе с квизом.</p>
            </div>
            <button type="button" :disabled="disabled" class="button button-secondary" @click="replacing = true">Заменить</button>
          </div>
          <AudioPlayer :saved-path="question.audio_path" :audio="audio" />
          <button v-if="audio && question.audio_path" type="button" :disabled="disabled" class="text-link text-sm" @click="emit('cancelReplacement')">
            Отменить замену
          </button>
        </section>
      </div>
      <section class="panel min-w-0 space-y-4" aria-labelledby="question-answer-title">
        <h2 id="question-answer-title" class="section-title">{{ answerMode === 'text' ? 'Правильный ответ' : 'Варианты ответа' }}</h2>
        <div v-if="editingSourceName || sourceName" class="space-y-2 rounded-xl bg-(--surface-raised) px-4 py-3 text-sm wrap-anywhere">
          <dl class="space-y-1">
            <div>
              <dt class="muted inline">Имя файла:</dt>
              <dd class="ml-1 inline select-text">{{ editingSourceName ?? sourceName }}</dd>
            </div>
            <div v-if="sourceTags?.artist">
              <dt class="muted inline">Исполнитель из тегов:</dt>
              <dd class="ml-1 inline select-text">{{ sourceTags.artist }}</dd>
            </div>
            <div v-if="sourceTags?.title">
              <dt class="muted inline">Название из тегов:</dt>
              <dd class="ml-1 inline select-text">{{ sourceTags.title }}</dd>
            </div>
          </dl>
          <button v-if="answerMode === 'text' && (suggestedAnswer.artist || suggestedAnswer.title)" type="button"
            :disabled="disabled" class="text-link text-sm" @click="applyTags">Подставить из тегов</button>
        </div>
        <fieldset v-if="answerMode === 'text' && question.text_answer" :disabled="disabled" class="space-y-4">
          <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
            <label class="field">Исполнитель
              <input v-model.trim="question.text_answer.artist" required maxlength="255" class="input" />
            </label>
            <label class="field">Название песни
              <input v-model.trim="question.text_answer.song_title" required maxlength="255" class="input" />
            </label>
          </div>
          <p class="muted text-sm">Соисполнителей перечислите через запятую. Игроку достаточно назвать одного. Название песни появится в итогах квиза.</p>
          <details class="space-y-3 border-t border-(--border) pt-3">
            <summary class="cursor-pointer text-sm font-semibold">Альтернативы и исключения</summary>
            <label class="field">Альтернативные написания
              <textarea v-model="alternatives" rows="2" class="input" />
            </label>
            <label class="field">Незасчитываемые ответы
              <textarea v-model="excluded" rows="2" class="input" />
            </label>
            <p class="muted text-sm">Разделяйте ответы точкой с запятой. Если запятая входит в название группы, отдельные части названия можно добавить в исключения.</p>
          </details>
        </fieldset>
        <fieldset v-else :disabled="disabled" class="space-y-3">
          <div v-for="(option, index) in question.options" :key="index" class="option-row">
            <input type="radio" :name="`correct-${number}`" :checked="option.is_correct" :aria-label="`Правильный вариант ${index + 1}`" @change="selectCorrect(index)" />
            <input v-model="option.text" required maxlength="255" :aria-label="`Вариант ${index + 1}`" class="input" />
            <div class="flex items-center gap-3">
              <button type="button" :disabled="index === 0" :aria-label="`Переместить вариант ${index + 1} вверх`" class="text-link text-sm" @click="moveOption(index, -1)">↑</button>
              <button type="button" :disabled="index === question.options.length - 1" :aria-label="`Переместить вариант ${index + 1} вниз`" class="text-link text-sm" @click="moveOption(index, 1)">↓</button>
              <button type="button" :disabled="question.options.length <= 2" class="danger-link text-sm" @click="question.options.splice(index, 1)">Удалить</button>
            </div>
          </div>
          <button type="button" :disabled="question.options.length >= 6" class="text-link text-sm" @click="question.options.push({ text: '', is_correct: false })">Добавить вариант</button>
        </fieldset>
      </section>
    </div>
  </article>
</template>

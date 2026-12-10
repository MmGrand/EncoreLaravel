<script setup lang="ts">
import { ref, watch } from 'vue'
import AudioEditor from './AudioEditor.vue'
import AudioPlayer from './AudioPlayer.vue'
import ConfirmDialog from './ConfirmDialog.vue'
import { useConfirm } from '../lib/confirm'
import type { QuizAnswerMode, QuizQuestion } from '../stores/quiz'

const props = defineProps<{
  question: QuizQuestion
  number: number
  audio: Blob | null
  answerMode: QuizAnswerMode
  disabled: boolean
}>()
const emit = defineEmits<{
  prepared: [audio: Blob]
  cancelReplacement: []
  processing: [active: boolean]
  dirty: [active: boolean]
}>()

const replacing = ref(!props.question.audio_path && !props.audio)
const editingDirty = ref(false)
const { message: confirmMessage, requestConfirmation, finish: finishConfirm } = useConfirm()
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

async function closeEditor(): Promise<void> {
  if (editingDirty.value && !await requestConfirmation('Неподтверждённое выделение аудио будет потеряно. Продолжить?')) return
  replacing.value = false
}

function prepared(audio: Blob): void {
  emit('prepared', audio)
  replacing.value = false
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
  <article class="panel space-y-5">
    <ConfirmDialog v-if="confirmMessage" :message="confirmMessage" @resolve="finishConfirm" />
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="section-title">Вопрос {{ number }}</h2>
    </div>
    <label class="field">
      Текст вопроса
      <textarea v-model="question.text" required :disabled="disabled" class="input" />
    </label>
    <div v-if="question.audio_path || audio" class="panel-raised space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 class="section-title">Аудиофрагмент</h3>
          <p class="muted mt-1 text-sm">{{ audio ? 'Новый фрагмент будет сохранён вместе с квизом.' : 'Сохранённый фрагмент' }}</p>
        </div>
        <div class="editor-actions">
          <button v-if="!replacing" type="button" :disabled="disabled" class="button button-secondary" @click="replacing = true">Заменить</button>
          <button v-if="audio && question.audio_path" type="button" :disabled="disabled || replacing" class="text-link" @click="emit('cancelReplacement')">Отменить замену</button>
        </div>
      </div>
      <AudioPlayer v-if="!replacing" :saved-path="question.audio_path" :audio="audio" />
    </div>
    <div v-if="replacing" class="space-y-3">
      <AudioEditor @prepared="prepared" @processing="emit('processing', $event)" @dirty="setDirty" />
      <button v-if="question.audio_path || audio" type="button" class="text-link text-sm" @click="closeEditor">Отменить выбор файла</button>
    </div>
    <fieldset v-if="answerMode === 'text' && question.text_answer" :disabled="disabled" class="space-y-3">
      <legend class="font-semibold">Правильный ответ</legend>
      <div class="grid gap-3 sm:grid-cols-2">
        <label class="field">Исполнитель
          <input v-model.trim="question.text_answer.artist" required maxlength="255" class="input" />
        </label>
        <label class="field">Название песни
          <input v-model.trim="question.text_answer.song_title" required maxlength="255" class="input" />
        </label>
      </div>
      <p class="muted text-sm">Перечислите соисполнителей через запятую. Игроку достаточно назвать одного. Название песни появится в итогах квиза.</p>
      <details class="panel-raised space-y-3">
        <summary class="cursor-pointer">Альтернативы и исключения</summary>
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
      <legend class="font-semibold">Варианты ответа</legend>
      <div v-for="(option, index) in question.options" :key="index" class="option-row">
        <input type="radio" :name="`correct-${number}`" :checked="option.is_correct" :aria-label="`Правильный вариант ${index + 1}`" @change="selectCorrect(index)" />
        <input v-model="option.text" required maxlength="255" :aria-label="`Вариант ${index + 1}`" class="input" />
        <button type="button" :disabled="index === 0" :aria-label="`Переместить вариант ${index + 1} вверх`" class="text-link text-sm" @click="moveOption(index, -1)">↑</button>
        <button type="button" :disabled="index === question.options.length - 1" :aria-label="`Переместить вариант ${index + 1} вниз`" class="text-link text-sm" @click="moveOption(index, 1)">↓</button>
        <button type="button" :disabled="question.options.length <= 2" class="danger-link text-sm" @click="question.options.splice(index, 1)">Удалить</button>
      </div>
      <button type="button" :disabled="question.options.length >= 6" class="text-link text-sm" @click="question.options.push({ text: '', is_correct: false })">Добавить вариант</button>
    </fieldset>
  </article>
</template>

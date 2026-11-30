<script setup lang="ts">
import { ref } from 'vue'
import AudioEditor from './AudioEditor.vue'
import { api } from '../lib/api'
import type { QuizQuestion } from '../stores/quiz'

const props = defineProps<{
  question: QuizQuestion
  number: number
  savedAudioPath: string
  canMoveUp: boolean
  canMoveDown: boolean
  disabled: boolean
}>()
const emit = defineEmits<{
  remove: []
  move: [direction: -1 | 1]
  processing: [active: boolean]
}>()

const previewUrl = ref('')
const previewError = ref('')
const previewLoading = ref(false)

async function preview(): Promise<void> {
  previewError.value = ''
  previewLoading.value = true
  try {
    const response = await api.post<{ playback_url: string }>('/audio/playback-url', {
      object_key: props.savedAudioPath,
    })
    previewUrl.value = response.data.playback_url
  } catch {
    previewError.value = 'Не удалось получить ссылку на аудио.'
  } finally {
    previewLoading.value = false
  }
}

function uploaded(key: string): void {
  props.question.audio_path = key
  previewUrl.value = ''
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
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="section-title">Вопрос {{ number }}</h2>
      <div class="flex flex-wrap gap-3 text-sm">
        <button type="button" :disabled="disabled || !canMoveUp" class="text-link" @click="emit('move', -1)">Вверх</button>
        <button type="button" :disabled="disabled || !canMoveDown" class="text-link" @click="emit('move', 1)">Вниз</button>
        <button type="button" :disabled="disabled" class="danger-link" @click="emit('remove')">Удалить вопрос</button>
      </div>
    </div>
    <label class="field">
      Текст вопроса
      <textarea v-model="question.text" required class="input" />
    </label>
    <div v-if="question.audio_path" class="muted text-sm">
      <p>{{ question.audio_path === savedAudioPath ? 'Аудиофрагмент сохранён.' : 'Новый аудиофрагмент загружен и будет привязан при сохранении.' }}</p>
      <button v-if="savedAudioPath && question.audio_path === savedAudioPath" type="button" :disabled="previewLoading" class="text-link mt-2" @click="preview">Прослушать сохранённое аудио</button>
      <audio v-if="previewUrl" :src="previewUrl" controls class="mt-2 w-full" />
      <p v-if="previewError" role="alert" class="notice notice-error mt-2">{{ previewError }}</p>
    </div>
    <AudioEditor @uploaded="uploaded" @processing="emit('processing', $event)" />
    <fieldset class="space-y-3">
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

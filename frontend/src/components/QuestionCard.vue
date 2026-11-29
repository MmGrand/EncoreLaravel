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
  <article class="space-y-5 rounded-2xl border border-slate-200 bg-slate-50 p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-xl font-semibold">Вопрос {{ number }}</h2>
      <div class="flex gap-3 text-sm text-violet-700">
        <button type="button" :disabled="disabled || !canMoveUp" @click="emit('move', -1)">Вверх</button>
        <button type="button" :disabled="disabled || !canMoveDown" @click="emit('move', 1)">Вниз</button>
        <button type="button" :disabled="disabled" class="text-rose-700" @click="emit('remove')">Удалить вопрос</button>
      </div>
    </div>
    <label class="block text-sm font-medium">
      Текст вопроса
      <textarea v-model="question.text" required class="mt-2 w-full rounded-xl border border-slate-300 bg-white p-3" />
    </label>
    <div v-if="question.audio_path" class="text-sm text-slate-600">
      <p>{{ question.audio_path === savedAudioPath ? 'Аудиофрагмент сохранён.' : 'Новый аудиофрагмент загружен и будет привязан при сохранении.' }}</p>
      <button v-if="savedAudioPath && question.audio_path === savedAudioPath" type="button" :disabled="previewLoading" class="mt-2 font-semibold text-violet-700" @click="preview">Прослушать сохранённое аудио</button>
      <audio v-if="previewUrl" :src="previewUrl" controls class="mt-2 w-full" />
      <p v-if="previewError" role="alert" class="text-rose-700">{{ previewError }}</p>
    </div>
    <AudioEditor @uploaded="uploaded" @processing="emit('processing', $event)" />
    <fieldset class="space-y-3">
      <legend class="font-semibold">Варианты ответа</legend>
      <div v-for="(option, index) in question.options" :key="index" class="flex flex-wrap items-center gap-2">
        <input type="radio" :name="`correct-${number}`" :checked="option.is_correct" :aria-label="`Правильный вариант ${index + 1}`" @change="selectCorrect(index)" />
        <input v-model="option.text" required maxlength="255" :aria-label="`Вариант ${index + 1}`" class="min-w-32 flex-1 rounded-xl border border-slate-300 bg-white p-2" />
        <button type="button" :disabled="index === 0" class="text-sm text-violet-700" @click="moveOption(index, -1)">↑</button>
        <button type="button" :disabled="index === question.options.length - 1" class="text-sm text-violet-700" @click="moveOption(index, 1)">↓</button>
        <button type="button" :disabled="question.options.length <= 2" class="text-sm text-rose-700" @click="question.options.splice(index, 1)">Удалить</button>
      </div>
      <button type="button" :disabled="question.options.length >= 6" class="text-sm font-semibold text-violet-700 disabled:opacity-50" @click="question.options.push({ text: '', is_correct: false })">Добавить вариант</button>
    </fieldset>
  </article>
</template>

<script setup lang="ts">
import { onMounted, onBeforeUnmount, ref } from 'vue'

const emit = defineEmits<{ dismiss: [] }>()
const closeButton = ref<HTMLButtonElement | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined
let previousFocus: HTMLElement | null = null
let remaining = 5000
let expiresAt = 0

function startTimer(): void {
  clearTimeout(timer)
  expiresAt = Date.now() + remaining
  timer = setTimeout(() => emit('dismiss'), remaining)
}

function pause(event: FocusEvent): void {
  clearTimeout(timer)
  remaining = Math.max(0, expiresAt - Date.now())
  previousFocus = event.relatedTarget instanceof HTMLElement ? event.relatedTarget : null
}

function close(): void {
  if (document.activeElement === closeButton.value && previousFocus?.isConnected) {
    previousFocus.focus()
  }
  emit('dismiss')
}

onMounted(startTimer)
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <div class="fixed inset-x-4 bottom-[max(1rem,env(safe-area-inset-bottom))] z-30 flex items-center justify-between gap-4
    rounded-xl border border-(--border) border-l-2 border-l-(--accent) bg-(--surface-raised) py-1.5 pr-1.5 pl-3.5
    text-sm text-(--text) shadow-lg shadow-black/25 sm:right-6 sm:bottom-6 sm:left-auto sm:max-w-sm">
    <p role="status"><slot /></p>
    <button ref="closeButton" type="button" class="grid size-9 shrink-0 place-items-center rounded-lg text-xl text-(--muted)
      hover:bg-(--surface-input) hover:text-(--text)"
      aria-label="Закрыть уведомление" @focus="pause" @blur="startTimer" @click="close">×</button>
  </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

defineProps<{ message: string; confirmLabel: string }>()
const emit = defineEmits<{ resolve: [confirmed: boolean] }>()
const dialog = ref<HTMLDialogElement | null>(null)
const cancelButton = ref<HTMLButtonElement | null>(null)
let previousFocus: HTMLElement | null = null

onMounted(() => {
  previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null
  dialog.value?.showModal()
  cancelButton.value?.focus()
})

onBeforeUnmount(() => {
  dialog.value?.close()
  if (previousFocus?.isConnected) previousFocus.focus()
})
</script>

<template>
  <Teleport to="body">
    <dialog ref="dialog" class="confirm-dialog" aria-labelledby="confirm-title" aria-describedby="confirm-message"
      @cancel.prevent="emit('resolve', false)">
      <h2 id="confirm-title" class="section-title">Подтвердите действие</h2>
      <p id="confirm-message" class="muted mt-3">{{ message }}</p>
      <div class="confirm-actions">
        <button ref="cancelButton" type="button" class="button button-secondary" @click="emit('resolve', false)">Отмена</button>
        <button type="button" class="button button-primary" @click="emit('resolve', true)">{{ confirmLabel }}</button>
      </div>
    </dialog>
  </Teleport>
</template>

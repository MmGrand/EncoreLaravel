<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

defineProps<{ label: string; compact?: boolean; describedBy?: string }>()
const details = ref<HTMLDetailsElement | null>(null)
const trigger = ref<HTMLElement | null>(null)

function close(restoreFocus = true): void {
  if (!details.value?.open) return
  details.value.open = false
  if (restoreFocus) trigger.value?.focus()
}

function closeWhenOutside(target: EventTarget | null): void {
  if (!(target instanceof Node) || !details.value?.contains(target)) close(false)
}

function onPointerDown(event: PointerEvent): void {
  closeWhenOutside(event.target)
}

onMounted(() => document.addEventListener('pointerdown', onPointerDown))
onBeforeUnmount(() => document.removeEventListener('pointerdown', onPointerDown))
</script>

<template>
  <details ref="details" class="group relative" @keydown.esc.stop="close()" @focusout="closeWhenOutside($event.relatedTarget)">
    <summary ref="trigger" :aria-label="label" :aria-describedby="describedBy"
      class="cursor-pointer list-none [&::-webkit-details-marker]:hidden"
      :class="compact ? 'flex min-h-10 items-center gap-2 rounded-xl border border-[var(--border)] px-3 text-sm font-semibold text-[var(--muted)] hover:bg-[var(--surface-raised)] hover:text-[var(--text)]' : 'input flex items-center justify-between gap-3'">
      <slot name="trigger" />
      <svg class="size-4 shrink-0 text-[var(--muted)] transition-transform group-open:rotate-180 motion-reduce:transition-none"
        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="m6 9 6 6 6-6" />
      </svg>
    </summary>
    <div role="group" :aria-label="label"
      class="absolute top-full z-10 mt-2 grid gap-1 rounded-[.9rem] border border-[var(--border)] bg-[var(--surface-raised)] p-1.5 shadow-lg"
      :class="compact ? 'right-0 max-h-72 w-52 max-w-[calc(100vw-2rem)] overflow-y-auto' : 'inset-x-0'">
      <slot :close="close" />
    </div>
  </details>
</template>

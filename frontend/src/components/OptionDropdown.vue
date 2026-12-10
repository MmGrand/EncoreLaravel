<script setup lang="ts" generic="Value extends string">
import { computed } from 'vue'
import DisclosureDropdown from './DisclosureDropdown.vue'

const props = defineProps<{
  label: string
  value: Value
  options: readonly { value: Value; label: string }[]
  disabled?: boolean
  disabledText?: string
  describedBy?: string
}>()
const emit = defineEmits<{ select: [value: Value] }>()
const selectedLabel = computed(() => props.options.find(option => option.value === props.value)?.label)
</script>

<template>
  <div class="field">
    <span>{{ label }}</span>
    <div v-if="disabled" role="group" :aria-label="label" :aria-describedby="describedBy" aria-disabled="true"
      class="flex min-h-12 cursor-not-allowed flex-wrap items-center justify-between gap-2 rounded-[.85rem] border border-[var(--border)] bg-[var(--surface)] px-4 py-3 text-[var(--muted)]">
      <span>{{ selectedLabel }}</span>
      <span v-if="disabledText" class="text-xs">{{ disabledText }}</span>
    </div>
    <DisclosureDropdown v-else :label="`${label} ${selectedLabel}`" :described-by="describedBy">
      <template #trigger>{{ selectedLabel }}</template>
      <template #default="{ close }">
        <button v-for="option in options" :key="option.value" type="button"
          class="flex w-full items-center justify-between gap-3 rounded-[.6rem] px-3 py-2.5 text-left text-[var(--text)] hover:bg-[var(--surface-input)] focus-visible:bg-[var(--surface-input)] aria-pressed:text-[var(--accent)]"
          :aria-pressed="value === option.value" @click="close(); emit('select', option.value)">
          {{ option.label }} <span v-if="value === option.value" aria-hidden="true">✓</span>
        </button>
      </template>
    </DisclosureDropdown>
  </div>
</template>

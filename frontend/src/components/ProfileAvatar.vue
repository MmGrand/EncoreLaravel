<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { avatars, type AvatarKey } from '../lib/profile'

const props = defineProps<{ avatarKey: AvatarKey | null }>()
const mascot = `${import.meta.env.BASE_URL}avatars/mascot.webp`
const selectedSrc = computed(() => props.avatarKey && Object.hasOwn(avatars, props.avatarKey)
  ? `${import.meta.env.BASE_URL}avatars/${props.avatarKey}.webp`
  : mascot)
const src = ref<string | null>(selectedSrc.value)

watch(selectedSrc, value => { src.value = value })

function useFallback(): void {
  src.value = src.value === mascot ? null : mascot
}
</script>

<template>
  <span class="grid aspect-square shrink-0 place-items-center overflow-hidden rounded-full bg-(--surface-raised) font-extrabold text-(--text)"
    aria-hidden="true">
    <img v-if="src" :key="src" :src="src" alt="" class="size-full object-cover" @error="useFallback">
    <span v-else>♪</span>
  </span>
</template>

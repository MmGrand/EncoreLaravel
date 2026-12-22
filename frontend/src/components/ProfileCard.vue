<script setup lang="ts">
import type { AvatarKey, ProfileTheme } from '../lib/profile'
import ProfileAvatar from './ProfileAvatar.vue'

defineProps<{
  name: string
  bio: string | null
  theme: ProfileTheme
  avatarKey: AvatarKey | null
  preview?: boolean
}>()
</script>

<template>
  <div class="overflow-hidden rounded-(--radius) border border-white/8 bg-(--surface)">
    <div class="profile-cover" :class="preview ? 'h-12' : 'h-24'" :data-profile-theme="theme" aria-hidden="true" />
    <div :class="preview ? 'px-4 pb-3' : 'px-5 pb-5'">
      <ProfileAvatar :avatar-key="avatarKey" class="relative border-4 border-(--surface)"
        :class="preview ? '-mt-5 w-12' : '-mt-9 w-[4.75rem] text-xl'" />
      <p v-if="preview" class="mt-1 text-sm font-bold wrap-anywhere">{{ name }}</p>
      <h1 v-else class="mt-1 text-[1.65rem] leading-tight font-extrabold tracking-tight wrap-anywhere">{{ name }}</h1>
      <p v-if="bio" class="muted mt-2 text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap">{{ bio }}</p>
      <slot />
    </div>
  </div>
</template>

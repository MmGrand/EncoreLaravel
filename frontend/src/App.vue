<script setup lang="ts">
import { ref } from 'vue'
import { useAuthStore } from './stores/auth'
import { useSoundStore } from './stores/sound'

const auth = useAuthStore()
const sound = useSoundStore()
const volumeOpen = ref(false)
</script>

<template>
  <div class="shell">
    <header class="shell-header">
      <div class="shell-header-inner">
        <RouterLink :to="{ name: auth.user ? 'home' : 'login' }" class="brand">
          <span class="brand-mark" aria-hidden="true">E</span>
          <span class="brand-name">encore<span class="text-link">.</span></span>
        </RouterLink>
        <nav v-if="auth.user" class="nav" aria-label="Основная навигация">
          <RouterLink :to="{ name: 'home' }" class="nav-link">Кабинет</RouterLink>
          <RouterLink :to="{ name: 'quizzes' }" class="nav-link">Мои квизы</RouterLink>
        </nav>
        <nav v-else class="nav" aria-label="Авторизация">
          <RouterLink :to="{ name: 'login' }" class="nav-link">Войти</RouterLink>
          <RouterLink :to="{ name: 'register' }" class="nav-link">Регистрация</RouterLink>
        </nav>
      </div>
      <p v-if="sound.storageError" role="alert" class="sound-error">{{ sound.storageError }}</p>
    </header>
    <main class="shell-main">
      <RouterView />
    </main>
    <div class="volume-control" :class="{ 'is-open': volumeOpen }">
      <label id="volume-panel" class="volume-panel">
        <span>Громкость</span>
        <input type="range" min="0" max="1" step="0.05" :value="sound.volume"
          :aria-valuetext="`${Math.round(sound.volume * 100)}%`"
          @input="sound.setVolume(Number(($event.target as HTMLInputElement).value))" />
      </label>
      <button class="volume-button" type="button" aria-controls="volume-panel"
        :aria-expanded="volumeOpen" aria-label="Регулятор громкости"
        @click="volumeOpen = !volumeOpen">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
          stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M11 5 6 9H3v6h3l5 4V5Z" />
          <path d="M15.5 8.5a5 5 0 0 1 0 7" />
          <path d="M19 5a10 10 0 0 1 0 14" />
        </svg>
      </button>
    </div>
  </div>
</template>

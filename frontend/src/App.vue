<script setup lang="ts">
import { useAuthStore } from './stores/auth'
import { useSoundStore } from './stores/sound'

const auth = useAuthStore()
const sound = useSoundStore()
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
        <label class="global-volume">
          <span>Громкость</span>
          <input type="range" min="0" max="1" step="0.05" :value="sound.volume"
            :aria-valuetext="`${Math.round(sound.volume * 100)}%`"
            @input="sound.setVolume(Number(($event.target as HTMLInputElement).value))" />
        </label>
      </div>
      <p v-if="sound.storageError" role="alert" class="sound-error">{{ sound.storageError }}</p>
    </header>
    <main class="shell-main">
      <RouterView />
    </main>
  </div>
</template>

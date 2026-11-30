<script setup lang="ts">
import { useAuthStore } from './stores/auth'

const auth = useAuthStore()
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
    </header>
    <main class="shell-main">
      <RouterView />
    </main>
  </div>
</template>

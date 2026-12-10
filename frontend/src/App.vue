<script setup lang="ts">
import { useRoute } from 'vue-router'
import { useAuthStore } from './stores/auth'

const auth = useAuthStore()
const route = useRoute()
</script>

<template>
  <div class="shell">
    <header class="shell-header">
      <div class="shell-header-inner">
        <RouterLink :to="{ name: 'home' }" class="brand">
          <span class="brand-mark" aria-hidden="true">E</span>
          <span class="brand-name">encore<span class="text-link">.</span></span>
        </RouterLink>
        <nav v-if="auth.user" class="nav" aria-label="Основная навигация">
          <RouterLink :to="{ name: 'quizzes' }" class="nav-link">Мои квизы</RouterLink>
          <RouterLink :to="{ name: 'quiz-catalog' }" class="nav-link">Каталог</RouterLink>
          <RouterLink :to="{ name: 'my-attempts' }" class="nav-link">История</RouterLink>
          <RouterLink :to="{ name: 'profile', params: { id: auth.user.id } }" class="nav-link">Профиль</RouterLink>
        </nav>
        <nav v-else class="nav" aria-label="Авторизация">
          <RouterLink :to="{ name: 'login', query: route.query }" class="nav-link">Войти</RouterLink>
          <RouterLink :to="{ name: 'register', query: route.query }" class="nav-link">Регистрация</RouterLink>
        </nav>
      </div>
    </header>
    <main class="shell-main">
      <RouterView />
    </main>
  </div>
</template>

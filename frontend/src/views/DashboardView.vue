<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()
const errorMessage = ref('')

async function signOut(): Promise<void> {
  errorMessage.value = ''

  try {
    await auth.logout()
    await router.replace({ name: 'login' })
  } catch {
    errorMessage.value = 'Не удалось выйти. Проверьте подключение и повторите попытку.'
  }
}

</script>

<template>
  <section class="page-stack">
    <div class="page-heading">
      <div>
        <p class="eyebrow">Личный кабинет / Encore</p>
        <h1 class="page-title">Привет, {{ auth.user?.name }}</h1>
        <p class="page-description">Здесь начинается ваш следующий музыкальный квиз.</p>
      </div>
      <button type="button" class="button button-secondary" @click="signOut">
        Выйти
      </button>
    </div>

    <p v-if="errorMessage" role="alert" class="notice notice-error">
      {{ errorMessage }}
    </p>

    <div class="panel">
      <p class="eyebrow">Ваша коллекция</p>
      <h2 class="section-title mt-3">Музыка, из которой получаются вопросы</h2>
      <p class="page-description">Создавайте квизы, добавляйте аудиофрагменты и редактируйте варианты ответов.</p>
      <div class="editor-actions mt-6">
        <RouterLink :to="{ name: 'quizzes' }" class="button button-primary">Мои квизы</RouterLink>
        <RouterLink :to="{ name: 'quiz-create' }" class="button button-secondary">Создать квиз</RouterLink>
      </div>
    </div>
  </section>
</template>

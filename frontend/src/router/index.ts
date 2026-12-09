import { createRouter, createWebHistory } from 'vue-router'
import AuthView from '../views/AuthView.vue'
import DashboardView from '../views/DashboardView.vue'
import HomeView from '../views/HomeView.vue'
import QuizListView from '../views/QuizListView.vue'
import QuizPlayView from '../views/QuizPlayView.vue'
import QuizCatalogView from '../views/QuizCatalogView.vue'
import MyQuizAttemptsView from '../views/MyQuizAttemptsView.vue'
import { useAuthStore } from '../stores/auth'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/quizzes',
      name: 'quizzes',
      component: QuizListView,
      meta: { requiresAuth: true },
    },
    {
      path: '/catalog',
      name: 'quiz-catalog',
      component: QuizCatalogView,
      meta: { requiresAuth: true },
    },
    {
      path: '/my-attempts',
      name: 'my-attempts',
      component: MyQuizAttemptsView,
      meta: { requiresAuth: true },
    },
    {
      path: '/quizzes/new',
      name: 'quiz-create',
      component: () => import('../views/QuizEditorView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/quizzes/:id/edit',
      name: 'quiz-edit',
      component: () => import('../views/QuizEditorView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/quizzes/:id/play',
      name: 'quiz-play',
      component: QuizPlayView,
      meta: { requiresAuth: true },
    },
    {
      path: '/quizzes/:id/attempts',
      name: 'quiz-attempts',
      component: () => import('../views/QuizAttemptsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/quizzes/:id/leaderboard',
      name: 'quiz-leaderboard',
      component: () => import('../views/QuizLeaderboardView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/',
      name: 'home',
      component: HomeView,
    },
    {
      path: '/dashboard',
      name: 'dashboard',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/profile',
      name: 'my-profile',
      component: () => import('../views/ProfileView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/players/:id',
      name: 'player-profile',
      component: () => import('../views/ProfileView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/login',
      name: 'login',
      component: AuthView,
      props: { mode: 'login' },
      meta: { guestOnly: true },
    },
    {
      path: '/register',
      name: 'register',
      component: AuthView,
      props: { mode: 'register' },
      meta: { guestOnly: true },
    },
    {
      path: '/:pathMatch(.*)*',
      redirect: { name: 'home' },
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (!auth.initialized) {
    try {
      await auth.loadCurrentUser()
    } catch (error) {
      if (to.name !== 'home') throw error
    }
  }

  if (to.meta.requiresAuth && !auth.user) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.guestOnly && auth.user) {
    return { name: 'home' }
  }
})

import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api } from '../lib/api'

export interface QuizOption {
  id?: number
  text: string
  is_correct: boolean
}

export interface QuizQuestion {
  id?: number
  text: string
  audio_path: string
  audio_duration_ms?: number
  options: QuizOption[]
}

export interface QuizSummary {
  id: number
  title: string
  description: string | null
}

export interface Quiz extends QuizSummary {
  updated_at?: string
  questions: QuizQuestion[]
}

export interface QuizInput {
  title: string
  description: string | null
  questions: QuizQuestion[]
}

export const useQuizStore = defineStore('quiz', () => {
  const quizzes = ref<QuizSummary[]>([])
  const current = ref<Quiz | null>(null)

  async function loadList(): Promise<void> {
    const response = await api.get<{ data: QuizSummary[] }>('/quizzes')
    quizzes.value = response.data.data
  }

  async function load(id: number): Promise<Quiz> {
    const response = await api.get<{ data: Quiz }>(`/quizzes/${id}`)
    current.value = response.data.data
    return response.data.data
  }

  async function save(input: QuizInput, id?: number): Promise<Quiz> {
    const response = id
      ? await api.put<{ data: Quiz }>(`/quizzes/${id}`, input)
      : await api.post<{ data: Quiz }>('/quizzes', input)
    current.value = response.data.data
    return response.data.data
  }

  async function remove(id: number): Promise<void> {
    await api.delete(`/quizzes/${id}`)
    quizzes.value = quizzes.value.filter((quiz) => quiz.id !== id)
    if (current.value?.id === id) current.value = null
  }

  return { quizzes, current, loadList, load, save, remove }
})

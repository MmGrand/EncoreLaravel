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

export interface QuizPlayOption {
  id: number
  text: string
  position: number
}

export interface QuizPlayQuestion {
  id: number
  text: string
  audio_path: string
  audio_duration_ms: number
  position: number
  options: QuizPlayOption[]
}

export interface QuizForPlay extends QuizSummary {
  questions: QuizPlayQuestion[]
}

export interface QuizAttemptAnswer {
  question_id: number
  option_id: number | null
}

export interface QuizAttemptDetail {
  question_id: number
  correct_option_id: number
  chosen_option_id: number | null
  is_correct: boolean
}

export interface QuizAttemptResult {
  score: number
  total: number
  details: QuizAttemptDetail[]
}

export interface QuizAttemptHistory {
  id: number
  score: number
  total: number
  created_at: string
}

export interface QuizAttemptHistoryPage {
  data: QuizAttemptHistory[]
  meta: {
    quiz_title: string
    current_page: number
    last_page: number
    total: number
  }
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

  async function loadForPlay(id: number): Promise<QuizForPlay> {
    const response = await api.get<{ data: QuizForPlay }>(`/quizzes/${id}/play`)
    return response.data.data
  }

  async function submitAttempt(id: number, answers: QuizAttemptAnswer[], idempotencyKey: string): Promise<QuizAttemptResult> {
    const response = await api.post<QuizAttemptResult>(`/quizzes/${id}/attempts`, {
      answers,
      idempotency_key: idempotencyKey,
    })
    return response.data
  }

  async function loadAttempts(id: number, page: number): Promise<QuizAttemptHistoryPage> {
    const response = await api.get<QuizAttemptHistoryPage>(`/quizzes/${id}/attempts`, { params: { page } })
    return response.data
  }

  async function checkAnswer(id: number, questionId: number, optionId: number | null): Promise<number> {
    const response = await api.post<{ correct_option_id: number }>(
      `/quizzes/${id}/questions/${questionId}/answer`, { option_id: optionId },
    )
    return response.data.correct_option_id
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

  return { quizzes, current, loadList, load, loadForPlay, submitAttempt, loadAttempts, checkAnswer, save, remove }
})

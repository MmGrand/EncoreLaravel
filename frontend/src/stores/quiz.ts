import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api } from '../lib/api'

export interface QuizOption {
  id?: number
  text: string
  is_correct: boolean
}

export type QuizAnswerMode = 'choice' | 'text'

export interface QuizTextAnswer {
  artist: string
  song_title: string
  alternatives: string[]
  excluded: string[]
}

export interface QuizQuestion {
  id?: number
  text: string
  audio_path: string
  audio_duration_ms?: number
  options: QuizOption[]
  text_answer?: QuizTextAnswer
}

export interface QuizSummary {
  id: number
  title: string
  description: string | null
  is_published: boolean
  creator_name?: string
  creator_profile_id?: number | null
}

export type QuizSort = 'newest' | 'oldest' | 'title_asc' | 'title_desc'

export interface QuizListPage {
  data: QuizSummary[]
  meta: {
    current_page: number
    last_page: number
    total: number
  }
}

export interface QuizStatistics {
  quiz_count: number
  attempt_count: number
  correct_percentage: number | null
  recent_attempts: Array<{
    id: number
    quiz_id: number
    quiz_title: string
    user_name: string | null
    score: number
    total: number
    created_at: string
  }>
}

export interface Quiz extends QuizSummary {
  answer_mode?: QuizAnswerMode
  updated_at?: string
  questions_locked?: boolean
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
  answer_mode?: QuizAnswerMode
}

export interface QuizForPlay extends Omit<QuizSummary, 'creator_name' | 'creator_profile_id'> {
  is_owner: boolean
  ranked?: boolean
  questions: QuizPlayQuestion[]
}

export type RankedAnswer = QuizAttemptDetail & { duration_ms: number }

export interface RankedResult extends QuizAttemptResult {
  duration_ms: number
  details: RankedAnswer[]
  questions: QuizPlayQuestion[]
}

export type RankedPlayState =
  | { status: 'ready'; total: number; question: QuizPlayQuestion | null }
  | { status: 'question'; total: number; index: number; remaining_ms: number; question: QuizPlayQuestion }
  | { status: 'answered'; total: number; index: number; question: QuizPlayQuestion; answer: RankedAnswer; next_question: QuizPlayQuestion | null }
  | { status: 'completed'; total: number; result: RankedResult }

export interface LeaderboardPage {
  data: Array<{ id: number; place: number; user_name: string; profile_id: number | null; score: number; total: number; duration_ms: number }>
  meta: { quiz_title: string; current_page: number; last_page: number; total: number }
}

export type QuizAttemptAnswer = { question_id: number } &
  ({ option_id: number | null } | { answer_text: string | null })

export interface QuizTextFeedback {
  correct_artist: string
  is_correct: boolean
}

export type QuizAttemptDetail = { question_id: number; is_correct: boolean } & (
  | { correct_option_id: number; chosen_option_id: number | null }
  | (QuizTextFeedback & { answer_text: string | null; song_title?: string })
)

export interface QuizAttemptResult {
  score: number
  total: number
  details: QuizAttemptDetail[]
  is_saved: boolean
}

export interface QuizAttemptHistory {
  id: number
  user_name: string | null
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

export interface MyQuizAttempt {
  id: number
  quiz_id: number
  quiz_title: string
  score: number
  total: number
  created_at: string
}

export interface MyQuizAttemptPage {
  data: MyQuizAttempt[]
  meta: {
    current_page: number
    last_page: number
    total: number
  }
}

export interface QuizInput {
  title: string
  description: string | null
  answer_mode: QuizAnswerMode
  questions: QuizQuestion[]
}

export const useQuizStore = defineStore('quiz', () => {
  const quizzes = ref<QuizSummary[]>([])
  const current = ref<Quiz | null>(null)

  async function loadList(search: string, sort: QuizSort, page: number): Promise<QuizListPage> {
    const response = await api.get<QuizListPage>('/quizzes', { params: { search, sort, page } })
    return response.data
  }

  async function loadCatalog(search: string, sort: QuizSort, page: number): Promise<QuizListPage> {
    const response = await api.get<QuizListPage>('/catalog/quizzes', { params: { search, sort, page } })
    return response.data
  }

  async function setPublication(id: number, published: boolean): Promise<QuizSummary> {
    const response = await api.put<{ data: QuizSummary }>(`/quizzes/${id}/publication`, { published })
    return response.data.data
  }

  async function loadStatistics(): Promise<QuizStatistics> {
    const response = await api.get<QuizStatistics>('/statistics')
    return response.data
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

  async function loadRankedPlay(id: number): Promise<RankedPlayState> {
    return (await api.get<RankedPlayState>(`/quizzes/${id}/ranked-play`)).data
  }

  async function startRankedQuestion(id: number): Promise<RankedPlayState> {
    return (await api.post<RankedPlayState>(`/quizzes/${id}/ranked-play/questions`)).data
  }

  async function answerRankedQuestion(id: number, questionId: number, answer: number | string): Promise<RankedPlayState> {
    const payload = typeof answer === 'string' ? { answer_text: answer } : { option_id: answer }
    return (await api.post<RankedPlayState>(`/quizzes/${id}/ranked-play/questions/${questionId}/answer`, payload)).data
  }

  async function loadLeaderboard(id: number, page: number): Promise<LeaderboardPage> {
    return (await api.get<LeaderboardPage>(`/quizzes/${id}/leaderboard`, { params: { page } })).data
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

  async function loadMyAttempts(page: number): Promise<MyQuizAttemptPage> {
    const response = await api.get<MyQuizAttemptPage>('/my/attempts', { params: { page } })
    return response.data
  }

  async function checkAnswer(id: number, questionId: number, optionId: number | null): Promise<number> {
    const response = await api.post<{ correct_option_id: number }>(
      `/quizzes/${id}/questions/${questionId}/answer`, { option_id: optionId },
    )
    return response.data.correct_option_id
  }

  async function checkTextAnswer(id: number, questionId: number, answer: string | null): Promise<QuizTextFeedback> {
    const response = await api.post<QuizTextFeedback>(
      `/quizzes/${id}/questions/${questionId}/answer`, { answer_text: answer },
    )
    return response.data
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

  return {
    quizzes,
    current,
    loadList,
    loadCatalog,
    setPublication,
    loadStatistics,
    load,
    loadForPlay,
    loadRankedPlay,
    startRankedQuestion,
    answerRankedQuestion,
    loadLeaderboard,
    submitAttempt,
    loadAttempts,
    loadMyAttempts,
    checkAnswer,
    checkTextAnswer,
    save,
    remove,
  }
})

// @vitest-environment happy-dom
import { createApp, nextTick, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import QuizPlayView from './QuizPlayView.vue'

vi.mock('../lib/api', () => ({
  api: { get: vi.fn(), post: vi.fn() },
}))
vi.mock('../components/AudioPlayer.vue', async () => {
  const { defineComponent, h } = await import('vue')
  return {
    default: defineComponent({
      props: ['savedPath'],
      setup(props) {
        return () => h('div', { 'data-audio-path': props.savedPath })
      },
    }),
  }
})

let app: App
let container: HTMLDivElement

const quiz = {
  id: 9,
  title: 'Музыка',
  description: null,
  questions: [
    {
      id: 11,
      text: 'Первый вопрос',
      audio_path: 'quiz-audio/first.wav',
      audio_duration_ms: 1000,
      position: 0,
      options: [{ id: 101, text: 'Да', position: 0 }, { id: 102, text: 'Нет', position: 1 }],
    },
    {
      id: 12,
      text: 'Второй вопрос',
      audio_path: 'quiz-audio/second.wav',
      audio_duration_ms: 1000,
      position: 1,
      options: [{ id: 201, text: 'Верно', position: 0 }, { id: 202, text: 'Неверно', position: 1 }],
    },
  ],
}

function button(text: string): HTMLButtonElement {
  const found = Array.from(container.querySelectorAll('button')).find((item) => item.textContent?.trim() === text)
  if (!found) throw new Error(`Кнопка не найдена: ${text}`)
  return found
}

async function selectOption(index: number): Promise<void> {
  const option = container.querySelectorAll<HTMLInputElement>('input[type="radio"]')[index]
  if (!option) throw new Error(`Вариант ${index + 1} не найден`)
  option.checked = true
  option.dispatchEvent(new Event('change', { bubbles: true }))
  await nextTick()
}

async function mount(): Promise<void> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/quizzes', name: 'quizzes', component: { template: '<div />' } },
      { path: '/quizzes/:id/play', name: 'quiz-play', component: QuizPlayView },
    ],
  })
  await router.push('/quizzes/9/play')
  await router.isReady()
  container = document.createElement('div')
  document.body.appendChild(container)
  const pinia = createPinia()
  setActivePinia(pinia)
  app = createApp({ template: '<RouterView />' })
  app.use(pinia)
  app.use(router)
  app.mount(container)
  await vi.waitFor(() => expect(container.textContent).toContain('Первый вопрос'))
}

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(api.get).mockResolvedValue({ data: { data: quiz } })
})

afterEach(() => {
  app?.unmount()
  container?.remove()
  vi.restoreAllMocks()
})

describe('quiz player', () => {
  it('presents questions sequentially and reveals the review only after submission', async () => {
    vi.mocked(api.post).mockResolvedValue({
      data: {
        score: 1,
        total: 2,
        details: [
          { question_id: 11, correct_option_id: 101, chosen_option_id: 101, is_correct: true },
          { question_id: 12, correct_option_id: 201, chosen_option_id: 202, is_correct: false },
        ],
      },
    })
    await mount()

    expect(api.get).toHaveBeenCalledWith('/quizzes/9/play')
    await selectOption(0)
    button('Далее').click()
    await nextTick()
    expect(container.textContent).toContain('Второй вопрос')
    expect(container.textContent).not.toContain('Правильный ответ:')

    await selectOption(1)
    button('Завершить квиз').click()
    await vi.waitFor(() => expect(api.post).toHaveBeenCalledWith('/quizzes/9/attempts', {
      answers: [{ question_id: 11, option_id: 101 }, { question_id: 12, option_id: 202 }],
    }))
    await vi.waitFor(() => expect(container.textContent).toContain('Правильных ответов: 1 из 2'))
    expect(container.textContent).toContain('Правильный ответ: Верно')
  })

  it('keeps selected answers when submitting the attempt fails', async () => {
    vi.mocked(api.post).mockRejectedValue(new Error('offline'))
    await mount()

    await selectOption(0)
    button('Далее').click()
    await nextTick()
    await selectOption(1)
    button('Завершить квиз').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Ваши выборы сохранены'))

    expect(container.querySelectorAll<HTMLInputElement>('input[type="radio"]')[1]?.checked).toBe(true)
    expect(container.textContent).not.toContain('Правильный ответ:')
  })
})

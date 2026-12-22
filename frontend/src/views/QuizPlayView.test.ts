// @vitest-environment happy-dom
import { createApp, nextTick, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api, initializeCsrf } from '../lib/api'
import QuizPlayView from './QuizPlayView.vue'

vi.mock('../lib/api', () => ({
  api: { get: vi.fn(), post: vi.fn() },
  initializeCsrf: vi.fn().mockResolvedValue(undefined),
}))
vi.mock('../components/AudioPlayer.vue', async () => {
  const { defineComponent, h } = await import('vue')
  return {
    default: defineComponent({
      props: ['savedPath', 'beforePlay', 'loadPlaybackUrl'],
      emits: ['started'],
      setup(props, { emit }) {
        return () => h('button', {
          type: 'button',
          'data-audio-path': props.savedPath,
          onClick: async () => {
            if (props.beforePlay) await props.beforePlay()
            if (props.loadPlaybackUrl) await props.loadPlaybackUrl()
            emit('started')
          },
        }, 'Воспроизвести трек')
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
  is_published: false,
  is_owner: false,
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
  const found = Array.from(container.querySelectorAll('button'))
    .find((item) => item.getAttribute('aria-label') === text || item.textContent?.trim().startsWith(text))
  if (!found) throw new Error(`Кнопка не найдена: ${text}`)
  return found
}

async function selectOption(index: number): Promise<void> {
  const option = container.querySelectorAll<HTMLInputElement>('input[type="radio"]')[index]
  if (!option) throw new Error(`Вариант ${index + 1} не найден`)
  option.click()
  await nextTick()
}

async function startAudio(): Promise<void> {
  button('Воспроизвести трек').click()
  await nextTick()
}

async function mount(waitForLoaded = true, guest = false): Promise<void> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/quizzes', name: 'quizzes', component: { template: '<div />' } },
      { path: '/catalog', name: 'quiz-catalog', component: { template: '<div />' } },
      { path: '/quizzes/:id/play', name: 'quiz-play', component: QuizPlayView },
      { path: '/quizzes/:id/guest', name: 'quiz-guest-play', component: QuizPlayView, props: { guest: true } },
      { path: '/quizzes/:id/attempts', name: 'quiz-attempts', component: { template: '<div />' } },
      { path: '/quizzes/:id/leaderboard', name: 'quiz-leaderboard', component: { template: '<div />' } },
      { path: '/my-attempts', name: 'my-attempts', component: { template: '<div />' } },
    ],
  })
  await router.push(guest ? '/quizzes/9/guest' : '/quizzes/9/play')
  await router.isReady()
  container = document.createElement('div')
  document.body.appendChild(container)
  const pinia = createPinia()
  setActivePinia(pinia)
  app = createApp({ template: '<RouterView />' })
  app.use(pinia)
  app.use(router)
  app.mount(container)
  if (waitForLoaded) await vi.waitFor(() => expect(container.textContent).toContain('Первый вопрос'))
}

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(api.get).mockResolvedValue({ data: { data: quiz } })
})

afterEach(() => {
  app?.unmount()
  container?.remove()
  vi.useRealTimers()
  vi.restoreAllMocks()
})

describe('quiz player', () => {
  it('plays a guest quiz, shows an unsaved result, and can restart', async () => {
    const { audio_path: _audioPath, ...question } = quiz.questions[0]!
    vi.mocked(api.get)
      .mockResolvedValue({ data: { data: { ...quiz, is_published: true, publication_mode: 'guest', questions: [question] } } })
      .mockResolvedValueOnce({ data: { data: { ...quiz, questions: [question] } } })
      .mockResolvedValueOnce({ data: { playback_url: 'https://storage.example/guest' } })
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { correct_option_id: 101 } })
      .mockResolvedValueOnce({ data: { score: 1, total: 1, details: [], is_saved: false } })
    await mount(true, true)
    expect(api.get).toHaveBeenCalledWith('/quizzes/9/guest-play')

    await startAudio()
    await vi.waitFor(() => expect(container.querySelector<HTMLInputElement>('input[type="radio"]')?.disabled).toBe(false))
    expect(api.get).toHaveBeenCalledWith('/quizzes/9/guest-play/questions/11/audio')
    await selectOption(0)
    await vi.waitFor(() => expect(button('Посмотреть результат')).toBeTruthy())
    button('Посмотреть результат').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Результат этого прохождения не сохранён.'))
    expect(initializeCsrf).toHaveBeenCalledTimes(1)
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/guest-play/questions/11/answer', { option_id: 101 })
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/guest-play/result', { answers: [{ question_id: 11, option_id: 101 }] })
    expect(container.textContent).not.toContain('Мои прохождения')

    button('Пройти ещё раз').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Первый вопрос'))
    expect(container.textContent).not.toContain('Результат этого прохождения не сохранён.')
  })

  it('submits the text form after Play and reveals the song only in the result', async () => {
    const question = { ...quiz.questions[0], options: [], answer_mode: 'text' }
    vi.mocked(api.get).mockResolvedValueOnce({ data: { data: { ...quiz, questions: [question] } } })
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { correct_artist: 'Depeche Mode', is_correct: true } })
      .mockResolvedValueOnce({ data: {
        score: 1, total: 1, is_saved: true, details: [{
          question_id: 11, answer_text: 'Депеш Мод', correct_artist: 'Depeche Mode',
          song_title: 'Enjoy the Silence', is_correct: true,
        }],
      } })
    await mount()
    const input = container.querySelector<HTMLInputElement>('form input')!
    expect(input.disabled).toBe(true)
    expect(container.querySelector('input[type="radio"]')).toBeNull()
    await startAudio()
    expect(input.disabled).toBe(false)
    expect(button('Ответить').disabled).toBe(true)
    input.value = ' Депеш Мод '
    input.dispatchEvent(new Event('input', { bubbles: true }))
    await nextTick()
    input.form!.requestSubmit()
    await vi.waitFor(() => expect(container.textContent).toContain('Исполнитель: Depeche Mode'))
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/questions/11/answer', { answer_text: 'Депеш Мод' })
    expect(container.textContent).toContain('Верно!')
    expect(container.textContent).not.toContain('Enjoy the Silence')
    button('Посмотреть результат').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Песня: Enjoy the Silence'))
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/attempts', {
      answers: [{ question_id: 11, answer_text: 'Депеш Мод' }], idempotency_key: expect.any(String),
    })
  })

  it('shows the saved ranked result without offering another attempt', async () => {
    vi.mocked(api.get).mockImplementation(async (url) => {
      if (url === '/quizzes/9/ranked-play') return { data: { status: 'ready', total: 1, question: quiz.questions[0] } }
      return { data: { data: { ...quiz, ranked: true, questions: [] } } }
    })
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { status: 'question', index: 0, total: 1, remaining_ms: 30000, question: quiz.questions[0] } })
      .mockResolvedValueOnce({ data: { status: 'completed', total: 1, result: { score: 1, total: 1, duration_ms: 1000, details: [{ question_id: 11, chosen_option_id: 101, correct_option_id: 101, is_correct: true, duration_ms: 1000 }], questions: quiz.questions, is_saved: true } } })
    await mount(false)
    await vi.waitFor(() => expect(container.textContent).toContain('Первый вопрос'))
    expect(container.textContent).not.toContain('Турнирная таблица')
    await startAudio()
    await vi.waitFor(() => expect(container.querySelector<HTMLInputElement>('input[value="101"]')?.disabled).toBe(false))
    container.querySelector<HTMLInputElement>('input[value="101"]')!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Посмотреть результат'))
    button('Посмотреть результат').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Ваш результат'))
    expect(container.textContent).not.toContain('Пройти ещё раз')
    expect(container.querySelector('input[type="radio"]')).toBeNull()
    expect(container.querySelector('a[href="/quizzes/9/leaderboard"]')).not.toBeNull()
  })

  it('opens the completed result immediately when revisiting a ranked quiz', async () => {
    vi.mocked(api.get).mockImplementation(async (url) => url === '/quizzes/9/ranked-play'
      ? { data: { status: 'completed', total: 2, result: { score: 0, total: 2, duration_ms: 60000, average_duration_ms: null, details: [], questions: [], is_saved: true } } }
      : { data: { data: { ...quiz, ranked: true, questions: [] } } })
    await mount(false)
    await vi.waitFor(() => expect(container.textContent).toContain('Ваш результат'))
    expect(container.textContent).toContain('—')
    expect(container.textContent).not.toContain('Пройти ещё раз')
    expect(api.post).not.toHaveBeenCalled()
  })

  it('only enables answers after playback starts, and locks them again for each new question', async () => {
    vi.mocked(api.post).mockResolvedValue({ data: { correct_option_id: 101 } })
    await mount()
    const option = container.querySelector<HTMLInputElement>('input[type="radio"]')!
    expect(button('Воспроизвести трек').compareDocumentPosition(option) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(option.disabled).toBe(true)
    expect(container.textContent).toContain('Включите аудио, чтобы выбрать ответ')
    option.click()
    option.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(api.post).not.toHaveBeenCalled()
    expect(container.querySelector('.play-option-disabled')).not.toBeNull()

    await startAudio()
    expect(option.disabled).toBe(false)
    expect(container.querySelector('.play-option-disabled')).toBeNull()
    await selectOption(0)
    await vi.waitFor(() => expect(container.textContent).toContain('Следующий трек'))
    expect(container.querySelectorAll('.play-option-disabled')).toHaveLength(2)
    expect(container.querySelector('.play-options-answered')).not.toBeNull()
    expect(container.querySelector('.play-option-selected.play-option-correct')).not.toBeNull()
    button('Следующий трек').click()
    await nextTick()
    expect(container.querySelector<HTMLInputElement>('input[type="radio"]')?.disabled).toBe(true)
    expect(container.textContent).toContain('Включите аудио, чтобы выбрать ответ')
  })

  it('marks correct and incorrect choices and waits before submitting the final answer', async () => {
    vi.mocked(api.get).mockResolvedValue({ data: { data: { ...quiz, is_owner: true } } })
    vi.mocked(api.post).mockImplementation(async (url) => {
      if (url === '/quizzes/9/questions/11/answer') return { data: { correct_option_id: 101 } }
      if (url === '/quizzes/9/questions/12/answer') return { data: { correct_option_id: 201 } }
      return {
        data: {
          score: 1,
          total: 2,
          is_saved: false,
          details: [
            { question_id: 11, correct_option_id: 101, chosen_option_id: 101, is_correct: true },
            { question_id: 12, correct_option_id: 201, chosen_option_id: 202, is_correct: false },
          ],
        },
      }
    })
    await mount()

    expect(api.get).toHaveBeenCalledWith('/quizzes/9/play')
    await startAudio()
    await selectOption(0)
    expect(container.querySelector<HTMLInputElement>('input[type="radio"]')?.disabled).toBe(true)
    await vi.waitFor(() => expect(container.querySelector('.play-option-correct')?.textContent).toContain('Да'))
    expect(container.querySelector('.play-option-incorrect')).toBeNull()
    expect(container.textContent).toContain('Верно!')
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/questions/11/answer', { option_id: 101 })
    container.querySelector('a')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }))
    await nextTick()
    expect(container.querySelector('.play-question-meta')?.textContent).toContain('ВОПРОС 1 ИЗ 2')
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
    await nextTick()
    expect(container.textContent).toContain('Второй вопрос')
    expect(container.querySelector('[aria-label="Ваши ответы"]')?.textContent).toContain('Первый вопрос')
    expect(container.querySelector('.segment-correct')).not.toBeNull()
    expect(container.textContent).not.toContain('Правильный ответ:')

    await startAudio()
    await selectOption(1)
    await vi.waitFor(() => expect(container.querySelector('.play-option-incorrect')?.textContent).toContain('Неверно'))
    expect(container.querySelector('.play-option-correct')?.textContent).toContain('Верно')
    expect(container.textContent).toContain('Правильный ответ: Верно')
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/questions/12/answer', { option_id: 202 })
    expect(api.post).not.toHaveBeenCalledWith('/quizzes/9/attempts', expect.anything())
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
    await vi.waitFor(() => expect(api.post).toHaveBeenCalledWith('/quizzes/9/attempts', {
      answers: [{ question_id: 11, option_id: 101 }, { question_id: 12, option_id: 202 }],
      idempotency_key: expect.any(String),
    }))
    await vi.waitFor(() => expect(container.textContent).toContain('Правильных ответов: 1 из 2'))
    expect(container.textContent).toContain('Правильный ответ: Верно')
    expect(container.textContent).toContain('Тренировочное прохождение. Результат не учитывается в рейтинге и статистике.')
    expect(container.querySelector('a[href="/my-attempts"]')).toBeNull()
    expect(container.querySelector('a[href^="/quizzes/9/attempts"]')?.textContent).toContain('История прохождений')
  })

  it('keeps selected answers when submitting the attempt fails', async () => {
    vi.mocked(api.post).mockImplementation(async (url) => {
      if (url === '/quizzes/9/questions/11/answer') return { data: { correct_option_id: 101 } }
      if (url === '/quizzes/9/questions/12/answer') return { data: { correct_option_id: 201 } }
      throw new Error('offline')
    })
    await mount()

    await startAudio()
    await selectOption(0)
    await vi.waitFor(() => expect(container.textContent).toContain('Следующий трек'))
    button('Следующий трек').click()
    await nextTick()
    await startAudio()
    await selectOption(1)
    await vi.waitFor(() => expect(container.textContent).toContain('Посмотреть результат'))
    button('Посмотреть результат').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Ваши выборы сохранены'))

    expect(container.querySelectorAll<HTMLInputElement>('input[type="radio"]')[1]?.checked).toBe(true)
    expect(container.querySelectorAll<HTMLInputElement>('input[type="radio"]')[1]?.disabled).toBe(true)
    expect(container.textContent).toContain('Повторить отправку')
    button('Повторить отправку').click()
    await vi.waitFor(() => {
      const attempts = vi.mocked(api.post).mock.calls.filter(([url]) => url === '/quizzes/9/attempts')
      expect(attempts).toHaveLength(2)
      expect(attempts[0]?.[1]).toEqual(attempts[1]?.[1])
    })
    const firstRequest = vi.mocked(api.post).mock.calls.filter(([url]) => url === '/quizzes/9/attempts')[0]?.[1] as { idempotency_key: string }
    app.unmount()
    container.remove()
    await mount()
    await startAudio()
    await selectOption(0)
    await vi.waitFor(() => expect(container.textContent).toContain('Следующий трек'))
    button('Следующий трек').click()
    await nextTick()
    await startAudio()
    await selectOption(1)
    await vi.waitFor(() => expect(container.textContent).toContain('Посмотреть результат'))
    button('Посмотреть результат').click()
    await vi.waitFor(() => {
      const attempts = vi.mocked(api.post).mock.calls.filter(([url]) => url === '/quizzes/9/attempts')
      expect(attempts).toHaveLength(3)
      expect(attempts[2]?.[1]).toMatchObject({ idempotency_key: expect.not.stringMatching(firstRequest.idempotency_key) })
    })
  })

  it('reveals the correct answer after a timeout and offers no manual skip for choice questions', async () => {
    vi.useFakeTimers()
    vi.mocked(api.post).mockImplementation(async (url) => {
      if (url === '/quizzes/9/questions/11/answer') return { data: { correct_option_id: 101 } }
      if (url === '/quizzes/9/questions/12/answer') return { data: { correct_option_id: 201 } }
      return {
        data: {
          score: 0,
          total: 2,
          is_saved: false,
          details: [
            { question_id: 11, correct_option_id: 101, chosen_option_id: null, is_correct: false },
            { question_id: 12, correct_option_id: 201, chosen_option_id: null, is_correct: false },
          ],
        },
      }
    })
    await mount(false)
    await vi.advanceTimersByTimeAsync(0)
    await nextTick()
    expect(container.textContent).toContain('Первый вопрос')

    const timer = container.querySelector('[role="timer"]')
    expect(timer?.textContent).toBe('30')
    await vi.advanceTimersByTimeAsync(5000)
    expect(timer?.textContent).toBe('30')
    button('Воспроизвести трек').click()
    await vi.advanceTimersByTimeAsync(3500)
    expect(container.querySelector('[role="timer"]')?.textContent).toBe('27')
    await vi.advanceTimersByTimeAsync(26_500)
    await nextTick()
    expect(container.textContent).toContain('Первый вопрос')
    expect(container.textContent).toContain('Правильный ответ: Да')
    expect(container.querySelector('.play-option-correct')?.textContent).toContain('Да')
    expect(container.querySelectorAll<HTMLInputElement>('input[type="radio"]:disabled')).toHaveLength(2)
    expect(container.querySelector('.play-options-answered')).not.toBeNull()
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/questions/11/answer', { option_id: null })
    button('Следующий трек').click()
    await nextTick()
    expect(container.textContent).toContain('Второй вопрос')
    expect(container.textContent).not.toContain('Правильный ответ: Да')
    expect(container.querySelector('.play-question')?.textContent).not.toContain('Время вышло')
    expect(container.querySelector('[aria-label="Ваши ответы"]')?.textContent).toContain('Время вышло')

    button('Воспроизвести трек').click()
    await vi.advanceTimersByTimeAsync(0)
    expect(container.querySelector('button[aria-label="Пропустить"]')).toBeNull()
    await vi.advanceTimersByTimeAsync(30_000)
    expect(container.textContent).toContain('Правильный ответ: Верно')
    expect(api.post).not.toHaveBeenCalledWith('/quizzes/9/attempts', expect.anything())
    button('Посмотреть результат').click()
    await vi.advanceTimersByTimeAsync(0)

    expect(api.post).toHaveBeenCalledWith('/quizzes/9/attempts', {
      answers: [{ question_id: 11, option_id: null }, { question_id: 12, option_id: null }],
      idempotency_key: expect.any(String),
    })
    expect(container.textContent).toContain('Правильных ответов: 0 из 2')
    expect(container.textContent).toContain('в ней сохранён результат вашего первого прохождения.')
    expect(container.textContent).toContain('Время вышло — ответ не выбран.')
    expect(container.textContent).not.toContain('Ответ пропущен.')
  })

  it('retains the selected answer and retries a failed answer check', async () => {
    vi.mocked(api.post).mockRejectedValueOnce(new Error('offline'))
      .mockResolvedValueOnce({ data: { correct_option_id: 101 } })
    await mount()
    await startAudio()
    await selectOption(1)
    await vi.waitFor(() => expect(container.textContent).toContain('Не удалось получить правильный ответ'))

    expect(container.textContent).not.toContain('Следующий трек')
    expect(container.querySelectorAll<HTMLInputElement>('input[type="radio"]')[1]?.checked).toBe(true)
    button('Повторить загрузку ответа').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Правильный ответ: Да'))
    expect(api.post).toHaveBeenLastCalledWith('/quizzes/9/questions/11/answer', { option_id: 102 })
    expect(container.querySelector('.play-option-incorrect')?.textContent).toContain('Нет')
    expect(container.textContent).toContain('Следующий трек')
  })
})

// @vitest-environment happy-dom
import { createApp, nextTick, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import RankedQuizPlay from './RankedQuizPlay.vue'

vi.mock('../lib/api', () => ({ api: { get: vi.fn(), post: vi.fn() } }))
vi.mock('./AudioPlayer.vue', async () => {
  const { defineComponent, h } = await import('vue')
  return {
    default: defineComponent({
      props: { beforePlay: Function },
      emits: ['started'],
      setup(props, { emit }) {
        return () => h('button', {
          type: 'button',
          onClick: () => void props.beforePlay?.().then(() => emit('started')).catch(() => {}),
        }, 'Воспроизвести трек')
      },
    }),
  }
})

let app: App
let container: HTMLDivElement
const question = {
  id: 11,
  text: 'Узнайте мелодию',
  audio_path: 'quiz-audio/one.wav',
  audio_duration_ms: 30000,
  position: 0,
  options: [{ id: 101, text: 'Да', position: 0 }, { id: 102, text: 'Нет', position: 1 }],
}

function button(text: string): HTMLButtonElement {
  const found = Array.from(container.querySelectorAll('button'))
    .find(item => item.getAttribute('aria-label') === text || item.textContent?.trim().startsWith(text))
  if (!found) throw new Error(`Кнопка не найдена: ${text}`)
  return found
}

async function mount(): Promise<void> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/catalog', name: 'quiz-catalog', component: { template: '<div />' } },
      { path: '/my-attempts', name: 'my-attempts', component: { template: '<div />' } },
      { path: '/quizzes/:id/leaderboard', name: 'quiz-leaderboard', component: { template: '<div />' } },
    ],
  })
  await router.push('/quizzes/9/leaderboard')
  const pinia = createPinia()
  setActivePinia(pinia)
  container = document.createElement('div')
  document.body.appendChild(container)
  app = createApp(RankedQuizPlay, { quizId: 9, title: 'Музыка' })
  app.use(pinia)
  app.use(router)
  app.mount(container)
  await vi.waitFor(() => expect(container.textContent).toContain('Воспроизвести трек'))
}

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(api.get).mockResolvedValue({ data: { status: 'ready', total: 1, question } })
})

afterEach(() => {
  app?.unmount()
  container?.remove()
  vi.restoreAllMocks()
})

describe('ranked quiz play', () => {
  it('lets the player skip a started text question and shows the skip on the results screen', async () => {
    const textQuestion = { ...question, answer_mode: 'text', options: [] }
    vi.mocked(api.get).mockResolvedValueOnce({ data: { status: 'ready', total: 1, question: textQuestion } })
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { status: 'question', index: 0, total: 1, remaining_ms: 30000, question: textQuestion } })
      .mockResolvedValueOnce({ data: { status: 'completed', total: 1, result: {
        score: 0, total: 1, duration_ms: 30000, questions: [textQuestion], is_saved: true,
        details: [{ question_id: 11, answer_text: null, correct_artist: 'Eurythmics', is_correct: false, skipped: true, duration_ms: 30000 }],
      } } })
    await mount()
    expect(button('Пропустить').disabled).toBe(true)
    button('Воспроизвести трек').click()
    await vi.waitFor(() => expect(button('Пропустить').disabled).toBe(false))
    button('Пропустить').click()

    await vi.waitFor(() => expect(container.textContent).toContain('ВОПРОС ПРОПУЩЕН'))
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/ranked-play/questions/11/answer', { answer_text: null })
    expect(container.textContent).toContain('Исполнитель: Eurythmics')
    button('Посмотреть результат').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Ответ пропущен.'))
  })

  it('sends a ranked artist answer and shows song details only on the result screen', async () => {
    const textQuestion = { ...question, answer_mode: 'text', options: [] }
    vi.mocked(api.get).mockResolvedValueOnce({ data: { status: 'ready', total: 1, question: textQuestion } })
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { status: 'question', index: 0, total: 1, remaining_ms: 30000, question: textQuestion } })
      .mockResolvedValueOnce({ data: { status: 'completed', total: 1, result: {
        score: 0, total: 1, duration_ms: 1000, questions: [textQuestion], is_saved: true,
        details: [{ question_id: 11, answer_text: 'Кино', correct_artist: 'Сплин',
          song_title: 'Выхода нет', is_correct: false, duration_ms: 1000 }],
      } } })
    await mount()
    button('Воспроизвести трек').click()
    const input = container.querySelector<HTMLInputElement>('form input')!
    await vi.waitFor(() => expect(input.disabled).toBe(false))
    input.value = 'Кино'
    input.dispatchEvent(new Event('input', { bubbles: true }))
    await vi.waitFor(() => expect(button('Ответить').disabled).toBe(false))
    button('Ответить').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Ответ не засчитан.'))
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/ranked-play/questions/11/answer', { answer_text: 'Кино' })
    expect(container.textContent).toContain('Исполнитель: Сплин')
    expect(container.textContent).not.toContain('Выхода нет')
    button('Посмотреть результат').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Песня: Выхода нет'))
  })

  it('starts on the server and displays the saved result and rounded average time', async () => {
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { status: 'question', index: 0, total: 1, remaining_ms: 30000, question } })
      .mockResolvedValueOnce({ data: { status: 'completed', total: 1, result: { score: 1, total: 1, duration_ms: 1250, average_duration_ms: 1300, details: [{ question_id: 11, chosen_option_id: 101, correct_option_id: 101, is_correct: true, duration_ms: 1250 }], questions: [question], is_saved: true } } })
    await mount()
    expect(container.textContent).toContain('Узнайте мелодию')
    expect(container.textContent).toContain('НАЖМИТЕ PLAY ДЛЯ СТАРТА')
    expect(container.querySelector<HTMLInputElement>('input[value="101"]')?.disabled).toBe(true)
    expect(api.post).not.toHaveBeenCalled()
    button('Воспроизвести трек').click()
    await vi.waitFor(() => expect(container.querySelector<HTMLInputElement>('input[value="101"]')?.disabled).toBe(false))
    expect(container.querySelector('button[aria-label="Пропустить"]')).toBeNull()
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/ranked-play/questions')
    container.querySelector<HTMLInputElement>('input[value="101"]')!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Посмотреть результат'))
    expect(container.querySelector('.play-option-selected.play-option-correct')).not.toBeNull()
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
    await vi.waitFor(() => expect(container.textContent).toContain('1,3 с'))
    expect(container.textContent).toContain('Среднее время')
    expect(api.post).toHaveBeenCalledWith('/quizzes/9/ranked-play/questions/11/answer', { option_id: 101 })
    expect(container.textContent).toContain('Результат сохранён')
    expect(container.textContent).toContain('Ваш ответ: Да')
    expect(container.querySelector('a[href="/catalog"]')?.textContent).toBe('К списку квизов')
  })

  it('reports an answer error and lets the player refresh the saved state', async () => {
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { status: 'question', index: 0, total: 1, remaining_ms: 30000, question } })
      .mockRejectedValueOnce(new Error('offline'))
    await mount()
    button('Воспроизвести трек').click()
    await vi.waitFor(() => expect(container.querySelector<HTMLInputElement>('input[value="102"]')?.disabled).toBe(false))
    container.querySelector<HTMLInputElement>('input[value="102"]')!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Не удалось сохранить ответ'))
    vi.mocked(api.get).mockResolvedValueOnce({
      data: { status: 'completed', total: 1, result: { score: 0, total: 1, duration_ms: 2000, details: [], questions: [question], is_saved: true } },
    })
    button('Обновить состояние').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Правильных ответов: 0 из 1'))
  })

  it('keeps the question unstarted when the server rejects Play and allows a retry', async () => {
    vi.mocked(api.post)
      .mockRejectedValueOnce(new Error('offline'))
      .mockResolvedValueOnce({ data: { status: 'question', index: 0, total: 1, remaining_ms: 19000, question } })
    await mount()
    button('Воспроизвести трек').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Не удалось начать вопрос'))
    expect(container.textContent).toContain('НАЖМИТЕ PLAY ДЛЯ СТАРТА')
    expect(container.querySelector<HTMLInputElement>('input[value="101"]')?.disabled).toBe(true)
    button('Воспроизвести трек').click()
    await vi.waitFor(() => expect(container.querySelector<HTMLInputElement>('input[value="101"]')?.disabled).toBe(false))
    expect(api.post).toHaveBeenCalledTimes(2)
  })

  it('continues an already started question without restarting its timer', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({ data: { status: 'question', index: 0, total: 1, remaining_ms: 8000, question } })
    await mount()
    expect(container.textContent).toContain('ВРЕМЯ НА ОТВЕТ')
    expect(container.querySelector<HTMLInputElement>('input[value="101"]')?.disabled).toBe(true)
    button('Воспроизвести трек').click()
    await vi.waitFor(() => expect(container.querySelector<HTMLInputElement>('input[value="101"]')?.disabled).toBe(false))
    expect(api.post).not.toHaveBeenCalled()
  })

  it('shows an empty quiz without starting a timer', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({ data: { status: 'ready', total: 0, question: null } })
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<div />' } }] })
    await router.push('/')
    container = document.createElement('div')
    document.body.appendChild(container)
    const pinia = createPinia()
    setActivePinia(pinia)
    app = createApp(RankedQuizPlay, { quizId: 9, title: 'Музыка' }).use(pinia).use(router)
    app.mount(container)
    await vi.waitFor(() => expect(container.textContent).toContain('В квизе нет вопросов.'))
    expect(api.post).not.toHaveBeenCalled()
  })

  it('uses the same question layout and shows feedback before the next track', async () => {
    const second = { ...question, id: 12, text: 'Следующая мелодия', audio_path: 'quiz-audio/two.wav', position: 1 }
    const answer = { question_id: 11, chosen_option_id: 102, correct_option_id: 101, is_correct: false, duration_ms: 9000 }
    const history = [{ question, answer }]
    vi.mocked(api.get).mockResolvedValueOnce({ data: { status: 'ready', total: 2, question } })
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { status: 'question', index: 0, total: 2, remaining_ms: 11000, question } })
      .mockResolvedValueOnce({ data: { status: 'answered', index: 0, total: 2, question, next_question: second, answer, history } })
      .mockResolvedValueOnce({ data: { status: 'question', index: 1, total: 2, remaining_ms: 30000, question: second, history } })
    await mount()
    button('Воспроизвести трек').click()
    await vi.waitFor(() => expect(container.querySelector<HTMLInputElement>('input[value="102"]')?.disabled).toBe(false))
    expect(container.querySelector('.play-question-meta')?.textContent).toContain('ВОПРОС 1 ИЗ 2')
    const timerWidth = container.querySelector<HTMLElement>('[aria-label="Оставшееся время на ответ"] span')?.style.width
    expect(Number.parseFloat(timerWidth ?? '')).toBeGreaterThan(0)
    expect(Number.parseFloat(timerWidth ?? '')).toBeLessThanOrEqual(55)
    container.querySelector<HTMLInputElement>('input[value="102"]')!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Следующий трек'))
    expect(container.querySelector('.play-option-selected.play-option-incorrect')?.textContent).toContain('Нет')
    expect(container.querySelector('.play-option-correct')?.textContent).toContain('Да')
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', repeat: true }))
    await nextTick()
    expect(container.querySelector('.play-question-meta')?.textContent).toContain('ВОПРОС 1 ИЗ 2')
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
    await vi.waitFor(() => expect(container.textContent).toContain('Следующая мелодия'))
    expect(container.querySelector('.play-question-meta')?.textContent).toContain('ВОПРОС 2 ИЗ 2')
    expect(container.querySelector('[aria-label="Ваши ответы"]')?.textContent).toContain('9,0 с')
    expect(container.querySelector('.segment-incorrect')).not.toBeNull()
    expect(container.textContent).toContain('НАЖМИТЕ PLAY ДЛЯ СТАРТА')
    expect(container.querySelector<HTMLInputElement>('input[value="102"]')?.disabled).toBe(true)
    expect(api.post).toHaveBeenCalledTimes(2)
    button('Воспроизвести трек').click()
    await vi.waitFor(() => expect(api.post).toHaveBeenCalledTimes(3))
  })

  it('restores previous answers from the server when resuming an active question', async () => {
    const second = { ...question, id: 12, position: 1 }
    vi.mocked(api.get).mockResolvedValueOnce({ data: {
      status: 'question', index: 1, total: 2, remaining_ms: 8000, question: second,
      history: [{ question, answer: { question_id: 11, chosen_option_id: 101, correct_option_id: 101, is_correct: true, duration_ms: 4200 } }],
    } })
    await mount()
    expect(container.querySelector('[aria-label="Ваши ответы"]')?.textContent).toContain('4,2 с')
    expect(container.querySelector('.segment-correct')).not.toBeNull()
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
    expect(api.post).not.toHaveBeenCalled()
  })

  it('shows timeout feedback before the final result', async () => {
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { status: 'question', index: 0, total: 1, remaining_ms: 30000, question } })
      .mockResolvedValueOnce({ data: { status: 'completed', total: 1, result: { score: 0, total: 1, duration_ms: 30000, details: [{ question_id: 11, chosen_option_id: null, correct_option_id: 101, is_correct: false, duration_ms: 30000 }], questions: [question], is_saved: true } } })
    await mount()
    button('Воспроизвести трек').click()
    await vi.waitFor(() => expect(container.querySelector<HTMLInputElement>('input[value="102"]')?.disabled).toBe(false))
    container.querySelector<HTMLInputElement>('input[value="102"]')!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('ВРЕМЯ ВЫШЛО'))
    expect(container.querySelector('.play-option-correct')?.textContent).toContain('Да')
    button('Посмотреть результат').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Время вышло — ответ не выбран.'))
  })
})

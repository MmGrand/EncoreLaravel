// @vitest-environment happy-dom
import { createApp, nextTick, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import QuizEditorView from './QuizEditorView.vue'

vi.mock('../lib/api', () => ({
  api: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

vi.mock('../components/AudioEditor.vue', async () => {
  const { defineComponent, h } = await import('vue')
  return {
    default: defineComponent({
      emits: ['uploaded', 'processing'],
      setup(_, { emit }) {
        return () => h('div', [
          h('button', { type: 'button', onClick: () => emit('uploaded', 'audio/upload.wav') }, 'Загрузить аудио'),
          h('button', { type: 'button', onClick: () => emit('processing', true) }, 'Начать загрузку'),
          h('button', { type: 'button', onClick: () => emit('processing', false) }, 'Завершить загрузку'),
        ])
      },
    }),
  }
})

let app: App
let container: HTMLDivElement

async function setValue(element: HTMLInputElement | HTMLTextAreaElement, value: string): Promise<void> {
  element.value = value
  element.dispatchEvent(new Event('input', { bubbles: true }))
  await nextTick()
}

beforeEach(async () => {
  vi.clearAllMocks()
  const pinia = createPinia()
  setActivePinia(pinia)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/quizzes/new', name: 'quiz-create', component: QuizEditorView },
      { path: '/quizzes/:id/edit', name: 'quiz-edit', component: QuizEditorView },
      { path: '/quizzes', name: 'quizzes', component: { template: '<div />' } },
    ],
  })
  await router.push('/quizzes/new')
  await router.isReady()
  container = document.createElement('div')
  document.body.appendChild(container)
  app = createApp(QuizEditorView)
  app.use(pinia)
  app.use(router)
  app.mount(container)
  await nextTick()
})

afterEach(() => {
  app.unmount()
  container.remove()
})

describe('quiz editor', () => {
  it('requires audio and can add a question again after removing the last one', async () => {
    const form = container.querySelector('form')!
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await nextTick()
    expect(container.textContent).toContain('загрузите аудио')
    const remove = Array.from(container.querySelectorAll('button')).find((button) => button.textContent?.includes('Удалить вопрос'))!
    remove.click()
    await nextTick()
    const add = Array.from(container.querySelectorAll('button')).find((button) => button.textContent?.includes('Добавить вопрос'))!
    add.click()
    await nextTick()
    expect(container.textContent).toContain('Вопрос 1')
    expect(api.post).not.toHaveBeenCalled()
  })

  it('submits the complete question and selected answer', async () => {
    const saved = {
      id: 7, title: 'Музыка', description: null,
      questions: [{ id: 8, text: 'Что играет?', audio_path: 'quiz-audio/saved.wav', audio_duration_ms: 100,
        options: [{ id: 1, text: 'Да', is_correct: false }, { id: 2, text: 'Нет', is_correct: true }] }],
    }
    vi.mocked(api.post).mockResolvedValue({ data: { data: saved } })
    await setValue(container.querySelector('input[maxlength="255"]')!, 'Музыка')
    await setValue(container.querySelector('article textarea')!, 'Что играет?')
    await setValue(container.querySelector('input[aria-label="Вариант 1"]')!, 'Да')
    await setValue(container.querySelector('input[aria-label="Вариант 2"]')!, 'Нет')
    container.querySelector<HTMLInputElement>('input[aria-label="Правильный вариант 2"]')!.click()
    Array.from(container.querySelectorAll('button')).find((button) => button.textContent === 'Загрузить аудио')!.click()
    await nextTick()
    container.querySelector('form')!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await vi.waitFor(() => expect(api.post).toHaveBeenCalledWith('/quizzes', {
      title: 'Музыка', description: null,
      questions: [{ text: 'Что играет?', audio_path: 'audio/upload.wav', options: [
        { text: 'Да', is_correct: false }, { text: 'Нет', is_correct: true },
      ] }],
    }))
    await vi.waitFor(() => expect(container.textContent).toContain('Квиз сохранён'))
  })

  it('prevents saving during upload and displays validation errors', async () => {
    vi.mocked(api.post).mockRejectedValue({
      isAxiosError: true,
      response: { status: 422, data: { errors: { 'questions.0.audio_path': ['Аудиофайл не найден.'] } } },
    })
    Array.from(container.querySelectorAll('button')).find((button) => button.textContent === 'Начать загрузку')!.click()
    await nextTick()
    const save = Array.from(container.querySelectorAll('button')).find((button) => button.textContent === 'Сохранить квиз')!
    expect(save.disabled).toBe(true)
    Array.from(container.querySelectorAll('button')).find((button) => button.textContent === 'Завершить загрузку')!.click()
    Array.from(container.querySelectorAll('button')).find((button) => button.textContent === 'Загрузить аудио')!.click()
    await nextTick()
    expect(save.disabled).toBe(false)
    container.querySelector('form')!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await vi.waitFor(() => expect(container.textContent).toContain('Аудиофайл не найден.'))
  })
})

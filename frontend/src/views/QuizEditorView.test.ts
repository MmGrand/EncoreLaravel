// @vitest-environment happy-dom
/// <reference types="node" />
import 'fake-indexeddb/auto'
import { Blob as NodeBlob } from 'node:buffer'
import { createApp, nextTick, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import { newQuestion, readDraft, writeDraft } from '../lib/quizDraft'
import { useAuthStore } from '../stores/auth'
import QuizEditorView from './QuizEditorView.vue'

vi.mock('../lib/api', () => ({
  api: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))
vi.mock('../components/AudioEditor.vue', async () => {
  const { defineComponent, h } = await import('vue')
  return {
    default: defineComponent({
      emits: ['prepared', 'processing', 'dirty'],
      setup(_, { emit }) {
        return () => h('div', [
          h('button', { type: 'button', onClick: () => emit('prepared', new Blob(['wav'], { type: 'audio/wav' })) }, 'Подготовить аудио'),
          h('button', { type: 'button', onClick: () => emit('processing', true) }, 'Начать обработку'),
          h('button', { type: 'button', onClick: () => emit('processing', false) }, 'Завершить обработку'),
          h('button', { type: 'button', onClick: () => emit('dirty', true) }, 'Изменить выделение'),
        ])
      },
    }),
  }
})

let app: App
let container: HTMLDivElement
let router: ReturnType<typeof createRouter>

function button(text: string): HTMLButtonElement {
  const result = Array.from(container.querySelectorAll('button')).find((item) => item.textContent?.trim() === text)
  if (!result) throw new Error(`Кнопка не найдена: ${text}`)
  return result
}

async function chooseAnswerMode(label: string): Promise<void> {
  container.querySelector<HTMLElement>('summary')!.click()
  await nextTick()
  button(label).click()
  await nextTick()
}

async function setValue(element: HTMLInputElement | HTMLTextAreaElement, value: string): Promise<void> {
  element.value = value
  element.dispatchEvent(new Event('input', { bubbles: true }))
  await nextTick()
}

async function mount(path = '/quizzes/new'): Promise<void> {
  const pinia = createPinia()
  setActivePinia(pinia)
  useAuthStore().user = { id: 1, name: 'Тест', email: 'test@example.test' }
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/quizzes/new', name: 'quiz-create', component: QuizEditorView },
      { path: '/quizzes/:id/edit', name: 'quiz-edit', component: QuizEditorView },
      { path: '/quizzes', name: 'quizzes', component: { template: '<div />' } },
    ],
  })
  await router.push(path)
  await router.isReady()
  container = document.createElement('div')
  document.body.appendChild(container)
  app = createApp({ template: '<RouterView />' })
  app.use(pinia)
  app.use(router)
  app.mount(container)
  await vi.waitFor(() => expect(container.querySelector('.panel')).not.toBeNull())
}

beforeEach(async () => {
  vi.clearAllMocks()
  vi.stubGlobal('Blob', NodeBlob)
  await new Promise<void>((resolve, reject) => {
    const request = indexedDB.deleteDatabase('encore-quiz-drafts')
    request.onsuccess = () => resolve()
    request.onerror = () => reject(request.error)
  })
})

afterEach(() => {
  app?.unmount()
  container?.remove()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('quiz editor', () => {
  it('deletes a question only after confirmation', async () => {
    await mount()
    button('Удалить').click()
    await nextTick()
    document.querySelector<HTMLButtonElement>('dialog button')!.click()
    await nextTick()
    expect(container.textContent).toContain('Новый вопрос')
    button('Удалить').click()
    await nextTick()
    document.querySelectorAll<HTMLButtonElement>('dialog button')[1]!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Вопросов пока нет'))
  })

  it('keeps an unconfirmed audio selection when returning is cancelled', async () => {
    await mount()
    button('Редактировать').click()
    await nextTick()
    button('Изменить выделение').click()
    button('К вопросам').click()
    await nextTick()
    document.querySelector<HTMLButtonElement>('dialog button')!.click()
    await nextTick()
    expect(container.textContent).toContain('Настройте вопрос, аудиофрагмент')
    button('К вопросам').click()
    await nextTick()
    document.querySelectorAll<HTMLButtonElement>('dialog button')[1]!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Настройте квиз и добавьте'))
  })

  it('blocks navigation when loss of audio selection is cancelled', async () => {
    await mount()
    button('Редактировать').click()
    await nextTick()
    button('Изменить выделение').click()
    const navigation = router.push('/quizzes')
    await vi.waitFor(() => expect(document.querySelector('dialog')).not.toBeNull())
    document.querySelector<HTMLButtonElement>('dialog button')!.click()
    await navigation
    expect(router.currentRoute.value.path).toBe('/quizzes/new')
    const retry = router.push('/quizzes')
    await vi.waitFor(() => expect(document.querySelector('dialog')).not.toBeNull())
    document.querySelectorAll<HTMLButtonElement>('dialog button')[1]!.click()
    await retry
    expect(router.currentRoute.value.path).toBe('/quizzes')
  })

  it('keeps the browser unload protection for unconfirmed audio', async () => {
    await mount()
    button('Редактировать').click()
    await nextTick()
    button('Изменить выделение').click()
    const event = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(event)
    expect(event.defaultPrevented).toBe(true)
  })

  it('keeps a replacement editor open when discarding its selection is cancelled', async () => {
    vi.mocked(api.get).mockResolvedValue({ data: { data: {
      id: 8, title: 'Квиз', description: null, is_published: false, updated_at: '2026-01-01',
      questions: [{ id: 1, text: 'Вопрос', audio_path: 'quiz-audio/original.wav',
        options: [{ text: 'Да', is_correct: true }, { text: 'Нет', is_correct: false }] }],
    } } })
    await mount('/quizzes/8/edit')
    button('Редактировать').click()
    await nextTick()
    button('Заменить').click()
    await nextTick()
    button('Изменить выделение').click()
    button('Отменить выбор файла').click()
    await nextTick()
    document.querySelector<HTMLButtonElement>('dialog button')!.click()
    await nextTick()
    expect(container.textContent).toContain('Отменить выбор файла')
  })

  it('asks before leaving when a draft cannot be saved', async () => {
    vi.stubGlobal('indexedDB', undefined)
    await mount()
    const navigation = router.push('/quizzes')
    await vi.waitFor(() => expect(document.querySelector('dialog')?.textContent).toContain('Черновик не удалось сохранить'))
    document.querySelector<HTMLButtonElement>('dialog button')!.click()
    await navigation
    expect(router.currentRoute.value.path).toBe('/quizzes/new')
  })

  it('shows an error and focuses an empty title without browser validation', async () => {
    await mount()
    button('Сохранить квиз').click()
    await nextTick()
    expect(container.textContent).toContain('Укажите название квиза')
    expect(document.activeElement).toBe(container.querySelector('input[maxlength="255"]'))
    expect(api.post).not.toHaveBeenCalled()
  })
  it('opens the incomplete question and preserves validation', async () => {
    await mount()
    await setValue(container.querySelector('input[maxlength="255"]')!, 'Музыка')
    button('Сохранить квиз').click()
    await nextTick()
    expect(container.textContent).toContain('Проверьте вопрос 1')
    expect(api.post).not.toHaveBeenCalled()
  })

  it('uploads prepared audio and saves the ordered questions', async () => {
    await mount()
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true }))
    vi.mocked(api.post).mockImplementation(async (url) => {
      if (url === '/audio/upload-url') return { data: { data: { upload_url: 'https://storage.test/audio', object_key: 'audio/new.wav', headers: {} } } }
      return { data: { data: { id: 7, title: 'Музыка', description: null, is_published: false, questions: [] } } }
    })
    await setValue(container.querySelector('input[maxlength="255"]')!, 'Музыка')
    button('Редактировать').click()
    await nextTick()
    await setValue(container.querySelector('article textarea')!, 'Что играет?')
    await setValue(container.querySelector('input[aria-label="Вариант 1"]')!, 'Да')
    await setValue(container.querySelector('input[aria-label="Вариант 2"]')!, 'Нет')
    container.querySelector<HTMLInputElement>('input[aria-label="Правильный вариант 2"]')!.click()
    button('Подготовить аудио').click()
    await nextTick()
    button('К вопросам').click()
    await nextTick()
    button('Сохранить квиз').click()
    await vi.waitFor(() => expect(api.post).toHaveBeenCalledWith('/quizzes', {
      title: 'Музыка', description: null, answer_mode: 'choice',
      questions: [{ text: 'Что играет?', audio_path: 'audio/new.wav', options: [
        { text: 'Да', is_correct: false }, { text: 'Нет', is_correct: true },
      ] }],
    }))
    await vi.waitFor(() => expect(container.textContent).toContain('Квиз сохранён'))
    expect(await readDraft('1:quiz:new')).toBeUndefined()
  })

  it('restores a draft with its prepared audio after remounting', async () => {
    await mount()
    await setValue(container.querySelector('input[maxlength="255"]')!, 'Черновик')
    button('Редактировать').click()
    await nextTick()
    await setValue(container.querySelector('article textarea')!, 'Несохранённый вопрос')
    button('Подготовить аудио').click()
    await vi.waitFor(async () => {
      expect(container.textContent).not.toContain('Не удалось сохранить черновик')
      expect((await readDraft('1:quiz:new'))?.questions[0]?.audio).toBeInstanceOf(Blob)
    })
    app.unmount()
    container.remove()
    await mount()
    expect(container.textContent).toContain('Найден черновик')
    button('Восстановить').click()
    await nextTick()
    expect(container.textContent).toContain('Несохранённый вопрос')
    expect(container.querySelector<HTMLInputElement>('input[maxlength="255"]')?.value).toBe('Черновик')
  })

  it('restores a legacy draft with the choice format', async () => {
    await writeDraft('1:quiz:new', {
      version: 1, title: 'Старый черновик', description: '', serverUpdatedAt: null, questions: [newQuestion()],
    })
    await mount()
    button('Восстановить').click()
    await nextTick()
    expect(container.querySelector('summary')?.textContent).toContain('Выбор варианта')
    button('Редактировать').click()
    await nextTick()
    expect(container.querySelector('input[aria-label="Вариант 1"]')).not.toBeNull()
  })

  it('keeps answers while switching formats and restores the text question from the draft', async () => {
    await mount()
    button('Редактировать').click()
    await nextTick()
    await setValue(container.querySelector('input[aria-label="Вариант 1"]')!, 'Первый вариант')
    await setValue(container.querySelector('article > label textarea')!, 'Угадайте исполнителя')
    button('Подготовить аудио').click()
    await nextTick()
    button('К вопросам').click()
    await nextTick()
    await chooseAnswerMode('Ввод исполнителя')
    button('Редактировать').click()
    await nextTick()
    const [artist, song] = container.querySelectorAll<HTMLInputElement>('article fieldset input')
    await setValue(artist!, 'Depeche Mode')
    await setValue(song!, 'Enjoy the Silence')
    const [alternatives, excluded] = container.querySelectorAll<HTMLTextAreaElement>('article details textarea')
    await setValue(alternatives!, 'Депеш Мод; DM; ')
    await setValue(excluded!, 'Депеш Модд')
    button('К вопросам').click()
    await nextTick()
    await chooseAnswerMode('Выбор варианта')
    button('Редактировать').click()
    await nextTick()
    expect(container.querySelector<HTMLInputElement>('input[aria-label="Вариант 1"]')?.value).toBe('Первый вариант')
    button('К вопросам').click()
    await nextTick()
    await chooseAnswerMode('Ввод исполнителя')
    await vi.waitFor(async () => {
      const draft = await readDraft('1:quiz:new')
      expect(draft?.answerMode).toBe('text')
      expect(draft?.questions[0]?.audio).toBeInstanceOf(Blob)
      expect(draft?.questions[0]?.question.text_answer).toEqual({
        artist: 'Depeche Mode', song_title: 'Enjoy the Silence',
        alternatives: ['Депеш Мод', 'DM'], excluded: ['Депеш Модд'],
      })
    })
    app.unmount()
    container.remove()
    await mount()
    button('Восстановить').click()
    await nextTick()
    expect(container.querySelector('summary')?.textContent).toContain('Ввод исполнителя')
    button('Редактировать').click()
    await nextTick()
    expect(container.querySelector('article fieldset input')).toHaveProperty('value', 'Depeche Mode')
    expect(container.querySelector('article details textarea')).toHaveProperty('value', 'Депеш Мод; DM')
    expect(container.querySelector('input[aria-label="Вариант 1"]')).toBeNull()
    expect(container.textContent).toContain('Новый фрагмент будет сохранён')
  })

  it('shows the saved answer format and lock status without a dropdown when questions are locked', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({ data: { data: {
      id: 8, title: 'Квиз', description: null, is_published: true, questions_locked: true,
      answer_mode: 'text', questions: [],
    } } })
    await mount('/quizzes/8/edit')
    const format = container.querySelector('[role="group"][aria-disabled="true"]')
    expect(format?.textContent).toContain('Ввод исполнителя')
    expect(format?.textContent).toContain('Заблокировано')
    expect(container.querySelector('summary')).toBeNull()
  })

  it('moves questions with the keyboard on the drag handle', async () => {
    await mount()
    button('Редактировать').click()
    await nextTick()
    await setValue(container.querySelector('article textarea')!, 'Первый')
    button('К вопросам').click()
    await nextTick()
    button('Добавить вопрос').click()
    await nextTick()
    await setValue(container.querySelector('article textarea')!, 'Второй')
    button('К вопросам').click()
    await nextTick()
    const handle = container.querySelectorAll<HTMLButtonElement>('.question-drag-handle')[1]!
    handle.focus()
    handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', bubbles: true }))
    await nextTick()
    expect(Array.from(container.querySelectorAll('.question-summary')).map((item) => item.textContent)).toEqual([
      expect.stringContaining('Второй'), expect.stringContaining('Первый'),
    ])
    expect(document.activeElement).toBe(handle)
    expect(container.querySelector('.question-row select')).toBeNull()
  })

  it('preserves the original saved audio when a replacement is cancelled', async () => {
    vi.mocked(api.get).mockResolvedValue({ data: { data: {
      id: 8, title: 'Квиз', description: null, is_published: false, updated_at: '2026-01-01',
      questions: [{ id: 1, text: 'Вопрос', audio_path: 'quiz-audio/original.wav',
        options: [{ text: 'Да', is_correct: true }, { text: 'Нет', is_correct: false }] }],
    } } })
    await mount('/quizzes/8/edit')
    button('Редактировать').click()
    await nextTick()
    button('Заменить').click()
    await nextTick()
    button('Подготовить аудио').click()
    await nextTick()
    expect(container.textContent).toContain('Новый фрагмент будет сохранён')
    button('Отменить замену').click()
    await nextTick()
    expect(container.textContent).toContain('Сохранённый фрагмент')
    button('К вопросам').click()
    await nextTick()
    await vi.waitFor(async () => expect((await readDraft('1:quiz:8'))?.questions[0]?.question.audio_path).toBe('quiz-audio/original.wav'))
    expect((await readDraft('1:quiz:8'))?.questions[0]?.audio).toBeNull()
  })

  it('reports an unavailable draft store instead of claiming persistence', async () => {
    vi.stubGlobal('indexedDB', undefined)
    await mount()
    expect(container.textContent).toContain('Восстановление изменений не гарантировано')
  })

  it('keeps the prepared audio in the draft when upload fails', async () => {
    await mount()
    vi.mocked(api.post).mockRejectedValue(new Error('offline'))
    await setValue(container.querySelector('input[maxlength="255"]')!, 'Музыка')
    button('Редактировать').click()
    await nextTick()
    await setValue(container.querySelector('article textarea')!, 'Вопрос')
    await setValue(container.querySelector('input[aria-label="Вариант 1"]')!, 'Да')
    await setValue(container.querySelector('input[aria-label="Вариант 2"]')!, 'Нет')
    button('Подготовить аудио').click()
    await nextTick()
    button('К вопросам').click()
    await nextTick()
    button('Сохранить квиз').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Не удалось загрузить аудио вопроса 1'))
    expect((await readDraft('1:quiz:new'))?.questions[0]?.audio).toBeInstanceOf(Blob)
  })

  it('warns when a restored draft was based on an older server version', async () => {
    vi.mocked(api.get).mockResolvedValue({ data: { data: {
      id: 8, title: 'На сервере', description: null, is_published: false, updated_at: 'new-version', questions: [],
    } } })
    await writeDraft('1:quiz:8', {
      version: 1, title: 'Черновик', description: '', serverUpdatedAt: 'old-version', questions: [newQuestion()],
    })
    await mount('/quizzes/8/edit')
    expect(container.textContent).toContain('Квиз на сервере изменился')
  })
})

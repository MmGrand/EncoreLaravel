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
  const { defineComponent, h, onMounted, ref } = await import('vue')
  const tags = new Map([
    ['Artist - Track.wav', { artist: 'Tagged artist', title: 'Tagged song' }],
    ['first.wav', { artist: 'Other artist', title: 'Song from tags' }],
    ['second.wav', { artist: 'Artist without a title' }],
  ])
  return {
    default: defineComponent({
      props: { initialFile: File },
      emits: ['prepared', 'fileSelected', 'tagsRead', 'processing', 'dirty'],
      setup(props, { emit }) {
        const selectedName = ref(props.initialFile?.name)
        function selectFile(file: File): void {
          selectedName.value = file.name
          emit('fileSelected', file.name)
          emit('tagsRead', tags.get(file.name) ?? null)
        }
        onMounted(() => {
          if (props.initialFile) selectFile(props.initialFile)
        })
        return () => h('div', { 'data-audio-editor': '', 'data-source': props.initialFile?.name }, [
          h('input', { type: 'file', onChange: (event: Event) => {
            if (!(event.target instanceof HTMLInputElement)) return
            const file = event.target.files?.[0]
            if (file) selectFile(file)
          } }),
          selectedName.value === 'damaged.wav'
            ? h('p', { role: 'alert' }, 'Не удалось определить длительность аудиофайла.')
            : h('button', { type: 'button', onClick: () => emit('prepared', new Blob(['wav'], { type: 'audio/wav' })) }, 'Подготовить аудио'),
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

async function selectAudio(input: HTMLInputElement, ...names: string[]): Promise<void> {
  const files = new DataTransfer()
  for (const name of names) files.items.add(new File(['audio'], name, { type: 'audio/wav' }))
  input.files = files.files
  input.dispatchEvent(new Event('change', { bubbles: true }))
  await nextTick()
}

function importAudio(name: string): Promise<void> {
  return selectAudio(container.querySelector<HTMLInputElement>('input[type="file"]')!, name)
}

function questionRow(index: number): HTMLElement {
  return container.querySelectorAll<HTMLElement>('.question-row')[index]!
}

function displayedSourceName(): string | null | undefined {
  return container.querySelector('article dl dd')?.textContent
}

async function openQuestion(index: number): Promise<void> {
  questionRow(index).querySelectorAll('button')[1]!.click()
  await nextTick()
}

async function mount(path = '/quizzes/new'): Promise<void> {
  const pinia = createPinia()
  setActivePinia(pinia)
  useAuthStore().user = { id: 1, name: 'Тест', email: 'test@example.test' }
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/quizzes/new', name: 'quiz-friends', component: QuizEditorView },
      { path: '/quizzes/create', name: 'quiz-create', component: { template: '<div />' } },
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
  it.each([6, 7, 10])('uses seven questions for a daily draft containing %i questions', async (count) => {
    vi.mocked(api.get).mockResolvedValueOnce({ data: { data: {
      id: 8, title: 'Квиз дня', description: null, is_published: false, updated_at: '2026-01-01',
      reserved_date: '2027-01-03', reserved_until: '2027-01-02T21:00:00Z',
      questions: Array.from({ length: count }, (_, index) => ({
        id: index + 1, text: 'Вопрос', audio_path: `quiz-audio/${index}.wav`,
        options: [{ text: 'Да', is_correct: true }, { text: 'Нет', is_correct: false }],
      })),
    } } })
    await mount('/quizzes/8/edit')
    await vi.waitFor(() => expect(container.textContent).toContain(`Вопросы: ${count} / 7`))
    expect(button('Запланировать на 2027-01-03').disabled).toBe(count !== 7)
    expect(container.querySelector('input[type="file"]') !== null).toBe(count < 7)
  })

  it('adds a Deezer preview to a text question and restores its metadata in the draft', async () => {
    await mount()
    useAuthStore().user!.deezer_enabled = true
    await chooseAnswerMode('Ввод исполнителя')
    button('Найти в Deezer').click()
    await nextTick()
    const track = { id: 7, artist: 'Группа', artists: ['Группа', 'Соисполнитель'], title: 'Песня' }
    vi.mocked(api.get)
      .mockResolvedValueOnce({ data: { data: [{ ...track, title: 'Песня из поиска', cover: 'https://e-cdn.dzcdn.net/cover', duration: 185 }] } })
      .mockResolvedValueOnce({ data: { ...track, playback_url: 'https://cdn.dzcdn.net/preview' } })
    const searchInput = container.querySelector<HTMLInputElement>('input[type=search]')!
    await setValue(searchInput, 'Группа')
    container.querySelector<HTMLButtonElement>('[aria-label="Очистить поиск"]')!.click()
    await nextTick()
    expect(searchInput.value).toBe('')
    expect(document.activeElement).toBe(searchInput)
    expect(button('Найти запись').disabled).toBe(true)
    await setValue(searchInput, 'Группа')
    button('Найти запись').click()
    await vi.waitFor(() => expect(container.textContent).toContain('3:05'))
    expect(container.querySelector('img')?.getAttribute('src')).toBe('https://e-cdn.dzcdn.net/cover')
    expect(container.querySelector('audio')).toBeNull()
    expect(api.get).toHaveBeenCalledTimes(1)
    Array.from(container.querySelectorAll('button')).find(item => item.textContent?.includes('Песня из поиска'))!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Группа — Песня'))
    expect(api.get).toHaveBeenLastCalledWith('/deezer/tracks/7/preview')
    expect(container.querySelector('[data-audio-editor]')).toBeNull()
    expect(container.querySelector('article textarea')).toHaveProperty('value', '')
    button('К вопросам').click()
    await nextTick()
    expect(container.querySelectorAll('.question-row')).toHaveLength(1)
    await vi.waitFor(async () => {
      const draft = await readDraft('1:quiz:new')
      expect(draft?.questions[0]?.question.deezer_track).toEqual(track)
      expect(draft?.questions[0]?.question.text_answer).toMatchObject({ artist: 'Группа', song_title: 'Песня' })
    })
  })

  it('leaves the prompt and choices blank after selecting a track from Deezer', async () => {
    await mount()
    useAuthStore().user!.deezer_enabled = true
    await nextTick()
    const first = { id: 7, artist: 'Группа', title: 'Песня' }
    vi.mocked(api.get)
      .mockResolvedValueOnce({ data: { data: [
        { ...first, cover: null, duration: 185 },
        { id: 8, artist: 'Другая группа', title: 'Другая песня', cover: null, duration: 200 },
      ] } })
      .mockResolvedValueOnce({ data: { ...first, playback_url: 'https://cdn.dzcdn.net/preview' } })
    button('Найти в Deezer').click()
    await nextTick()
    await setValue(container.querySelector<HTMLInputElement>('input[type=search]')!, 'Группа')
    button('Найти запись').click()
    const list = () => container.querySelector('[aria-label="Результаты поиска Deezer"]')
    await vi.waitFor(() => expect(list()?.querySelectorAll('li')).toHaveLength(2))
    list()?.querySelector('button')?.click()
    await vi.waitFor(() => expect(container.querySelector('article')?.textContent).toContain('Группа — Песня'))
    expect(container.querySelector('article textarea')).toHaveProperty('value', '')
    const options = Array.from(container.querySelectorAll<HTMLInputElement>('input[aria-label^="Вариант "]'))
    expect(options.map(option => option.value)).toEqual(['', ''])
  })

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
    expect(container.querySelector('h1')?.textContent).toBe('Вопрос 1')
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

  it('opens one local file in the question editor and lets the author replace a damaged file', async () => {
    await mount()
    const fileInput = container.querySelector<HTMLInputElement>('input[type="file"]')!
    expect(fileInput.multiple).toBe(false)
    expect(fileInput.labels?.[0]?.textContent?.trim()).toBe('Аудиофайл с компьютера')
    await importAudio('damaged.wav')
    expect(container.querySelector('article [role="alert"]')?.textContent).toContain('Не удалось определить длительность')
    await selectAudio(container.querySelector('article input[type="file"]')!, 'good.wav')
    button('Подготовить аудио').click()
    await nextTick()
    expect(displayedSourceName()).toBe('good.wav')
    button('К вопросам').click()
    await nextTick()
    expect(container.querySelectorAll('.question-row')).toHaveLength(1)
    expect(questionRow(0).textContent).toContain('Фрагмент подтверждён')
  })

  it('appends a local question without losing an edited text question', async () => {
    await mount()
    await chooseAnswerMode('Ввод исполнителя')
    await openQuestion(0)
    await setValue(container.querySelector('article textarea')!, 'Существующий вопрос')
    button('К вопросам').click()
    await nextTick()
    await importAudio('first.wav')
    expect(displayedSourceName()).toBe('first.wav')
    button('Подставить из тегов').click()
    await nextTick()
    const [artist, title] = container.querySelectorAll<HTMLInputElement>('article fieldset input')
    expect(artist?.value).toBe('Other artist')
    expect(title?.value).toBe('Song from tags')
    button('К вопросам').click()
    await nextTick()
    expect(container.querySelectorAll('.question-row')).toHaveLength(2)
    expect(questionRow(0).textContent).toContain('Существующий вопрос')
  })

  it('warns about pending sources and only restores names, answers and prepared audio', async () => {
    await mount()
    await importAudio('ready.wav')
    await setValue(container.querySelector('input[aria-label="Вариант 1"]')!, 'Исполнитель')
    button('Подготовить аудио').click()
    await nextTick()
    button('К вопросам').click()
    await nextTick()
    await vi.waitFor(async () => expect((await readDraft('1:quiz:new'))?.questions[0]?.audio).toBeInstanceOf(Blob))

    await importAudio('pending.wav')
    button('К вопросам').click()
    await nextTick()

    const unload = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(unload)
    expect(unload.defaultPrevented).toBe(true)
    const navigation = router.push('/quizzes')
    await vi.waitFor(() => expect(document.querySelector('dialog')?.textContent).toContain('придётся выбрать повторно'))
    document.querySelector<HTMLButtonElement>('dialog button')!.click()
    await navigation
    await openQuestion(1)
    expect(container.querySelector('[data-source="pending.wav"]')).not.toBeNull()
    await vi.waitFor(async () => expect((await readDraft('1:quiz:new'))?.questions).toHaveLength(2))

    app.unmount()
    container.remove()
    await mount()
    button('Восстановить').click()
    await nextTick()
    expect(questionRow(0).textContent).toContain('Фрагмент подтверждён')
    expect(questionRow(1).textContent).toContain('Выберите файл повторно')
    await openQuestion(1)
    expect(container.querySelector('[data-audio-editor]')?.hasAttribute('data-source')).toBe(false)
    button('К вопросам').click()
    await nextTick()
    await openQuestion(0)
    expect(container.querySelector('input[aria-label="Вариант 1"]')).toHaveProperty('value', 'Исполнитель')
    expect(displayedSourceName()).toBe('ready.wav')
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

  it('shows the manually selected filename before and after preparation and restores it from the draft', async () => {
    await mount()
    await setValue(container.querySelector('input[maxlength="255"]')!, 'Черновик')
    button('Редактировать').click()
    await nextTick()
    await setValue(container.querySelector('article textarea')!, 'Несохранённый вопрос')
    await selectAudio(container.querySelector('article input[type="file"]')!, 'Artist - Track.wav')
    expect(displayedSourceName()).toBe('Artist - Track.wav')
    expect(container.querySelector('article')?.textContent).toContain('Tagged artist')
    expect(container.querySelector('article')?.textContent).toContain('Tagged song')
    expect(container.querySelector('article')?.textContent).not.toContain('Подставить из тегов')
    button('Подготовить аудио').click()
    await nextTick()
    expect(displayedSourceName()).toBe('Artist - Track.wav')
    button('Заменить').click()
    await nextTick()
    await selectAudio(container.querySelector('article input[type="file"]')!, 'Unused replacement.wav')
    expect(displayedSourceName()).toBe('Unused replacement.wav')
    expect(container.querySelector('article')?.textContent).not.toContain('Tagged artist')
    button('Отменить выбор файла').click()
    await nextTick()
    expect(displayedSourceName()).toBe('Artist - Track.wav')
    expect(container.querySelector('article')?.textContent).toContain('Tagged artist')
    await vi.waitFor(async () => {
      expect(container.textContent).not.toContain('Не удалось сохранить черновик')
      const saved = (await readDraft('1:quiz:new'))?.questions[0]
      expect(saved?.audio).toBeInstanceOf(Blob)
      expect(saved?.sourceName).toBe('Artist - Track.wav')
      expect(saved?.sourceTags).toEqual({ artist: 'Tagged artist', title: 'Tagged song' })
    })
    app.unmount()
    container.remove()
    await mount()
    expect(container.textContent).toContain('Найден черновик')
    button('Восстановить').click()
    await nextTick()
    expect(container.textContent).toContain('Несохранённый вопрос')
    expect(container.querySelector<HTMLInputElement>('input[maxlength="255"]')?.value).toBe('Черновик')
    await openQuestion(0)
    expect(displayedSourceName()).toBe('Artist - Track.wav')
    expect(container.querySelector('article')?.textContent).toContain('Tagged song')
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
    expect(container.querySelector('input[type="file"]')).toBeNull()
  })

  it('moves questions with the keyboard on the drag handle', async () => {
    await mount()
    button('Редактировать').click()
    await nextTick()
    await setValue(container.querySelector('article textarea')!, 'Первый')
    button('К вопросам').click()
    await nextTick()
    await importAudio('second.wav')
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
    await selectAudio(container.querySelector('article input[type="file"]')!, 'replacement.wav')
    button('Подготовить аудио').click()
    await nextTick()
    expect(container.textContent).toContain('Новый фрагмент будет сохранён')
    expect(displayedSourceName()).toBe('replacement.wav')
    button('Отменить замену').click()
    await nextTick()
    expect(container.querySelector('.audio-player')).not.toBeNull()
    expect(container.textContent).not.toContain('Новый фрагмент будет сохранён вместе с квизом.')
    expect(container.querySelector('article')?.textContent).not.toContain('replacement.wav')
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

  it('keeps the prepared audio and can save it after an upload error', async () => {
    await mount()
    vi.mocked(api.post).mockRejectedValueOnce(new Error('offline'))
    await setValue(container.querySelector('input[maxlength="255"]')!, 'Музыка')
    await importAudio('first.wav')
    expect(container.querySelector('article textarea')).toHaveProperty('value', '')
    await setValue(container.querySelector('article textarea')!, 'Назовите исполнителя')
    await setValue(container.querySelector('input[aria-label="Вариант 1"]')!, 'Да')
    await setValue(container.querySelector('input[aria-label="Вариант 2"]')!, 'Нет')
    button('Подготовить аудио').click()
    await nextTick()
    button('К вопросам').click()
    await nextTick()
    button('Сохранить квиз').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Не удалось загрузить аудио вопроса 1'))
    expect((await readDraft('1:quiz:new'))?.questions[0]?.audio).toBeInstanceOf(Blob)
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true }))
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { data: { upload_url: 'https://storage.test/audio', object_key: 'audio/new.wav', headers: {} } } })
      .mockResolvedValueOnce({ data: { data: { id: 7, title: 'Музыка', description: null, is_published: false, questions: [] } } })
    button('К вопросам').click()
    await nextTick()
    button('Сохранить квиз').click()
    await vi.waitFor(() => expect(container.textContent).toContain('Квиз сохранён'))
    expect(api.post).toHaveBeenLastCalledWith('/quizzes', {
      title: 'Музыка', description: null, answer_mode: 'choice',
      questions: [{ text: 'Назовите исполнителя', audio_path: 'audio/new.wav', options: [
        { text: 'Да', is_correct: true }, { text: 'Нет', is_correct: false },
      ] }],
    })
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

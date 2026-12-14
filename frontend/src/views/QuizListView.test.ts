// @vitest-environment happy-dom
import { createApp, nextTick } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useQuizStore } from '../stores/quiz'
import QuizAttemptsView from './QuizAttemptsView.vue'
import QuizListView from './QuizListView.vue'

afterEach(() => vi.useRealTimers())

describe('community quiz submission', () => {
  it('shows the request failure and lets the author retry until the submission is pending', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useQuizStore()
    vi.spyOn(store, 'loadList').mockResolvedValue({
      data: [{ id: 8, title: 'Квиз автора', description: null, is_published: false }],
      meta: { current_page: 1, last_page: 1, total: 1 },
    })
    const submit = vi.spyOn(store, 'submitForDaily').mockRejectedValueOnce(new Error('Offline'))
      .mockResolvedValue({ status: 'pending', date: null })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: QuizListView },
        { path: '/new', name: 'quiz-create', component: { template: '<div />' } },
        { path: '/:id/play', name: 'quiz-play', component: { template: '<div />' } },
        { path: '/:id/attempts', name: 'quiz-attempts', component: { template: '<div />' } },
        { path: '/:id/edit', name: 'quiz-edit', component: { template: '<div />' } },
        { path: '/:id/leaderboard', name: 'quiz-leaderboard', component: { template: '<div />' } },
      ],
    })
    await router.push('/')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)
    await vi.waitFor(() => expect(container.querySelector('details')).not.toBeNull())
    const submitButton = () => Array.from(container.querySelectorAll<HTMLButtonElement>('details button'))
      .find(button => button.textContent?.trim() === 'Предложить для квиза дня')

    container.querySelector<HTMLElement>('summary')!.click()
    submitButton()!.click()
    await vi.waitFor(() => expect(container.querySelector('[role="alert"]')?.textContent).toContain('Не удалось отправить заявку'))
    container.querySelector<HTMLElement>('summary')!.click()
    submitButton()!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Заявка на квиз дня на рассмотрении.'))
    expect(submit).toHaveBeenCalledWith(8)
    expect(submitButton()).toBeUndefined()
    app.unmount()
    container.remove()
  })
})

describe('quiz deletion', () => {
  it('deletes only after confirmation', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useQuizStore()
    store.quizzes = [{ id: 7, title: 'Квиз', description: null, is_published: false }]
    vi.spyOn(store, 'loadList').mockResolvedValue({
      data: store.quizzes,
      meta: { current_page: 1, last_page: 1, total: 1 },
    })
    const remove = vi.spyOn(store, 'remove').mockResolvedValue()
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: QuizListView },
        { path: '/new', name: 'quiz-create', component: { template: '<div />' } },
        { path: '/:id/play', name: 'quiz-play', component: { template: '<div />' } },
        { path: '/:id/attempts', name: 'quiz-attempts', component: { template: '<div />' } },
        { path: '/:id/edit', name: 'quiz-edit', component: { template: '<div />' } },
        { path: '/:id/leaderboard', name: 'quiz-leaderboard', component: { template: '<div />' } },
      ],
    })
    await router.push('/')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)
    await vi.waitFor(() => expect(container.querySelector('.quiz-card details')).not.toBeNull())
    const actions = container.querySelector<HTMLDetailsElement>('.quiz-card details')!
    const trigger = actions.querySelector<HTMLElement>('summary')!
    expect(actions.open).toBe(false)
    expect(container.querySelector('.quiz-card-actions > a')?.textContent).toBe('Пройти')
    trigger.click()
    expect(actions.open).toBe(true)
    expect(Array.from(container.querySelectorAll('a')).find(link => link.textContent?.trim() === 'Турнирная таблица')?.getAttribute('href')).toBe('/7/leaderboard')
    const deleteButton = Array.from(actions.querySelectorAll('button')).find(button => button.textContent === 'Удалить')!
    deleteButton.click()
    await nextTick()
    expect(actions.open).toBe(false)
    document.querySelector<HTMLButtonElement>('dialog button')!.click()
    await nextTick()
    expect(remove).not.toHaveBeenCalled()
    expect(document.activeElement).toBe(trigger)
    trigger.click()
    deleteButton.click()
    await nextTick()
    document.querySelectorAll<HTMLButtonElement>('dialog button')[1]!.click()
    await vi.waitFor(() => expect(remove).toHaveBeenCalledWith(7))
    app.unmount()
    container.remove()
  })
})

describe('quiz publication', () => {
  it.each(['ranked', 'guest'] as const)('publishes a %s quiz and copies the corresponding share URL', async (mode) => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useQuizStore()
    const quiz = { id: 7, title: 'Квиз', description: null, is_published: false, publication_mode: null }
    vi.spyOn(store, 'loadList').mockResolvedValue({
      data: [quiz],
      meta: { current_page: 1, last_page: 1, total: 1 },
    })
    const publish = vi.spyOn(store, 'setPublication').mockResolvedValue({ ...quiz, is_published: true, publication_mode: mode })
    const writeText = vi.fn().mockResolvedValue(undefined)
    const clipboard = Object.getOwnPropertyDescriptor(navigator, 'clipboard')
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText } })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', name: 'home', component: { template: '<div />' } },
        { path: '/quizzes', name: 'quizzes', component: QuizListView },
        { path: '/quizzes/:id/play', name: 'quiz-play', component: { template: '<div />' } },
        { path: '/quizzes/:id/guest', name: 'quiz-guest-play', component: { template: '<div />' } },
        { path: '/quizzes/:id/attempts', name: 'quiz-attempts', component: { template: '<div />' } },
        { path: '/quizzes/:id/edit', name: 'quiz-edit', component: { template: '<div />' } },
        { path: '/quizzes/:id/leaderboard', name: 'quiz-leaderboard', component: { template: '<div />' } },
        { path: '/quizzes/new', name: 'quiz-create', component: { template: '<div />' } },
      ],
    })
    await router.push('/quizzes')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)

    await vi.waitFor(() => expect(container.querySelector('.quiz-card details')).not.toBeNull())
    const actions = container.querySelector<HTMLDetailsElement>('.quiz-card details')!
    const trigger = actions.querySelector<HTMLElement>('summary')!
    trigger.click()
    Array.from(actions.querySelectorAll('button')).find((button) => button.textContent?.trim() === 'Опубликовать')!.click()
    const modeTrigger = await vi.waitFor(() => {
      const summary = container.querySelector<HTMLElement>('#publication-mode-7 summary')
      expect(summary).not.toBeNull()
      return summary!
    })
    expect(modeTrigger.getAttribute('aria-label')).toBe('Режим публикации Рейтинговый')
    if (mode === 'guest') {
      modeTrigger.click()
      const guestOption = Array.from(container.querySelectorAll<HTMLButtonElement>('#publication-mode-7 button'))
        .find(button => button.textContent?.trim() === 'Гостевой')!
      guestOption.click()
      await vi.waitFor(() => expect(modeTrigger.getAttribute('aria-label')).toBe('Режим публикации Гостевой'))
      expect(document.activeElement).toBe(modeTrigger)
    }
    vi.useFakeTimers()
    container.querySelector('form')!.dispatchEvent(new Event('submit', { cancelable: true }))
    await vi.advanceTimersByTimeAsync(0)
    expect(publish).toHaveBeenCalledWith(7, true, mode)
    expect(container.textContent).toContain('Квиз опубликован.')
    expect(actions.open).toBe(false)
    trigger.click()
    Array.from(actions.querySelectorAll('button')).find((button) => button.textContent?.trim() === 'Скопировать ссылку')!.click()
    await vi.advanceTimersByTimeAsync(0)
    expect(container.textContent).toContain('Ссылка скопирована.')
    expect(writeText).toHaveBeenCalledWith(expect.stringContaining(mode === 'guest' ? '/quizzes/7/guest' : '/quizzes/7/play'))
    expect(Boolean(actions.querySelector('a[href$="/leaderboard"]'))).toBe(mode === 'ranked')

    function copyLink(): void {
      trigger.click()
      Array.from(actions.querySelectorAll('button')).find(button => button.textContent?.trim() === 'Скопировать ссылку')!.click()
    }

    await vi.advanceTimersByTimeAsync(4000)
    copyLink()
    await vi.advanceTimersByTimeAsync(4999)
    expect(container.querySelector('[role="status"]')?.textContent).toBe('Ссылка скопирована.')
    await vi.advanceTimersByTimeAsync(1)
    expect(container.querySelector('[role="status"]')).toBeNull()

    writeText.mockRejectedValueOnce(new Error('clipboard unavailable'))
    copyLink()
    await vi.advanceTimersByTimeAsync(6000)
    expect(container.querySelector('[role="alert"]')?.textContent).toBe('Не удалось скопировать ссылку.')

    app.unmount()
    container.remove()
    if (clipboard) Object.defineProperty(navigator, 'clipboard', clipboard)
    else Reflect.deleteProperty(navigator, 'clipboard')
  })
})

describe('quiz search and pagination', () => {
  it('selects a sort order and closes the menu on Escape or an outside click', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const load = vi.spyOn(useQuizStore(), 'loadList').mockResolvedValue({
      data: [], meta: { current_page: 1, last_page: 2, total: 11 },
    })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', name: 'home', component: { template: '<div />' } },
        { path: '/quizzes', name: 'quizzes', component: QuizListView },
        { path: '/new', name: 'quiz-create', component: { template: '<div />' } },
      ],
    })
    await router.push('/quizzes?search=музыка&page=2')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)
    const details = container.querySelector<HTMLDetailsElement>('details')!
    const trigger = details.querySelector<HTMLElement>('summary')!
    trigger.click()
    expect(details.open).toBe(true)
    const options = details.querySelectorAll<HTMLButtonElement>('button[aria-pressed]')
    expect(options[0]?.getAttribute('aria-pressed')).toBe('true')
    options[1]?.click()
    await vi.waitFor(() => expect(load).toHaveBeenLastCalledWith('музыка', 'oldest', 1))
    expect(router.currentRoute.value.query).toMatchObject({ search: 'музыка', sort: 'oldest', page: '1' })
    expect(details.open).toBe(false)
    expect(document.activeElement).toBe(trigger)
    expect(options[1]?.getAttribute('aria-pressed')).toBe('true')

    trigger.click()
    trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    expect(details.open).toBe(false)
    expect(document.activeElement).toBe(trigger)
    trigger.click()
    document.body.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }))
    expect(details.open).toBe(false)
    app.unmount()
    container.remove()
  })

  it('updates the address, resets the page and ignores an older response', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useQuizStore()
    let resolveOld!: (value: Awaited<ReturnType<typeof store.loadList>>) => void
    const old = new Promise<Awaited<ReturnType<typeof store.loadList>>>((resolve) => { resolveOld = resolve })
    const load = vi.spyOn(store, 'loadList')
      .mockReturnValueOnce(old)
      .mockResolvedValueOnce({
        data: [{ id: 2, title: 'Музыка', description: null, is_published: false }],
        meta: { current_page: 1, last_page: 2, total: 11 },
      })
      .mockResolvedValueOnce({
        data: [{ id: 3, title: 'Музыка 2', description: null, is_published: false }],
        meta: { current_page: 2, last_page: 2, total: 11 },
      })
      .mockResolvedValueOnce({
        data: [{ id: 3, title: 'Музыка 2', description: null, is_published: false }],
        meta: { current_page: 2, last_page: 2, total: 11 },
      })
    vi.spyOn(store, 'loadAttempts').mockResolvedValue({
      data: [], meta: { quiz_title: 'Музыка 2', current_page: 1, last_page: 1, total: 0 },
    })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', name: 'home', component: { template: '<div />' } },
        { path: '/quizzes', name: 'quizzes', component: QuizListView },
        { path: '/new', name: 'quiz-create', component: { template: '<div />' } },
        { path: '/:id/play', name: 'quiz-play', component: { template: '<div />' } },
        { path: '/:id/attempts', name: 'quiz-attempts', component: QuizAttemptsView },
        { path: '/:id/edit', name: 'quiz-edit', component: { template: '<div />' } },
        { path: '/:id/leaderboard', name: 'quiz-leaderboard', component: { template: '<div />' } },
      ],
    })
    await router.push('/quizzes?page=2')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)
    const input = container.querySelector<HTMLInputElement>('input[type="search"]')!
    input.value = 'Музыка'
    input.dispatchEvent(new Event('input'))
    await vi.waitFor(() => expect(container.textContent).toContain('Музыка'))
    expect(load).toHaveBeenLastCalledWith('Музыка', 'newest', 1)
    expect(router.currentRoute.value.query).toMatchObject({ search: 'Музыка', page: '1' })

    resolveOld({ data: [{ id: 1, title: 'Устаревший', description: null, is_published: false }], meta: { current_page: 2, last_page: 2, total: 11 } })
    await nextTick()
    expect(container.textContent).not.toContain('Устаревший')
    Array.from(container.querySelectorAll('button')).find((button) => button.textContent?.includes('Далее'))!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Музыка 2'))
    expect(router.currentRoute.value.query.page).toBe('2')
    Array.from(container.querySelectorAll('a')).find((link) => link.textContent === 'История')!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Результаты сохраняются на момент прохождения.'))
    Array.from(container.querySelectorAll('a')).find((link) => link.textContent?.trim() === 'Мои квизы')!.click()
    await vi.waitFor(() => expect(load).toHaveBeenLastCalledWith('Музыка', 'newest', 2))
    expect(router.currentRoute.value.query).toMatchObject({ search: 'Музыка', page: '2' })
    app.unmount()
    container.remove()
  })

  it('returns to the previous page after deleting its last quiz', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useQuizStore()
    const load = vi.spyOn(store, 'loadList')
      .mockResolvedValueOnce({ data: [{ id: 11, title: 'Последний', description: null, is_published: false }], meta: { current_page: 2, last_page: 2, total: 11 } })
      .mockResolvedValueOnce({ data: [], meta: { current_page: 2, last_page: 1, total: 10 } })
      .mockResolvedValueOnce({ data: [{ id: 1, title: 'Первый', description: null, is_published: false }], meta: { current_page: 1, last_page: 1, total: 10 } })
    vi.spyOn(store, 'remove').mockResolvedValue()
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/quizzes', name: 'quizzes', component: QuizListView },
        { path: '/new', name: 'quiz-create', component: { template: '<div />' } },
        { path: '/:id/play', name: 'quiz-play', component: { template: '<div />' } },
        { path: '/:id/attempts', name: 'quiz-attempts', component: { template: '<div />' } },
        { path: '/:id/edit', name: 'quiz-edit', component: { template: '<div />' } },
        { path: '/:id/leaderboard', name: 'quiz-leaderboard', component: { template: '<div />' } },
      ],
    })
    await router.push('/quizzes?search=музыка&sort=oldest&page=2')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)
    await vi.waitFor(() => expect(container.textContent).toContain('Последний'))
    const actions = container.querySelector<HTMLDetailsElement>('.quiz-card details')!
    actions.querySelector<HTMLElement>('summary')!.click()
    Array.from(actions.querySelectorAll('button')).find(button => button.textContent === 'Удалить')!.click()
    await nextTick()
    document.querySelectorAll<HTMLButtonElement>('dialog button')[1]!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Первый'))
    expect(load).toHaveBeenLastCalledWith('музыка', 'oldest', 1)
    expect(router.currentRoute.value.query).toMatchObject({ search: 'музыка', sort: 'oldest', page: '1' })
    app.unmount()
    container.remove()
  })

  it('shows loading and errors, retries and distinguishes empty results from an empty collection', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useQuizStore()
    let rejectLoad!: (error: Error) => void
    const pending = new Promise<Awaited<ReturnType<typeof store.loadList>>>((_, reject) => { rejectLoad = reject })
    vi.spyOn(store, 'loadList')
      .mockReturnValueOnce(pending)
      .mockResolvedValue({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/quizzes', name: 'quizzes', component: QuizListView },
        { path: '/new', name: 'quiz-create', component: { template: '<div />' } },
      ],
    })
    await router.push('/quizzes?search=несуществующий')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)
    expect(container.textContent).toContain('Загрузка…')
    rejectLoad(new Error('offline'))
    await vi.waitFor(() => expect(container.textContent).toContain('Не удалось загрузить список'))
    Array.from(container.querySelectorAll('button')).find((button) => button.textContent?.includes('Повторить'))!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('По вашему запросу квизы не найдены'))
    const input = container.querySelector<HTMLInputElement>('input[type="search"]')!
    input.value = ''
    input.dispatchEvent(new Event('input'))
    await vi.waitFor(() => expect(container.textContent).toContain('У вас пока нет квизов'))
    app.unmount()
    container.remove()
  })
})

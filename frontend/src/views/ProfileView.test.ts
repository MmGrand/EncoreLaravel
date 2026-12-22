// @vitest-environment happy-dom
import { createApp, nextTick, type App } from 'vue'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import { useAuthStore } from '../stores/auth'
import { useQuizStore } from '../stores/quiz'
import ProfileView from './ProfileView.vue'

vi.mock('../lib/api', () => ({ api: { get: vi.fn(), patch: vi.fn(), post: vi.fn() } }))

const profile = {
  id: 8,
  name: 'Ночной Диджей',
  bio: null,
  favorite_artist: null,
  favorite_genres: [],
  profile_theme: 'violet',
  avatar_key: null,
  is_profile_public: false,
  statistics: { published_quiz_count: 0, ranked_game_count: 0, correct_percentage: null },
  quizzes: [],
}
const emptyView = { template: '<div />' }

let app: App
let container: HTMLDivElement

async function mount(path: string) {
  const pinia = createPinia()
  const auth = useAuthStore(pinia)
  auth.user = { id: 8, name: profile.name, email: 'player@example.test' }
  const loadStatistics = vi.spyOn(useQuizStore(pinia), 'loadStatistics').mockResolvedValue({
    quiz_count: 7, attempt_count: 12, correct_percentage: 25, recent_attempts: [],
  })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: emptyView },
      { path: '/login', name: 'login', component: emptyView },
      { path: '/catalog', name: 'quiz-catalog', component: emptyView },
      { path: '/quizzes/:id/play', name: 'quiz-play', component: emptyView },
      { path: '/quizzes/:id/guest', name: 'quiz-guest-play', component: emptyView },
      { path: '/profile/:id', name: 'profile', component: ProfileView },
    ],
  })
  await router.push(path)
  container = document.createElement('div')
  document.body.append(container)
  app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
  app.mount(container)
  return { router, auth, loadStatistics }
}

function button(text: string, root: ParentNode = container): HTMLButtonElement {
  return [...root.querySelectorAll('button')].find(item => item.textContent?.trim() === text)!
}

function settingsDialog(): HTMLDialogElement {
  return document.querySelector<HTMLDialogElement>('dialog')!
}

beforeEach(() => vi.resetAllMocks())
afterEach(() => {
  app?.unmount()
  container?.remove()
  vi.useRealTimers()
})

describe('player profile', () => {
  it('retains the editor after a failed save and applies the saved card', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({ data: { data: profile } })
    const updated = {
      ...profile,
      bio: 'Коллекционирую винил',
      is_profile_public: true,
      profile_theme: 'mint',
      avatar_key: 'vinyl',
      favorite_genres: ['rock', 'jazz', 'pop'],
    }
    vi.mocked(api.patch)
      .mockRejectedValueOnce({ isAxiosError: true, response: { status: 422, data: { errors: { bio: ['Проверьте описание.'] } } } })
      .mockResolvedValueOnce({ data: { data: updated } })

    await mount('/profile/8')
    await vi.waitFor(() => expect(container.textContent).toContain('Закрытый профиль'))
    expect(api.get).toHaveBeenLastCalledWith('/profile')
    expect(container.querySelector('header img')?.getAttribute('src')).toBe('/avatars/mascot.webp')
    button('Настройки').click()
    await vi.waitFor(() => expect(settingsDialog()?.open).toBe(true))
    const dialog = settingsDialog()
    expect(document.activeElement?.id).toBe('profile-settings-title')
    expect(button('Оформление', dialog).getAttribute('aria-pressed')).toBe('true')
    dialog.querySelector<HTMLInputElement>('[value="mint"]')!.click()
    dialog.querySelector<HTMLInputElement>('[value="vinyl"]')!.click()
    await nextTick()
    expect(dialog.querySelector('img')?.getAttribute('src')).toBe('/avatars/vinyl.webp')
    expect(dialog.querySelector('.profile-cover')?.getAttribute('data-profile-theme')).toBe('mint')
    expect(container.querySelector('header img')?.getAttribute('src')).toBe('/avatars/mascot.webp')

    button('Профиль', dialog).click()
    await nextTick()
    const bio = dialog.querySelector<HTMLTextAreaElement>('textarea')!
    const counter = dialog.querySelector('#bio-limit')
    expect(counter?.textContent?.trim()).toContain('0/280')
    bio.value = 'я'.repeat(280)
    bio.dispatchEvent(new Event('input'))
    await nextTick()
    expect(counter?.textContent?.trim()).toContain('280/280')
    bio.value = 'Коллекционирую винил'
    bio.dispatchEvent(new Event('input'))
    for (const genre of ['rock', 'jazz', 'pop']) {
      dialog.querySelector<HTMLInputElement>(`[value="${genre}"]`)!.click()
      await nextTick()
    }
    expect(dialog.querySelector<HTMLInputElement>('[value="indie"]')?.disabled).toBe(true)
    button('Приватность', dialog).click()
    await nextTick()
    dialog.querySelector<HTMLInputElement>('[name="is_profile_public"]')!.click()
    button('Сохранить', dialog).click()
    await vi.waitFor(() => expect(dialog.textContent).toContain('Проверьте описание.'))
    expect(button('Профиль', dialog).getAttribute('aria-pressed')).toBe('true')
    expect(dialog.querySelector<HTMLTextAreaElement>('textarea')?.value).toBe('Коллекционирую винил')
    expect(container.textContent).toContain('Закрытый профиль')

    vi.useFakeTimers()
    button('Сохранить', dialog).click()
    await vi.advanceTimersByTimeAsync(0)
    expect(container.textContent).toContain('Профиль сохранён.')
    expect(api.patch).toHaveBeenLastCalledWith('/profile', {
      bio: 'Коллекционирую винил',
      favorite_artist: null,
      favorite_genres: ['rock', 'jazz', 'pop'],
      profile_theme: 'mint',
      avatar_key: 'vinyl',
      is_profile_public: true,
    })
    expect(container.textContent).toContain('Виден участникам Encore')
    expect(container.querySelector('.profile-cover')?.getAttribute('data-profile-theme')).toBe('mint')
    expect(settingsDialog()).toBeNull()
    expect(container.querySelector('header img')?.getAttribute('src')).toBe('/avatars/vinyl.webp')
    await vi.advanceTimersByTimeAsync(4999)
    expect(container.textContent).toContain('Профиль сохранён.')
    await vi.advanceTimersByTimeAsync(1)
    await vi.runAllTimersAsync()
    expect(container.textContent).not.toContain('Профиль сохранён.')
  })

  it('dismisses the success notice on request and restores focus', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({ data: { data: profile } })
    vi.mocked(api.patch).mockResolvedValueOnce({ data: { data: profile } })
    await mount('/profile/8')
    await vi.waitFor(() => expect(button('Настройки')).toBeDefined())
    button('Настройки').click()
    await vi.waitFor(() => expect(settingsDialog()?.open).toBe(true))
    vi.useFakeTimers()
    button('Сохранить', settingsDialog()).click()
    const dismiss = '[aria-label="Закрыть уведомление"]'
    await vi.advanceTimersByTimeAsync(0)
    const close = container.querySelector<HTMLButtonElement>(dismiss)!
    close.focus()
    await vi.advanceTimersByTimeAsync(6000)
    expect(container.querySelector(dismiss)).toBe(close)
    close.click()
    await vi.runAllTimersAsync()
    expect(container.querySelector(dismiss)).toBeNull()
    expect(document.activeElement).toBe(button('Настройки'))
  })

  it('discards the appearance preview and restores the editor trigger on cancel', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({ data: { data: { ...profile, avatar_key: 'cassette' } } })
    await mount('/profile/8')
    await vi.waitFor(() => expect(button('Указать музыкальный вкус')).toBeDefined())
    const trigger = button('Указать музыкальный вкус')
    trigger.click()
    await vi.waitFor(() => expect(settingsDialog()?.open).toBe(true))
    const dialog = settingsDialog()
    expect(button('Профиль', dialog).getAttribute('aria-pressed')).toBe('true')
    button('Оформление', dialog).click()
    await nextTick()
    dialog.querySelector<HTMLInputElement>('[value="blue"]')!.click()
    dialog.querySelector<HTMLInputElement>('input[name="avatar_key"]')!.click()
    await nextTick()
    expect(dialog.querySelector('img')?.getAttribute('src')).toBe('/avatars/mascot.webp')
    expect(dialog.querySelector('.profile-cover')?.getAttribute('data-profile-theme')).toBe('blue')

    dialog.dispatchEvent(new Event('cancel', { cancelable: true }))
    await vi.waitFor(() => expect(document.activeElement).toBe(trigger))
    expect(settingsDialog()).toBeNull()
    button('Настройки').click()
    await vi.waitFor(() => expect(settingsDialog()?.open).toBe(true))
    expect(button('Отмена', settingsDialog())).toBeUndefined()
    settingsDialog().querySelector<HTMLButtonElement>('[aria-label="Закрыть настройки"]')!.click()
    await vi.waitFor(() => expect(document.activeElement).toBe(button('Настройки')))
    expect(container.querySelector('header img')?.getAttribute('src')).toBe('/avatars/cassette.webp')
    expect(container.querySelector('header .profile-cover')?.getAttribute('data-profile-theme')).toBe('violet')
    expect(api.patch).not.toHaveBeenCalled()
  })

  it('shows public and private profiles on the same route according to ownership', async () => {
    const bio = '<img src="invalid" onerror="alert(1)">'
    vi.mocked(api.get).mockResolvedValueOnce({
      data: { data: {
        ...profile, id: 12, name: 'Гость профиля', bio, is_profile_public: true, favorite_artist: 'Daft Punk',
        avatar_key: 'microphone',
        statistics: { published_quiz_count: 1, ranked_game_count: 2, correct_percentage: 75 },
        quizzes: [
          { id: 17, title: 'Винил', publication_mode: 'ranked' },
          { id: 18, title: 'Кассеты', publication_mode: 'guest' },
        ],
      } },
    }).mockRejectedValueOnce({ isAxiosError: true, response: { status: 404 } })
      .mockResolvedValueOnce({ data: { data: profile } })

    const { router, loadStatistics } = await mount('/profile/12')
    await vi.waitFor(() => expect(container.querySelector('h1')?.textContent).toBe('Гость профиля'))
    expect(api.get).toHaveBeenLastCalledWith('/profiles/12')
    expect(container.textContent).toContain(bio)
    const avatar = container.querySelector('header img')!
    expect(avatar.getAttribute('src')).toBe('/avatars/microphone.webp')
    expect(container.querySelectorAll('img')).toHaveLength(1)
    avatar.dispatchEvent(new Event('error'))
    await vi.waitFor(() => expect(container.querySelector('header img')?.getAttribute('src')).toBe('/avatars/mascot.webp'))
    expect(container.textContent).toContain('Daft Punk')
    expect(container.textContent).not.toContain('Любимые жанры')
    expect(button('Настройки')).toBeUndefined()
    expect(button('Выйти')).toBeUndefined()
    expect(container.querySelector('[role="tablist"]')).toBeNull()
    expect(loadStatistics).not.toHaveBeenCalled()
    expect(container.textContent).toContain('75%')
    expect(container.querySelector('a[href="/quizzes/17/play"]')?.getAttribute('aria-label')).toBe('Играть в квиз «Винил»')
    expect(container.querySelector('a[href="/quizzes/18/guest"]')?.getAttribute('aria-label')).toBe('Играть в квиз «Кассеты»')

    await router.push('/profile/9')
    await vi.waitFor(() => expect(container.querySelector('[role="alert"]')?.textContent).toBe('Профиль недоступен.'))
    expect(container.textContent).not.toContain('Гость профиля')
    expect(container.querySelector('a[href="/catalog"]')).not.toBeNull()
    expect(api.get).toHaveBeenLastCalledWith('/profiles/9')

    await router.push('/profile/8')
    await vi.waitFor(() => expect(container.querySelector('h1')?.textContent).toBe('Ночной Диджей'))
    expect(button('Настройки')).toBeDefined()
    expect(api.get).toHaveBeenLastCalledWith('/profile')
  })

  it('switches the owner statistics with the keyboard and loads the author summary once', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({ data: { data: profile } })
    const { loadStatistics } = await mount('/profile/8')
    await vi.waitFor(() => expect(button('Обзор')?.getAttribute('aria-selected')).toBe('true'))
    const overview = button('Обзор')
    const author = button('Мои квизы')
    const overviewPanel = container.querySelector<HTMLElement>('#profile-stats-overview-panel')!
    const authorPanel = container.querySelector<HTMLElement>('#profile-stats-author-panel')!
    expect(authorPanel.style.display).toBe('none')
    expect(loadStatistics).not.toHaveBeenCalled()

    overview.focus()
    overview.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }))
    await vi.waitFor(() => {
      expect(document.activeElement).toBe(author)
      expect(authorPanel.textContent).toContain('25%')
    })
    expect(overviewPanel.style.display).toBe('none')
    expect(author.getAttribute('aria-selected')).toBe('true')

    author.dispatchEvent(new KeyboardEvent('keydown', { key: 'Home', bubbles: true }))
    await vi.waitFor(() => expect(document.activeElement).toBe(overview))
    expect(authorPanel.style.display).toBe('none')
    author.click()
    await nextTick()
    expect(authorPanel.style.display).not.toBe('none')
    expect(loadStatistics).toHaveBeenCalledOnce()
  })

  it('allows retrying logout from the owner profile', async () => {
    vi.mocked(api.get).mockResolvedValue({ data: { data: profile } })
    vi.mocked(api.post).mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce({})
    const { router, auth } = await mount('/profile/8')

    button('Выйти').click()
    await vi.waitFor(() => expect(container.querySelector('[role="alert"]')?.textContent).toContain('Не удалось выйти'))
    expect(router.currentRoute.value.path).toBe('/profile/8')
    expect(auth.user?.id).toBe(8)

    button('Выйти').click()
    await vi.waitFor(() => expect(router.currentRoute.value.path).toBe('/login'))
    expect(api.post).toHaveBeenLastCalledWith('/logout')
    expect(auth.user).toBeNull()
  })
})

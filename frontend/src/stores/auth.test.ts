import { AxiosHeaders, type AxiosResponse } from 'axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { api, initializeCsrf } from '../lib/api'
import { useAuthStore, type User } from './auth'

vi.mock('../lib/api', () => ({
  api: {
    get: vi.fn(),
    post: vi.fn(),
  },
  initializeCsrf: vi.fn(),
}))

const user: User = { id: 8, name: 'Quiz Maker', email: 'maker@example.com' }

function response<T>(data: T): AxiosResponse<T> {
  return {
    data,
    status: 200,
    statusText: 'OK',
    headers: {},
    config: { headers: new AxiosHeaders() },
  }
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.clearAllMocks()
})

describe('auth store', () => {
  it('loads the signed-in user from the API', async () => {
    vi.mocked(api.get).mockResolvedValue(response({ data: user }))
    const auth = useAuthStore()

    await auth.loadCurrentUser()

    expect(auth.user).toEqual(user)
    expect(auth.initialized).toBe(true)
  })

  it('treats an unauthenticated response as a guest session', async () => {
    vi.mocked(api.get).mockRejectedValue({
      isAxiosError: true,
      response: { status: 401 },
    })
    const auth = useAuthStore()

    await auth.loadCurrentUser()

    expect(auth.user).toBeNull()
    expect(auth.initialized).toBe(true)
  })

  it('does not hide unexpected API failures during session initialization', async () => {
    vi.mocked(api.get).mockRejectedValue(new Error('API unavailable'))
    const auth = useAuthStore()

    await expect(auth.loadCurrentUser()).rejects.toThrow('API unavailable')
    expect(auth.initialized).toBe(false)
  })

  it('initializes CSRF protection before logging in and stores the user', async () => {
    vi.mocked(api.post).mockResolvedValue(response({ data: user }))
    const auth = useAuthStore()

    await auth.login({ email: user.email, password: 'correct-horse-battery' })

    expect(initializeCsrf).toHaveBeenCalledOnce()
    expect(api.post).toHaveBeenCalledWith('/login', {
      email: user.email,
      password: 'correct-horse-battery',
    })
    expect(auth.user).toEqual(user)
  })

  it('clears the user only after the logout request succeeds', async () => {
    vi.mocked(api.post).mockResolvedValue(response({}))
    const auth = useAuthStore()
    auth.user = user

    await auth.logout()

    expect(auth.user).toBeNull()
  })
})

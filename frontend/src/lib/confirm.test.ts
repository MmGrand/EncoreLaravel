// @vitest-environment happy-dom
import { createApp } from 'vue'
import { describe, expect, it } from 'vitest'
import { useConfirm } from './confirm'

describe('confirmation lifecycle', () => {
  it('rejects overlapping requests and cancels the pending request on unmount', async () => {
    let confirmation: ReturnType<typeof useConfirm> | undefined
    const app = createApp({
      setup() {
        confirmation = useConfirm()
        return () => null
      },
    })
    const container = document.createElement('div')
    app.mount(container)
    if (!confirmation) throw new Error('Confirmation was not initialized')
    const pending = confirmation.requestConfirmation('Первый запрос', 'Удалить вопрос')
    await expect(confirmation.requestConfirmation('Второй запрос', 'Удалить квиз')).resolves.toBe(false)
    expect(confirmation.confirmation.value).toEqual({ message: 'Первый запрос', confirmLabel: 'Удалить вопрос' })
    app.unmount()
    await expect(pending).resolves.toBe(false)
  })
})

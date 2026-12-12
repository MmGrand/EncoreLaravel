// @vitest-environment happy-dom
import { createApp, nextTick, ref } from 'vue'
import { describe, expect, it } from 'vitest'
import ConfirmDialog from './ConfirmDialog.vue'

describe('confirmation dialog', () => {
  it('focuses cancellation, dismisses with Escape and restores focus', async () => {
    const open = ref(true)
    const trigger = document.createElement('button')
    document.body.appendChild(trigger)
    trigger.focus()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({
      components: { ConfirmDialog },
      setup: () => ({ open }),
      template: '<ConfirmDialog v-if="open" message="Потерять изменения?" confirm-label="Покинуть редактор" @resolve="open = false" />',
    })
    app.mount(container)
    const dialog = document.querySelector<HTMLDialogElement>('dialog')!
    expect(dialog.open).toBe(true)
    expect(dialog.getAttribute('aria-describedby')).toBe('confirm-message')
    expect(document.activeElement?.textContent).toBe('Отмена')
    expect(dialog.querySelector('.button-primary')?.textContent).toBe('Покинуть редактор')
    dialog.dispatchEvent(new Event('cancel', { cancelable: true }))
    await nextTick()
    expect(document.querySelector('dialog')).toBeNull()
    expect(document.activeElement).toBe(trigger)
    app.unmount()
    container.remove()
    trigger.remove()
  })
})

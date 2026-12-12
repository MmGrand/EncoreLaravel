import { onBeforeUnmount, shallowRef } from 'vue'

export function useConfirm() {
  const confirmation = shallowRef<{ message: string; confirmLabel: string } | null>(null)
  let resolve: ((confirmed: boolean) => void) | undefined

  function finish(confirmed: boolean): void {
    const pending = resolve
    resolve = undefined
    confirmation.value = null
    pending?.(confirmed)
  }

  function requestConfirmation(message: string, confirmLabel: string): Promise<boolean> {
    if (resolve) return Promise.resolve(false)
    confirmation.value = { message, confirmLabel }
    return new Promise((done) => { resolve = done })
  }

  onBeforeUnmount(() => finish(false))
  return { confirmation, requestConfirmation, finish }
}

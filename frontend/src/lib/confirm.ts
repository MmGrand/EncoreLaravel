import { onBeforeUnmount, ref } from 'vue'

export function useConfirm() {
  const message = ref('')
  let resolve: ((confirmed: boolean) => void) | undefined

  function finish(confirmed: boolean): void {
    const pending = resolve
    resolve = undefined
    message.value = ''
    pending?.(confirmed)
  }

  function requestConfirmation(messageText: string): Promise<boolean> {
    if (resolve) return Promise.resolve(false)
    message.value = messageText
    return new Promise((done) => { resolve = done })
  }

  onBeforeUnmount(() => finish(false))
  return { message, requestConfirmation, finish }
}

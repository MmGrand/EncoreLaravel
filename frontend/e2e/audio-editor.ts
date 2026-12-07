import { createApp, h, ref } from 'vue'
import { createPinia } from 'pinia'
import AudioEditor from '../src/components/AudioEditor.vue'

const app = createApp({
  setup() {
    const preparedDetails = ref('')

    const onPrepared = async (audio: Blob): Promise<void> => {
      const wav = new DataView(await audio.arrayBuffer())
      preparedDetails.value = JSON.stringify({
        type: audio.type,
        size: audio.size,
        riffSize: wav.getUint32(4, true),
        channels: wav.getUint16(22, true),
        sampleRate: wav.getUint32(24, true),
        dataSize: wav.getUint32(40, true),
      })
    }

    return () => h('main', [
      h(AudioEditor, { onPrepared }),
      h('output', { 'data-testid': 'prepared' }, preparedDetails.value),
    ])
  },
})

app.use(createPinia())
app.mount('#app')

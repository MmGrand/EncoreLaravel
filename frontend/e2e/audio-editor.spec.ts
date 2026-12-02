import { expect, test } from '@playwright/test'
import { Buffer } from 'node:buffer'

function wavFixture(durationSeconds: number, sampleRate = 44100): Buffer {
  const sampleCount = durationSeconds * sampleRate
  const dataSize = sampleCount * 2
  const wav = Buffer.alloc(44 + dataSize)

  wav.write('RIFF', 0)
  wav.writeUInt32LE(wav.length - 8, 4)
  wav.write('WAVE', 8)
  wav.write('fmt ', 12)
  wav.writeUInt32LE(16, 16)
  wav.writeUInt16LE(1, 20)
  wav.writeUInt16LE(1, 22)
  wav.writeUInt32LE(sampleRate, 24)
  wav.writeUInt32LE(sampleRate * 2, 28)
  wav.writeUInt16LE(2, 32)
  wav.writeUInt16LE(16, 34)
  wav.write('data', 36)
  wav.writeUInt32LE(dataSize, 40)

  for (let frame = 0; frame < sampleCount; frame += 1) {
    wav.writeInt16LE(Math.round(Math.sin(2 * Math.PI * 440 * frame / sampleRate) * 4000), 44 + frame * 2)
  }

  return wav
}

test.beforeEach(async ({ page }) => {
  await page.goto('/e2e/audio-editor.html')
})

test('decodes WAV and prepares an exact 20-second PCM fragment', async ({ page }) => {
  const supportsWebAudio = await page.evaluate(() => typeof AudioContext === 'function')
  test.skip(!supportsWebAudio, 'This Playwright browser build does not expose the Web Audio API.')

  await page.locator('input[type="file"]').setInputFiles({
    name: 'test-tone.wav',
    mimeType: 'audio/wav',
    buffer: wavFixture(60),
  })

  await expect(page.getByRole('button', { name: 'Прослушать фрагмент' })).toBeVisible()
  await expect(page.getByLabel('Конец фрагмента, минуты и секунды')).toHaveText('00:20.0')

  await page.locator('input.audio-time-input').fill('00:10.125')
  await page.getByRole('button', { name: 'Применить фрагмент' }).click()

  const details = JSON.parse((await page.getByTestId('prepared').textContent()) ?? '{}') as {
    type: string
    size: number
    riffSize: number
    channels: number
    sampleRate: number
    dataSize: number
  }

  expect(details.type).toBe('audio/wav')
  expect(details.channels).toBe(1)
  expect(details.sampleRate).toBeGreaterThan(0)
  expect(details.dataSize).toBe(20 * details.sampleRate * details.channels * 2)
  expect(details.size).toBe(44 + details.dataSize)
  expect(details.riffSize).toBe(details.size - 8)
  expect(details.size).toBeLessThanOrEqual(15 * 1024 * 1024)
})

test('shows an error and does not prepare a damaged audio file', async ({ page }) => {
  await page.locator('input[type="file"]').setInputFiles({
    name: 'damaged.wav',
    mimeType: 'audio/wav',
    buffer: Buffer.from('not a valid WAV file'),
  })

  await expect(page.getByRole('alert')).toContainText(/Не удалось определить длительность аудиофайла|Не удалось декодировать аудиофайл/)
  await expect(page.getByTestId('prepared')).toBeEmpty()
  await expect(page.getByRole('button', { name: 'Применить фрагмент' })).toHaveCount(0)
})

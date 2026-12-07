import { expect, test } from '@playwright/test'
import { Buffer } from 'node:buffer'
import { wavFixture } from './audio-fixtures.js'

test.beforeEach(async ({ page }) => {
  await page.goto('/e2e/audio-editor.html')
})

test('decodes WAV and prepares an exact 20-second PCM fragment', async ({ page }) => {
  test.setTimeout(60_000)
  const supportsWebAudio = await page.evaluate(() => typeof AudioContext === 'function')
  test.skip(!supportsWebAudio, 'This Playwright browser build does not expose the Web Audio API.')

  await page.locator('input[type="file"]').setInputFiles({
    name: 'test-tone.wav',
    mimeType: 'audio/wav',
    buffer: wavFixture(60),
  })

  const previewButton = page.getByRole('button', { name: 'Прослушать фрагмент' })
  const error = page.getByRole('alert')
  await expect(previewButton.or(error).first()).toBeVisible({ timeout: 30_000 })
  await expect(error).toHaveCount(0)
  await expect(previewButton).toBeVisible()
  await expect(page.getByLabel('Конец фрагмента, минуты и секунды')).toHaveText('00:20.0')

  await page.locator('input.audio-time-input').fill('00:10.125')
  await page.getByRole('button', { name: 'Применить фрагмент' }).click()

  await expect(page.getByTestId('prepared')).toContainText('"sampleRate":')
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

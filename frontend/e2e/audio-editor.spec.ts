import { expect, test } from '@playwright/test'
import { Buffer } from 'node:buffer'
import { wavFixture } from './audio-fixtures.js'

test.beforeEach(async ({ page }) => {
  await page.goto('/e2e/audio-editor.html')
})

test('decodes WAV and prepares an exact 30-second PCM fragment', async ({ page }) => {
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
  await expect(page.getByLabel('Конец фрагмента, минуты и секунды')).toHaveText('00:30.0')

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
  expect(details.dataSize).toBe(30 * details.sampleRate * details.channels * 2)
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

test('previews the moving selection with Space on a narrow screen', async ({ page }) => {
  const supportsWebAudio = await page.evaluate(() => typeof AudioContext === 'function')
  test.skip(!supportsWebAudio, 'This Playwright browser build does not expose the Web Audio API.')

  await page.setViewportSize({ width: 360, height: 760 })
  const file = page.locator('input[type="file"]')
  await file.setInputFiles({ name: 'exact.wav', mimeType: 'audio/wav', buffer: wavFixture(30) })
  const start = page.getByRole('textbox', { name: 'Начало фрагмента, минуты и секунды' })
  const end = page.getByLabel('Конец фрагмента, минуты и секунды')
  await expect(start).toHaveValue('00:00.0')
  await expect(end).toHaveText('00:30.0')

  await file.setInputFiles({ name: 'longer.wav', mimeType: 'audio/wav', buffer: wavFixture(60) })
  await page.getByRole('button', { name: 'Заменить файл' }).click()
  await expect(start).toHaveValue('00:00.0')
  const wave = page.locator('.waveform')
  const region = wave.locator('[part~="region"]')
  await expect(region).toBeVisible()
  await page.getByRole('heading', { name: 'Аудиофрагмент' }).click()
  await page.keyboard.press('Space')
  await expect(page.getByRole('button', { name: 'Пауза' })).toBeVisible()

  const box = (await wave.boundingBox())!
  const y = box.y + box.height / 2
  await page.mouse.move(box.x + box.width / 4, y)
  await page.mouse.down()
  await page.mouse.move(box.x + box.width * 5 / 12, y, { steps: 5 })
  await expect(start).toHaveValue(/^00:(0[8-9]|1[01])\./)
  await expect(page.getByText(/^Позиция 00:(0[8-9]|1[0-5])\./)).toBeVisible()
  await page.mouse.move(box.x + box.width - 1, y, { steps: 5 })
  await page.mouse.up()
  await expect(start).toHaveValue('00:30.0')
  await expect(end).toHaveText('01:00.0')
  await expect(page.getByRole('button', { name: 'Пауза' })).toBeVisible()
  await page.keyboard.press('Space')
  await expect(page.getByRole('button', { name: 'Прослушать фрагмент' })).toBeVisible()

  await page.mouse.click(box.x + box.width * 5 / 6, y)
  await expect(page.getByText(/^Позиция 00:(49|50)\./)).toBeVisible()
  await page.mouse.click(box.x + box.width / 6, y)
  await expect(page.getByText('Позиция 00:30.0')).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(360)
})

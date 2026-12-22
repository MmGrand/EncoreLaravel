import { execFileSync } from 'node:child_process'
import { randomUUID } from 'node:crypto'
import { resolve } from 'node:path'
import { expect, test, type Page } from '@playwright/test'
import { wavFixture } from './audio-fixtures.js'

test('shows local demo history on desktop and mobile and plays a generated melody', async ({ page }) => {
  const projectName = process.env.E2E_PROJECT_NAME
  const minioPort = process.env.E2E_MINIO_PORT
  if (!projectName || !minioPort) throw new Error('Run this test through npm run test:e2e.')
  const root = resolve(process.cwd(), '..')
  execFileSync('docker', [
    'compose', '--project-name', projectName,
    '--file', resolve(root, 'docker-compose.yml'), '--file', resolve(root, 'docker-compose.e2e.yml'),
    'exec', '--no-TTY', 'api', 'php', 'artisan', 'db:seed', '--class=LocalDemoSeeder',
  ], { cwd: root })

  await page.goto('/login?redirect=/my-attempts')
  await page.getByLabel('Электронная почта').fill('test@mail.ru')
  await page.locator('input[name="password"]').fill('sefa12331')
  await page.getByRole('button', { name: 'Войти', exact: true }).click()
  await page.getByRole('tab', { name: 'Прохождения моих квизов' }).click()

  const history = page.getByRole('table', { name: 'Последние прохождения моих квизов' })
  const row = history.getByRole('row', { name: /Алексей Орлов/ })
  await expect(history.getByRole('columnheader', { name: 'Результат' })).toBeVisible()
  await expect(row).toHaveCSS('display', 'table-row')
  await expect(row.getByRole('cell', { name: '3 из 10', exact: true })).toBeVisible()
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(row).toHaveCSS('display', 'grid')
  await expect(row.getByRole('link', { name: '[Демо] Мелодии на слух' })).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390)

  await page.goto('/quizzes')
  const quiz = page.locator('.quiz-card').filter({ hasText: '[Демо] Мелодии на слух' })
  await quiz.getByRole('link', { name: 'Пройти' }).click()
  const audioResponse = page.waitForResponse(response => response.url().startsWith(`http://localhost:${minioPort}/`)
    && response.request().method() === 'GET')
  await page.getByRole('button', { name: 'Воспроизвести аудио' }).click()
  expect((await audioResponse).ok()).toBe(true)
  await expect.poll(() => page.evaluate(() => document.querySelector('audio')?.currentTime ?? 0)).toBeGreaterThan(0)
  await expect(page.locator('audio')).toHaveJSProperty('duration', 30)

  await page.goto('/quizzes')
  const guestQuiz = page.locator('.quiz-card').filter({ hasText: '[Демо] Угадай исполнителя' })
  await guestQuiz.getByRole('link', { name: 'Пройти' }).click()
  await page.getByRole('button', { name: 'Воспроизвести аудио' }).click()
  const input = page.getByRole('textbox', { name: 'Исполнитель' })
  await input.fill('Восходящая гамма')
  await expect(page.getByRole('button', { name: 'Ответить' })).toBeEnabled()
  await input.press('Enter')
  await expect(page.getByText('Ваш ответ: Восходящая гамма')).toBeVisible()
})

test('registers, shares, plays, scores, deletes and cleans up a quiz audio object', async ({ page, browser }) => {
  test.setTimeout(180_000)
  const projectName = process.env.E2E_PROJECT_NAME
  const frontendPort = process.env.E2E_FRONTEND_PORT
  const minioPort = process.env.E2E_MINIO_PORT
  if (!projectName || !frontendPort || !minioPort) throw new Error('Run this test through npm run test:e2e.')
  const suffix = randomUUID()
  const quizTitle = `E2E квиз ${suffix}`
  const questionText = `Тестовый аудиофрагмент ${suffix}`
  const email = `e2e-${suffix}@example.test`
  const playerEmail = `e2e-player-${suffix}@example.test`

  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'Квизы дня' })).toBeVisible()
  await page.getByRole('link', { name: 'Каталог', exact: true }).click()
  await expect(page).toHaveURL(/\/catalog$/)
  await page.locator('.brand').click()
  await page.getByRole('link', { name: 'Создать квиз' }).click()
  await expect(page).toHaveURL(/\/login\?redirect=\/quizzes\/new$/)
  await page.locator('.brand').click()
  await page.getByRole('link', { name: 'Регистрация' }).click()
  await page.getByLabel('Имя').fill('E2E Tester')
  await page.getByLabel('Электронная почта').fill(email)
  await page.locator('input[name="password"]').fill('local-e2e-password-123')
  await page.getByLabel('Повторите пароль').fill('local-e2e-password-123')
  await page.getByRole('button', { name: 'Зарегистрироваться' }).click()
  await expect(page).toHaveURL(`http://localhost:${frontendPort}/`)

  await expect(page.getByRole('heading', { name: 'Квизы дня' })).toBeVisible()
  await expect(page.getByText('Для игры на рейтинг нужен аккаунт.')).toHaveCount(0)
  await page.getByRole('link', { name: 'Создать квиз' }).click()
  await expect(page).toHaveURL(/\/quizzes\/new$/)
  await page.getByRole('link', { name: /Для друзей/ }).click()
  await page.getByRole('button', { name: 'Редактировать' }).click()
  await page.getByLabel('Текст вопроса').fill(questionText)
  await page.locator('input[type="file"]').setInputFiles({
    name: 'e2e-tone.wav',
    mimeType: 'audio/wav',
    buffer: wavFixture(60),
  })
  await expect(page.getByRole('button', { name: 'Применить фрагмент' })).toBeVisible({ timeout: 20_000 })
  await expect(page.getByRole('button', { name: 'Выключить звук' })).toBeVisible()
  await page.getByRole('button', { name: 'Применить фрагмент' }).click()
  await page.getByRole('textbox', { name: 'Вариант 1' }).fill('Тестовый тон')
  await page.getByRole('textbox', { name: 'Вариант 2' }).fill('Другой ответ')
  await page.getByRole('button', { name: 'К вопросам' }).first().click()
  await page.getByLabel('Название').fill(quizTitle)

  const uploadResponsePromise = page.waitForResponse((response) =>
    response.url().endsWith('/api/audio/upload-url') && response.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Сохранить квиз' }).click()
  const uploadResponse = await uploadResponsePromise
  expect(uploadResponse.ok()).toBe(true)
  const uploadUrlPayload = await uploadResponse.json() as { data: { object_key: string } }
  expect(uploadUrlPayload.data.object_key).toMatch(/^audio\/\d+\/[0-9a-f-]+\.wav$/)
  await expect(page).toHaveURL(/\/quizzes\/\d+\/edit$/)
  const quizId = page.url().match(/\/quizzes\/(\d+)\/edit$/)?.[1]
  if (!quizId) throw new Error('Saved quiz ID was not present in the editor URL.')
  await expect(page.getByText('Квиз сохранён.', { exact: true })).toBeVisible()

  // Exercise sharing and playing a pre-calendar ranked quiz in the isolated E2E database.
  execFileSync('docker', ['compose', '--project-name', projectName, '--file', resolve('..', 'docker-compose.yml'),
    '--file', resolve('..', 'docker-compose.e2e.yml'), 'exec', '--no-TTY', 'postgres', 'psql',
    '--username', 'encore_e2e', '--dbname', 'encore_e2e', '--command',
    `UPDATE quizzes SET legacy_publication = true, publication_mode = 'ranked' WHERE id = ${quizId}`])
  await page.goto('/quizzes')
  await page.getByLabel('Поиск по названию').fill(suffix)
  const quizCard = page.locator('li.quiz-card').filter({ hasText: quizTitle })
  await expect(quizCard).toBeVisible()
  await expect(page).toHaveURL(new RegExp(`search=${suffix}`))
  await quizCard.getByText('Действия', { exact: true }).click()
  await quizCard.getByRole('button', { name: 'Опубликовать' }).click()
  await expect(quizCard.getByRole('status')).toHaveText('Квиз опубликован.')
  await quizCard.getByText('Действия', { exact: true }).click()
  await page.context().grantPermissions(['clipboard-write'])
  const cardHeight = (await quizCard.boundingBox())?.height
  await quizCard.getByRole('button', { name: 'Скопировать ссылку' }).click()
  await expect(quizCard.getByRole('status')).toHaveText('Ссылка скопирована.')
  expect((await quizCard.boundingBox())?.height).toBe(cardHeight)

  const quizListUrl = new URL(page.url())
  await page.getByRole('link', { name: 'Профиль', exact: true }).click()
  await expect(page).toHaveURL(/\/profile\/\d+$/)
  const authorProfileUrl = page.url()
  await page.getByRole('button', { name: 'Настройки', exact: true }).click()
  const profileSettings = page.getByRole('dialog', { name: 'Настройки профиля' })
  await profileSettings.getByRole('button', { name: 'Приватность', exact: true }).click()
  await profileSettings.getByRole('checkbox', { name: 'Показывать профиль участникам Encore' }).check()
  await profileSettings.getByRole('button', { name: 'Сохранить', exact: true }).click()
  await expect(page.getByRole('status')).toHaveText('Профиль сохранён.')
  await page.goBack()
  await expect(page).toHaveURL(quizListUrl.href)

  const playerContext = await browser.newContext()
  try {
    const playerPage = await playerContext.newPage()
    await playerPage.goto(`/quizzes/${quizId}/play`)
    await expect(playerPage).toHaveURL(/\/login\?redirect=/)
    await playerPage.getByRole('link', { name: 'Создать аккаунт' }).click()
    await expect(playerPage).toHaveURL(/\/register\?redirect=/)
    await playerPage.getByLabel('Имя').fill('E2E Player')
    await playerPage.getByLabel('Электронная почта').fill(playerEmail)
    await playerPage.locator('input[name="password"]').fill('local-e2e-password-123')
    await playerPage.getByLabel('Повторите пароль').fill('local-e2e-password-123')
    await playerPage.getByRole('button', { name: 'Зарегистрироваться' }).click()
    await expect(playerPage).toHaveURL(new RegExp(`/quizzes/${quizId}/play$`))
    await expect(playerPage.getByRole('heading', { name: questionText })).toBeVisible()
    await expect(playerPage.getByText('НАЖМИТЕ PLAY ДЛЯ СТАРТА', { exact: true })).toBeVisible()

    const playerPlaybackPromise = playerPage.waitForResponse((response) =>
      response.url().endsWith('/api/audio/playback-url') && response.request().method() === 'POST',
    )
    await playerPage.getByRole('button', { name: 'Воспроизвести аудио' }).click()
    expect((await playerPlaybackPromise).ok()).toBe(true)
    await expect(playerPage.getByRole('timer')).toBeVisible()
    await expect(playerPage.getByRole('radio', { name: /Тестовый тон/ })).toBeEnabled()
    await playerPage.getByRole('group', { name: 'ВЫБЕРИТЕ ОТВЕТ' }).getByText('Тестовый тон', { exact: true }).click()
    await playerPage.getByRole('button', { name: 'Посмотреть результат' }).click()
    await expect(playerPage.getByText('1/1', { exact: true })).toBeVisible()
    await expect(playerPage.getByRole('button', { name: 'Пройти ещё раз' })).toHaveCount(0)
    await playerPage.reload()
    await expect(playerPage.getByText('1/1', { exact: true })).toBeVisible()
    await expect(playerPage.getByRole('button', { name: 'Воспроизвести аудио' })).toHaveCount(0)
    await playerPage.goto('/catalog')
    await playerPage.getByLabel('Поиск по названию').fill(suffix)
    await playerPage.locator('li.quiz-card').filter({ hasText: quizTitle }).getByRole('link', { name: 'Турнирная таблица' }).click()
    await expect(playerPage.getByText('E2E Player', { exact: true })).toBeVisible()
    await expect(playerPage.getByLabel('Место 1')).toBeVisible()
    await playerPage.goto('/my-attempts')
    await expect(playerPage.getByRole('cell', { name: '1 из 1', exact: true })).toBeVisible()
    await playerPage.goto('/catalog')
    await playerPage.getByLabel('Поиск по названию').fill(suffix)
    const catalogQuiz = playerPage.locator('li.quiz-card').filter({ hasText: quizTitle })
    await catalogQuiz.getByRole('link', { name: 'E2E Tester' }).click()
    await expect(playerPage).toHaveURL(authorProfileUrl)
    await expect(playerPage.getByRole('heading', { name: 'E2E Tester' })).toBeVisible()
    await expect(playerPage.getByRole('button', { name: 'Настройки', exact: true })).toHaveCount(0)
  } finally {
    await playerContext.close()
  }

  await quizCard.getByRole('link', { name: 'Пройти' }).click()
  await expect(page.getByRole('heading', { name: questionText })).toBeVisible()

  const playbackUrlResponsePromise = page.waitForResponse((response) =>
    response.url().endsWith('/api/audio/playback-url') && response.request().method() === 'POST',
  )
  const audioResponsePromise = page.waitForResponse((response) =>
    response.url().startsWith(`http://localhost:${minioPort}/`) && response.request().method() === 'GET',
  )
  await expect(page.locator('.audio-player').getByRole('button', { name: 'Выключить звук' })).toBeVisible()
  await page.getByRole('button', { name: 'Воспроизвести аудио' }).click()
  const playbackUrlResponse = await playbackUrlResponsePromise
  expect(playbackUrlResponse.ok()).toBe(true)
  const playbackPayload = await playbackUrlResponse.json() as { playback_url: string }
  const playbackRequest = playbackUrlResponse.request().postDataJSON() as { object_key: string }
  expect(playbackRequest.object_key).toMatch(/^quiz-audio\/[0-9a-f-]+\.wav$/)
  const audioResponse = await audioResponsePromise
  expect(audioResponse.ok()).toBe(true)
  await expect(page.getByText('ВРЕМЯ НА ОТВЕТ', { exact: true })).toBeVisible()

  await page.locator('.play-options label.play-option').first().click()
  await expect(page.getByText('Верно!', { exact: true })).toBeVisible()
  const attemptResponsePromise = page.waitForResponse((response) =>
    response.url().endsWith(`/api/quizzes/${quizId}/attempts`)
      && response.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Посмотреть результат' }).click()
  const attemptResponse = await attemptResponsePromise
  expect(attemptResponse.ok()).toBe(true)
  expect(await attemptResponse.json()).toMatchObject({ score: 1, total: 1, is_saved: false })
  await expect(page.getByText('Тренировочное прохождение.', { exact: false })).toBeVisible()

  await expect(page.getByRole('link', { name: 'К списку квизов' })).toHaveAttribute('href', `${quizListUrl.pathname}${quizListUrl.search}`)
  await page.getByRole('link', { name: 'История прохождений' }).click()
  await expect(page).toHaveURL(new RegExp(`/quizzes/${quizId}/attempts\\?`))
  await expect(page.getByRole('cell', { name: '1 из 1', exact: true })).toHaveCount(1)

  await page.getByRole('navigation', { name: 'Хлебные крошки' }).getByRole('link', { name: 'Мои квизы' }).click()
  await expect(page).toHaveURL(new RegExp(`search=${suffix}`))
  await page.getByRole('link', { name: 'Профиль', exact: true }).click()
  await expect(page).toHaveURL(authorProfileUrl)
  const statistics = page.getByRole('region', { name: 'Статистика', exact: true })
  await expect(statistics.getByRole('tab', { name: 'Обзор' })).toHaveAttribute('aria-selected', 'true')
  await statistics.getByRole('tab', { name: 'Мои квизы' }).click()
  await expect(statistics.getByRole('tabpanel', { name: 'Мои квизы' }).getByText('100%', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Выключить звук' })).toHaveCount(0)
  await page.getByRole('navigation', { name: 'Хлебные крошки' }).getByRole('link', { name: 'Главная' }).click()
  await expect(page).toHaveURL(`http://localhost:${frontendPort}/`)
  await page.goto('/my-attempts')
  await page.getByRole('tab', { name: 'Прохождения моих квизов' }).click()
  await expect(page.getByRole('link', { name: quizTitle })).toHaveCount(1)
  await expect(page.getByRole('cell', { name: 'E2E Player', exact: true })).toBeVisible()
  await page.goto('/quizzes')
  const quizToDelete = page.locator('li.quiz-card').filter({ hasText: quizTitle })

  await quizToDelete.getByText('Действия', { exact: true }).click()
  await quizToDelete.getByRole('button', { name: 'Удалить' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Удалить квиз' }).click()
  await expect(quizToDelete).toHaveCount(0)

  const root = resolve(process.cwd(), '..')
  const scheduledDeletion = execFileSync('docker', [
    'compose',
    '--project-name', projectName,
    '--file', resolve(root, 'docker-compose.yml'),
    '--file', resolve(root, 'docker-compose.e2e.yml'),
    'exec',
    '--no-TTY',
    'postgres',
    'psql',
    '--username', 'encore_e2e',
    '--dbname', 'encore_e2e',
    '--command', `UPDATE audio_deletions SET available_at = NOW() - INTERVAL '1 minute' WHERE object_key = '${playbackRequest.object_key}'`,
  ], { cwd: root, encoding: 'utf8' })
  expect(scheduledDeletion).toContain('UPDATE 1')
  execFileSync('docker', [
    'compose',
    '--project-name', projectName,
    '--file', resolve(root, 'docker-compose.yml'),
    '--file', resolve(root, 'docker-compose.e2e.yml'),
    'exec',
    '--no-TTY',
    'api',
    'php',
    'artisan',
    'audio:cleanup',
  ], { cwd: root, encoding: 'utf8' })
  const remainingDeletion = execFileSync('docker', [
    'compose',
    '--project-name', projectName,
    '--file', resolve(root, 'docker-compose.yml'),
    '--file', resolve(root, 'docker-compose.e2e.yml'),
    'exec',
    '--no-TTY',
    'postgres',
    'psql',
    '--username', 'encore_e2e',
    '--dbname', 'encore_e2e',
    '--tuples-only',
    '--no-align',
    '--command', `SELECT COUNT(*) FROM audio_deletions WHERE object_key = '${playbackRequest.object_key}'`,
  ], { cwd: root, encoding: 'utf8' })
  expect(remainingDeletion.trim()).toBe('0')

  const deletedAudio = await page.request.get(playbackPayload.playback_url)
  expect(deletedAudio.status()).toBe(404)

})

test('plays a published guest quiz without an account or a saved attempt', async ({ page, browser }) => {
  const suffix = randomUUID()
  const quizTitle = `Гостевой квиз ${suffix}`

  await page.goto('/register')
  await page.getByLabel('Имя').fill('Guest quiz author')
  await page.getByLabel('Электронная почта').fill(`e2e-guest-${suffix}@example.test`)
  await page.locator('input[name="password"]').fill('local-e2e-password-123')
  await page.getByLabel('Повторите пароль').fill('local-e2e-password-123')
  await page.getByRole('button', { name: 'Зарегистрироваться' }).click()
  await page.getByRole('link', { name: 'Создать квиз' }).click()
  await page.getByRole('link', { name: /Для друзей/ }).click()
  await addQuestions(page, 10)
  await page.getByLabel('Название').fill(quizTitle)
  await page.getByRole('button', { name: 'Сохранить квиз' }).click()
  await expect(page.getByText('Квиз сохранён.', { exact: true })).toBeVisible()

  await page.getByRole('navigation', { name: 'Основная навигация' }).getByRole('link', { name: 'Мои квизы', exact: true }).click()
  const card = page.locator('.quiz-card').filter({ hasText: quizTitle })
  await card.getByText('Действия', { exact: true }).click()
  await card.getByRole('button', { name: 'Опубликовать' }).click()
  await expect(card.getByRole('status')).toHaveText('Квиз опубликован.')
  const link = card.getByRole('link', { name: 'Пройти' })
  await expect(link).toHaveAttribute('href', /^\/quizzes\/\d+\/guest$/)
  const guestUrl = new URL((await link.getAttribute('href'))!, page.url()).toString()

  const guestContext = await browser.newContext()
  try {
    const guest = await guestContext.newPage()
    await guest.goto(guestUrl)
    await expect(guest).toHaveURL(guestUrl)
    await guest.getByRole('button', { name: 'Воспроизвести аудио' }).click()
    await expect.poll(() => guest.locator('audio').evaluate(audio => (audio as HTMLAudioElement).currentTime)).toBeGreaterThan(0)
    for (let index = 0; index < 10; index++) {
      if (index > 0) await guest.getByRole('button', { name: 'Воспроизвести аудио' }).click()
      await guest.getByRole('group', { name: 'ВЫБЕРИТЕ ОТВЕТ' }).getByText('Тестовый тон', { exact: true }).click()
      if (index < 9) await guest.getByRole('button', { name: 'Следующий трек' }).click()
    }
    await guest.getByRole('button', { name: 'Посмотреть результат' }).click()
    await expect(guest.getByText('10/10', { exact: true })).toBeVisible()
    await expect(guest.getByText('Результат этого прохождения не сохранён.')).toBeVisible()
    await expect(guest).toHaveURL(guestUrl)
  } finally {
    await guestContext.close()
  }
})

async function addQuestions(page: Page, count: number) {
  for (let index = 0; index < count; index++) {
    await page.locator('input[type="file"]').setInputFiles({
      name: 'e2e-tone.wav', mimeType: 'audio/wav', buffer: wavFixture(30),
    })
    await page.getByRole('button', { name: 'Применить фрагмент' }).click({ timeout: 20_000 })
    await page.getByLabel('Текст вопроса').fill('Кто исполняет этот фрагмент?')
    await page.getByRole('textbox', { name: 'Вариант 1' }).fill('Тестовый тон')
    await page.getByRole('textbox', { name: 'Вариант 2' }).fill('Другой ответ')
    await page.getByRole('button', { name: 'К вопросам' }).first().click()
  }
}

test('admin reserves and publishes a complete daily quiz from the calendar', async ({ page }) => {
  const project = process.env.E2E_PROJECT_NAME
  if (!project) throw new Error('Run through the isolated E2E project')
  execFileSync('docker', ['compose', '--project-name', project, '--file', resolve('..', 'docker-compose.yml'),
    '--file', resolve('..', 'docker-compose.e2e.yml'), 'exec', '--no-TTY', 'api', 'php', 'artisan', 'db:seed', '--class=LocalDemoSeeder'])
  await page.goto('/login?redirect=/quizzes/new')
  await page.getByLabel('Электронная почта').fill('test@mail.ru')
  await page.locator('input[name="password"]').fill('sefa12331')
  await page.getByRole('button', { name: 'Войти', exact: true }).click()
  await page.getByRole('button', { name: /Рейтинговый на дату/ }).click()
  await page.getByRole('button', { name: /Свободно/ }).first().click()
  await expect(page.getByText('Дата выпуска', { exact: false })).toBeVisible()
  await addQuestions(page, 7)
  const title = 'Календарь ' + randomUUID()
  await page.getByLabel('Название').fill(title)
  await page.getByRole('button', { name: /Запланировать на/ }).click()
  await expect(page.locator('.quiz-card').filter({ hasText: title })).toContainText('Выпуск назначен')
})

import { spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { existsSync } from 'node:fs'
import { resolve } from 'node:path'

const projectName = 'encore-e2e'
const frontend = process.cwd()
const root = resolve(frontend, '..')
const composeFiles = [
  resolve(root, 'docker-compose.yml'),
  resolve(root, 'docker-compose.e2e.yml'),
]
const composePrefix = [
  'compose',
  '--project-name', projectName,
  '--file', composeFiles[0],
  '--file', composeFiles[1],
]

function run(command, args, options = {}) {
  const result = spawnSync(command, args, {
    cwd: options.cwd ?? root,
    env: options.env ?? process.env,
    stdio: options.capture ? 'pipe' : 'inherit',
    encoding: options.capture ? 'utf8' : undefined,
  })

  if (result.error) throw result.error
  if (result.status !== 0) {
    throw new Error(`${command} exited with status ${result.status}.`)
  }

  return result.stdout ?? ''
}

async function waitForHttp(url, timeoutMs = 90_000) {
  const deadline = Date.now() + timeoutMs
  let lastStatus = 'no response'

  while (Date.now() < deadline) {
    try {
      const response = await fetch(url, { signal: AbortSignal.timeout(2000) })
      if (response.ok) return
      lastStatus = `HTTP ${response.status}`
    } catch (error) {
      lastStatus = error instanceof Error ? error.message : String(error)
    }

    await new Promise((resolvePromise) => setTimeout(resolvePromise, 500))
  }

  throw new Error(`Service did not become ready at ${url}: ${lastStatus}`)
}

async function main() {
  if (!existsSync(resolve(root, 'backend', '.env'))) {
    throw new Error('Copy backend/.env.example to backend/.env before running the E2E flow.')
  }

  const env = {
    ...process.env,
    POSTGRES_DB: 'encore_e2e',
    POSTGRES_USER: 'encore_e2e',
    POSTGRES_PASSWORD: randomBytes(24).toString('hex'),
    MINIO_ROOT_USER: 'encore_e2e',
    MINIO_ROOT_PASSWORD: randomBytes(24).toString('hex'),
    E2E_APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
  }
  const existingContainers = run('docker', [...composePrefix, 'ps', '--all', '--quiet'], { env, capture: true })
  const existingVolumes = run('docker', [
    'volume', 'ls', '--quiet', '--filter', `label=com.docker.compose.project=${projectName}`,
  ], { env, capture: true })
  const existingNetworks = run('docker', [
    'network', 'ls', '--quiet', '--filter', `label=com.docker.compose.project=${projectName}`,
  ], { env, capture: true })
  if (existingContainers.trim() || existingVolumes.trim() || existingNetworks.trim()) {
    throw new Error(`Compose project [${projectName}] already has containers, volumes or networks. Inspect and remove only that isolated E2E project before retrying.`)
  }

  let started = false
  let exitCode = 0

  try {
    started = true
    run('docker', [...composePrefix, 'up', '--detach', '--build', '--wait', 'postgres', 'minio'], { env })
    await waitForHttp('http://127.0.0.1:19000/minio/health/ready')

    run('docker', [...composePrefix, 'up', '--detach', '--build', '--wait', 'api', 'frontend'], { env })
    await Promise.all([
      waitForHttp('http://127.0.0.1:18000/up'),
      waitForHttp('http://127.0.0.1:15173'),
    ])

    const playwrightCli = resolve(frontend, 'node_modules', 'playwright', 'cli.js')
    run(process.execPath, [
      playwrightCli,
      'test',
      '--config=playwright.e2e.config.ts',
    ], { cwd: frontend, env })
  } catch (error) {
    console.error(error instanceof Error ? error.message : error)
    exitCode = 1
  } finally {
    if (started) {
      try {
        run('docker', [...composePrefix, 'down', '--volumes', '--remove-orphans'], { env })
      } catch (error) {
        console.error(`Could not remove the isolated E2E Compose project: ${error instanceof Error ? error.message : error}`)
        exitCode = 1
      }
    }
  }

  process.exitCode = exitCode
}

main().catch((error) => {
  console.error(error instanceof Error ? error.message : error)
  process.exitCode = 1
})

import { spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { createServer } from 'node:net'
import { resolve } from 'node:path'

const projectName = `encore-e2e-${randomBytes(8).toString('hex')}`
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

async function allocatePorts() {
  const servers = []
  try {
    for (let i = 0; i < 3; i++) {
      const server = createServer()
      servers.push(server)
      await new Promise((resolvePromise, reject) => {
        server.once('error', reject)
        server.listen(0, '127.0.0.1', resolvePromise)
      })
    }
    return servers.map((server) => server.address().port)
  } finally {
    await Promise.all(servers.map((server) => new Promise((resolvePromise) => server.close(resolvePromise))))
  }
}

async function main() {
  const [apiPort, frontendPort, minioPort] = await allocatePorts()
  const env = {
    ...process.env,
    E2E_PROJECT_NAME: projectName,
    E2E_API_PORT: String(apiPort),
    E2E_FRONTEND_PORT: String(frontendPort),
    E2E_MINIO_PORT: String(minioPort),
    E2E_API_IMAGE: `${projectName}-api`,
    E2E_FRONTEND_IMAGE: `${projectName}-frontend`,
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
  for (const image of [env.E2E_API_IMAGE, env.E2E_FRONTEND_IMAGE]) {
    if (spawnSync('docker', ['image', 'inspect', image], { stdio: 'ignore' }).status === 0) {
      throw new Error(`E2E image [${image}] already exists; refusing to overwrite it.`)
    }
  }

  let started = false
  let exitCode = 0

  try {
    started = true
    run('docker', [...composePrefix, 'build', 'api', 'frontend'], { env })
    run('docker', [...composePrefix, 'up', '--detach', '--no-build', '--wait', 'postgres', 'minio'], { env })
    await waitForHttp(`http://127.0.0.1:${minioPort}/minio/health/ready`)

    run('docker', [...composePrefix, 'up', '--detach', '--no-build', '--wait', 'api', 'frontend'], { env })
    await Promise.all([
      waitForHttp(`http://127.0.0.1:${apiPort}/up`),
      waitForHttp(`http://127.0.0.1:${frontendPort}`),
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
    try {
      let logs = run('docker', [...composePrefix, 'logs', '--no-color', '--tail=80', 'api', 'frontend'], { env, capture: true })
      for (const secret of [env.POSTGRES_PASSWORD, env.MINIO_ROOT_PASSWORD, env.E2E_APP_KEY]) {
        logs = logs.replaceAll(secret, '[redacted]')
      }
      if (logs) console.error(logs)
    } catch (logError) {
      console.error(`Could not read E2E logs: ${logError instanceof Error ? logError.message : logError}`)
    }
  } finally {
    if (started) {
      try {
        run('docker', [...composePrefix, 'down', '--volumes', '--remove-orphans'], { env })
      } catch (error) {
        console.error(`Could not remove the isolated E2E Compose project: ${error instanceof Error ? error.message : error}`)
        exitCode = 1
      }
      for (const image of [env.E2E_API_IMAGE, env.E2E_FRONTEND_IMAGE]) {
        const inspection = spawnSync('docker', ['image', 'inspect', image], { stdio: 'ignore' })
        if (inspection.status === 0) {
          try {
            run('docker', ['image', 'rm', image])
          } catch (error) {
            console.error(`Could not remove E2E image ${image}: ${error instanceof Error ? error.message : error}`)
            exitCode = 1
          }
        }
      }
    }
  }

  process.exitCode = exitCode
}

main().catch((error) => {
  console.error(error instanceof Error ? error.message : error)
  process.exitCode = 1
})

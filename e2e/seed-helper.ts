import { execFileSync } from 'node:child_process'

export function seedEnv(): NodeJS.ProcessEnv {
  return {
    ...process.env,
    PANEL_DB_HOST: process.env.PANEL_DB_HOST || '127.0.0.1',
    PANEL_DB_NAME: process.env.PANEL_DB_NAME || 'hayos_smoke',
    PANEL_DB_USER: process.env.PANEL_DB_USER || 'root',
    PANEL_DB_PASS: process.env.PANEL_DB_PASS || '',
    E2E_USER: process.env.E2E_USER || 'e2e_admin',
    E2E_PASS: process.env.E2E_PASS || 'e2e-pass-12345',
    E2E_AUTHOR_USER: process.env.E2E_AUTHOR_USER || 'e2e_author',
    E2E_AUTHOR_PASS: process.env.E2E_AUTHOR_PASS || 'e2e-author-12345',
  }
}

export function runSeed(action: 'seed' | 'cleanup'): void {
  const php = process.env.E2E_PHP_BIN || 'php'
  execFileSync(php, ['e2e/seed.php', action], {
    cwd: process.cwd(),
    env: seedEnv(),
    stdio: 'inherit',
  })
}

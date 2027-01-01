import { spawn } from 'node:child_process'

const port = process.env.E2E_PORT || '8099'
const php = process.env.E2E_PHP_BIN || 'php'
const env = {
  ...process.env,
  PANEL_DB_HOST: process.env.PANEL_DB_HOST || '127.0.0.1',
  PANEL_DB_NAME: process.env.PANEL_DB_NAME || 'hayos_smoke',
  PANEL_DB_USER: process.env.PANEL_DB_USER || 'root',
  PANEL_DB_PASS: process.env.PANEL_DB_PASS || '',
  MINICMS_ADMIN_HOST: process.env.MINICMS_ADMIN_HOST || 'panel.localhost',
}

const child = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', 'public', 'public/router.php'], {
  cwd: process.cwd(),
  env,
  stdio: 'inherit',
})

function stop(signal) {
  if (!child.killed) child.kill(signal)
}
process.on('SIGTERM', () => stop('SIGTERM'))
process.on('SIGINT', () => stop('SIGINT'))
child.on('exit', (code) => process.exit(code ?? 0))

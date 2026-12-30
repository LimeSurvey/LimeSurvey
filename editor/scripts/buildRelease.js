/* eslint-disable no-console */
import { execSync } from 'child_process'
import { fileURLToPath } from 'url'
import path from 'path'
import fs from 'fs'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '..')
const versionFiles = ['package.json', 'package-lock.json'].map((name) => {
  const file = path.join(root, name)
  return { file, content: fs.readFileSync(file) }
})

const run = (command) => execSync(command, { cwd: root, stdio: 'inherit' })

// Keeps this process alive on Ctrl+C, so the version is restored after the build stops
process.on('SIGINT', () => {})

try {
  // The build embeds the version, so the bump comes first
  run('npm version patch --no-git-tag-version')
  run('npm run build')
} catch (error) {
  versionFiles.forEach(({ file, content }) => fs.writeFileSync(file, content))
  console.error(`Release build failed, version restored: ${error.message}`)
  process.exit(1)
}

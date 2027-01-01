import { runSeed } from './seed-helper'

export default async function globalTeardown(): Promise<void> {
  runSeed('cleanup')
}

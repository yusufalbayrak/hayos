import { runSeed } from './seed-helper'

export default async function globalSetup(): Promise<void> {
  runSeed('seed')
}

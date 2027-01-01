import { describe, expect, test } from 'vitest'
import { dismissOnboarding, isOnboardingStepDone, ONBOARDING_KEY, readOnboarding, toggleOnboardingStep, writeOnboarding } from '../onboarding'

function fakeStorage(initial: Record<string, string> = {}) {
  const data = { ...initial }
  return {
    data,
    getItem(key: string) { return data[key] ?? null },
    setItem(key: string, value: string) { data[key] = value },
  }
}

describe('dashboard onboarding helpers', () => {
  test('bos depolamada varsayilan durum doner', () => {
    expect(readOnboarding(fakeStorage())).toEqual({ done: [], dismissed: false })
  })
  test('bozuk JSON ve yanlis tipler guvenle temizlenir', () => {
    expect(readOnboarding(fakeStorage({ [ONBOARDING_KEY]: '{bozuk' }))).toEqual({ done: [], dismissed: false })
    expect(readOnboarding(fakeStorage({ [ONBOARDING_KEY]: JSON.stringify({ done: [1, 'tema', 'tema'], dismissed: 'evet' }) }))).toEqual({ done: ['tema'], dismissed: false })
  })
  test('adim isaretleme ac/kapa yapar ve depolamaya yazar', () => {
    const storage = fakeStorage()
    const first = toggleOnboardingStep(readOnboarding(storage), 'tema')
    writeOnboarding(first, storage)
    expect(readOnboarding(storage).done).toEqual(['tema'])
    expect(isOnboardingStepDone(first, 'tema')).toBe(true)
    const second = toggleOnboardingStep(first, 'tema')
    expect(second.done).toEqual([])
  })
  test('otomatik tamamlanma ve gizleme durumu korunur', () => {
    const state = dismissOnboarding({ done: [], dismissed: false })
    expect(state.dismissed).toBe(true)
    expect(isOnboardingStepDone(state, 'post', true)).toBe(true)
  })
})

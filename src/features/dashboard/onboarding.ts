export const ONBOARDING_KEY = 'hayos:onboarding:v1'

export type OnboardingState = {
  done: string[]
  dismissed: boolean
}

const EMPTY: OnboardingState = { done: [], dismissed: false }

type StorageLike = Pick<Storage, 'getItem'>

export function readOnboarding(storage?: StorageLike): OnboardingState {
  const store = storage ?? (typeof window !== 'undefined' ? window.localStorage : undefined)
  if (!store) return { ...EMPTY }
  try {
    const raw = store.getItem(ONBOARDING_KEY)
    if (!raw) return { ...EMPTY }
    const parsed: unknown = JSON.parse(raw)
    if (!parsed || typeof parsed !== 'object') return { ...EMPTY }
    const data = parsed as { done?: unknown; dismissed?: unknown }
    const done = Array.isArray(data.done) ? data.done.filter((item): item is string => typeof item === 'string').slice(0, 20) : []
    return { done: [...new Set(done)], dismissed: data.dismissed === true }
  } catch {
    return { ...EMPTY }
  }
}

export function writeOnboarding(state: OnboardingState, storage?: Pick<Storage, 'setItem'>): void {
  const store = storage ?? (typeof window !== 'undefined' ? window.localStorage : undefined)
  if (!store) return
  try {
    store.setItem(ONBOARDING_KEY, JSON.stringify(state))
  } catch {
    // Depolama kapalıysa (gizli mod/kota) akış sessizce devam eder.
  }
}

export function toggleOnboardingStep(state: OnboardingState, id: string): OnboardingState {
  const done = state.done.includes(id) ? state.done.filter((item) => item !== id) : [...state.done, id]
  return { ...state, done }
}

export function dismissOnboarding(state: OnboardingState): OnboardingState {
  return { ...state, dismissed: true }
}

export function isOnboardingStepDone(state: OnboardingState, id: string, autoDone = false): boolean {
  return autoDone || state.done.includes(id)
}

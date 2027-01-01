// Panel dili ( Turkce / Ingilizce ): modul duzeyinde sozluk + basit depo.
// Kullanim: metinler `pt('anahtar')` ile okunur; dil degisince kok bilesen
// yeniden kurulur (AppProviders ici PanelLangRoot), tum panel guncellenir.
// Sunucu mesajlari (API hatalari) bu kapsamin disindadir, Turkce kalir.
import { Fragment, useEffect, useReducer } from 'react'
import { TR, EN } from './i18n-dict'

export type PanelLang = 'tr' | 'en'

const STORE_KEY = 'hayos-panel-lang'

function initialLang(): PanelLang {
  try {
    return window.localStorage.getItem(STORE_KEY) === 'en' ? 'en' : 'tr'
  } catch {
    return 'tr'
  }
}

let lang: PanelLang = typeof window === 'undefined' ? 'tr' : initialLang()
const listeners = new Set<() => void>()

export function getPanelLang(): PanelLang {
  return lang
}

export function setPanelLang(next: PanelLang): void {
  if (lang === next) return
  lang = next
  try {
    window.localStorage.setItem(STORE_KEY, next)
  } catch {
    /* yoksay */
  }
  listeners.forEach((fn) => fn())
}

export function onPanelLangChange(fn: () => void): () => void {
  listeners.add(fn)
  return () => {
    listeners.delete(fn)
  }
}

/** Sozluk okuma: eksik anahtar Turkceye, o da yoksa anahtarin kendisine duser. */
export function pt(key: string, params?: Record<string, string | number>): string {
  const dict = lang === 'en' ? EN : TR
  let s = dict[key] ?? TR[key] ?? key
  if (params) {
    for (const [k, v] of Object.entries(params)) s = s.split(`{${k}}`).join(String(v))
  }
  return s
}

/** Dil degisiminde agaci yeniden kurar + belge dilini gunceller. */
export function PanelLangRoot({ children }: { children: React.ReactNode }) {
  const [, force] = useReducer((x: number) => x + 1, 0)
  useEffect(() => onPanelLangChange(force), [])
  useEffect(() => {
    document.documentElement.lang = lang
  }, [lang])
  return <Fragment key={lang}>{children}</Fragment>
}

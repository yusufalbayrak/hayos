import { describe, expect, test } from 'vitest'
import { findMatches, findTagPair } from '../code-editor-find'

describe('code-editor find helpers', () => {
  test('findMatches buyuk/kucuk harf ve Turkce indeksleri korur', () => {
    const code = 'İstanbul istanbul ISTANBUL'
    expect(findMatches(code, 'istanbul', false).map((m) => code.slice(m.start, m.end))).toEqual(['istanbul', 'ISTANBUL'])
    const exact = findMatches(code, 'İstanbul', true)
    expect(exact).toHaveLength(1)
    expect(code.slice(exact[0].start, exact[0].end)).toBe('İstanbul')
    expect(findMatches(code, '', false)).toEqual([])
  })

  test('findMatches bos sorgu ve eslesmeyeni guvenle dondurur', () => {
    expect(findMatches('<div></div>', 'yok', false)).toEqual([])
    expect(findMatches('<div></div>', '<div>', true)[0]).toEqual({ start: 0, end: 5 })
  })

  test('findTagPair acilis ve kapanis etiketini bulur', () => {
    const code = '<div><span>a</span><div>b</div></div>'
    const pair = findTagPair(code, code.indexOf('<span>') + 2)
    expect(pair).not.toBeNull()
    expect(code.slice(pair!.open.start, pair!.open.end)).toBe('<span>')
    expect(code.slice(pair!.close.start, pair!.close.end)).toBe('</span>')
  })

  test('findTagPair void etiket ve yorumda null doner', () => {
    expect(findTagPair('<br>', 1)).toBeNull()
    expect(findTagPair('<!-- <div> -->', 8)).toBeNull()
  })
})

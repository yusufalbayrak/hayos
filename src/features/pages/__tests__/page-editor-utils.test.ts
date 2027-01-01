import { describe, expect, it } from 'vitest'
import { toFaqItems, toFaqTuple } from '../page-editor-utils'

describe('page editor SSS yardimcilari (brif on doldurma)', () => {
  it('cevabi bos on doldurulan sorulari duzenleyiciye yukler', () => {
    const items = toFaqItems([['X nedir?', ''], ['Y nasil?', 'Cevap'], ['', 'cevapsiz']] as never)
    expect(items.map((i) => i.q)).toEqual(['X nedir?', 'Y nasil?'])
    expect(items[0].a).toBe('')
    expect(items[1].a).toBe('Cevap')
  })

  it('kaydederken yarim SSS satirlarini korur, bos soruyu atar', () => {
    const tuples = toFaqTuple([
      { _uid: '1', q: 'X nedir?', a: '' },
      { _uid: '2', q: 'Y nasil?', a: ' C ' },
      { _uid: '3', q: '   ', a: 'cevap' },
    ])
    expect(tuples).toEqual([['X nedir?', ''], ['Y nasil?', 'C']])
  })
})

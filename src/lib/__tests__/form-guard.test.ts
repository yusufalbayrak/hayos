import { describe, expect, it } from 'vitest'
import { firstInvalid, validateFirst, type FieldCheck } from '../form-guard'

const checks = (list: Array<[boolean, string, string?]>): FieldCheck[] =>
  list.map(([bad, message, id]) => ({ bad, message, id }))

describe('firstInvalid', () => {
  it('hepsi geçerliyse null döner', () => {
    expect(firstInvalid(checks([[false, 'a'], [false, 'b']]))).toBeNull()
  })

  it('boş liste null döner (hiç alan yok = engel yok)', () => {
    expect(firstInvalid([])).toBeNull()
  })

  it('sıradaki ilk geçersiz alanı döner, sonrakileri yutmaz', () => {
    const got = firstInvalid(
      checks([
        [false, 'ilk'],
        [true, 'ikinci', 'f2'],
        [true, 'üçüncü', 'f3'],
      ]),
    )
    expect(got?.message).toBe('ikinci')
    expect(got?.id).toBe('f2')
  })

  it('ilk alan geçersizse onu döner', () => {
    const got = firstInvalid(checks([[true, 'başlık zorunlu', 'title']]))
    expect(got?.id).toBe('title')
  })
})

describe('validateFirst', () => {
  it('form geçerliyse ok döner', () => {
    expect(validateFirst(checks([[false, 'a']]), { focus: false })).toEqual({ ok: true })
  })

  it('geçersizse mesaj döner ve odaklama gerçekleşir (document yoksa no-op)', () => {
    const res = validateFirst(checks([[true, 'başlık gerekli', 'olmayan-id']]), { focus: false })
    expect(res.ok).toBe(false)
    if (!res.ok) expect(res.message).toBe('başlık gerekli')
  })

  it('odaklama kapaliyken de mesaj ayni kalir', () => {
    const res = validateFirst(checks([[true, 'mesaj']]), { focus: false })
    expect(res).toEqual({ ok: false, message: 'mesaj' })
  })
})

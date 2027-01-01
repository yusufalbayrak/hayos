import { describe, expect, it } from 'vitest'
import { MAX_RULES, prepareRows, ruleError } from '../redirects-page'

describe('ruleError', () => {
  it('bos satiri hata saymaz (kullanici yeni satir eklemistir)', () => {
    expect(ruleError({ from: '', to: '' })).toBeNull()
  })

  it(' dogru kurali gecerli sayar', () => {
    expect(ruleError({ from: '/eski/', to: '/yeni' })).toBeNull()
  })

  it('hedef https URL olabilir', () => {
    expect(ruleError({ from: '/eski', to: 'https://ornek.com/x' })).toBeNull()
  })

  it('kaynak / ile baslamali', () => {
    expect(ruleError({ from: 'eski', to: '/yeni' })).not.toBeNull()
  })

  it('kaynak ana sayfa olamaz', () => {
    expect(ruleError({ from: '/', to: '/yeni' })).not.toBeNull()
  })

  it('hedef gecersiz scheme reddedilir', () => {
    expect(ruleError({ from: '/eski', to: 'ftp://x' })).not.toBeNull()
  })

  it('kaynak ve hedef ayni olamaz (kusaf oburma)', () => {
    expect(ruleError({ from: '/ayni', to: '/ayni' })).not.toBeNull()
  })

  it('bosluklar tirnatilir, "/x/" hala gecerli', () => {
    expect(ruleError({ from: '  /x/  ', to: '  /y  ' })).toBeNull()
  })
})

describe('prepareRows', () => {
  it('bos satirlari atar', () => {
    const { clean, errorIndex } = prepareRows([
      { from: '/a', to: '/b' },
      { from: '', to: '' },
    ])
    expect(errorIndex).toBe(-1)
    expect(clean).toEqual([{ from: '/a', to: '/b' }])
  })

  it('hatali satirin indeksini dondurur ve oncesekileri tasir', () => {
    const { clean, errorIndex } = prepareRows([
      { from: '/a', to: '/b' },
      { from: 'kotu', to: '/c' },
    ])
    expect(errorIndex).toBe(1)
    expect(clean).toHaveLength(1)
  })

  it('tirnatilmis degerler gonderilir', () => {
    const { clean } = prepareRows([{ from: '  /a  ', to: '  /b  ' }])
    expect(clean).toEqual([{ from: '/a', to: '/b' }])
  })
})

describe('sinir', () => {
  it('API ile ayni ust sinir (200)', () => {
    expect(MAX_RULES).toBe(200)
  })
})

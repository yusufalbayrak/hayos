import { describe, expect, it } from 'vitest'
import { locationError } from '../locations-page'

const base = {
  name: 'Şenol Optik Antakya',
  slug: 'antakya',
  street: 'Atatürk Cd. No:1',
  locality: 'Antakya',
  region: 'Hatay',
  postal_code: '31000',
  country: 'TR',
  lat: '36.2',
  lng: '36.16',
  phone: '0326 111 22 33',
  email: '',
  opening_hours: 'Pzt-Cum 08:00-18:00',
  is_primary: false,
  active: true,
  sort_order: '0',
}

describe('locationError', () => {
  it('gecerli sube hatasiz', () => {
    expect(locationError(base)).toBeNull()
  })

  it('ad zorunlu', () => {
    expect(locationError({ ...base, name: '  ' })).not.toBeNull()
  })

  it('bos slug kabul (sunucu addan uretir)', () => {
    expect(locationError({ ...base, slug: '' })).toBeNull()
  })

  it('buyuk harfli slug sunucuya kucultulup gider; kucultulunce gecerli', () => {
    // Sunucu trim+lower yapar; istemci de lower karsilastirir.
    expect(locationError({ ...base, slug: 'Antakya-Sube' })).toBeNull()
  })

  it('gecersiz slug reddedilir', () => {
    expect(locationError({ ...base, slug: 'antakya sube!' })).not.toBeNull()
  })

  it('ulke kodu iki harf olmali', () => {
    expect(locationError({ ...base, country: 'TUR' })).not.toBeNull()
    expect(locationError({ ...base, country: 'tr' })).toBeNull()
    expect(locationError({ ...base, country: '' })).toBeNull()
  })

  it('aralik disi koordinat reddedilir', () => {
    expect(locationError({ ...base, lat: '999' })).not.toBeNull()
    expect(locationError({ ...base, lng: '-181' })).not.toBeNull()
  })

  it('bozuk e-posta reddedilir, bos kabul', () => {
    expect(locationError({ ...base, email: 'bozuk@' })).not.toBeNull()
    expect(locationError({ ...base, email: 'info@ornek.com' })).toBeNull()
  })
})

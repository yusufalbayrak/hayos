/**
 * Form koruma yardımcıları.
 *
 * NEDEN: panelde butonlar `disabled={!formOk || isPending}` biçiminde
 * kapatılıyordu. `isPending` doğru (çoğaltma engeli), ama doğrulama
 * kısmı ZARARLI: kullanıcı butona basıyor, hiçbir şey olmuyor, hangi
 * alanın hatalı olduğu ekranda görünmüyor. Parola değiştirme ekranında
 * birebir yaşandı; orada çözüm "buton her zaman tıklanabilir olsun,
 * tıklanınca geri bildirim gelsin" olarak verildi.
 *
 * Bu modül o despansın tekrar kullanılabilir halidir:
 *   1) formOk hesabı tek yerde toplanır,
 *   2) ilk geçersiz alan mesajı + hedef element id'si döner,
 *   3) çağıran kod mesajı bildirir, alanı odaklar.
 *
 * React bağımlılığı yok (test edilebilir).
 */

export type FieldCheck = {
  /** true ise alan geçersiz */
  bad: boolean
  /** Kullanıcıya gösterilecek tek cümlelik açıklama */
  message: string
  /** Odaklanılacak elementin id'si (opsiyonel) */
  id?: string
}

/** İlk geçersiz alanı döner; hepsi geçerliyse null. */
export function firstInvalid(checks: ReadonlyArray<FieldCheck>): FieldCheck | null {
  for (const c of checks) {
    if (c.bad) return c
  }
  return null
}

/**
 * Ekranda bir elementi bulup odaklar ve görünür alana getirir.
 * Element yoksa sessizce no-op (flex/grid düzenlerinde ID kaybolabilir).
 */
export function focusField(id?: string): void {
  if (!id) return
  if (typeof document === 'undefined') return
  const el = document.getElementById(id)
  if (!el) return
  try {
    el.scrollIntoView({ block: 'center', behavior: 'smooth' })
  } catch {
    // scrollIntoView desteklenmiyorsa zorlamayız
  }
  if (el instanceof HTMLElement) el.focus({ preventScroll: true })
}

/**
 * Bir form gönderimini korur: geçersiz alansa false döner ve alanı
 * odaklar; çağıran kod yalnızca bildirim metnini gösterir.
 */
export function validateFirst(
  checks: ReadonlyArray<FieldCheck>,
  opts: { focus?: boolean } = {},
): { ok: true } | { ok: false; message: string } {
  const bad = firstInvalid(checks)
  if (!bad) return { ok: true }
  if (opts.focus !== false) focusField(bad.id)
  return { ok: false, message: bad.message }
}

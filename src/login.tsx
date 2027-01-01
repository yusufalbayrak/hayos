import { StrictMode, useState } from 'react'
import { createRoot } from 'react-dom/client'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { ThemeProvider } from 'next-themes'
import './login.css'
import { pt } from '@/lib/i18n'

const loginSchema = z.object({
  username: z.string().trim().min(1, pt('kullanici_adi_zorunludur')),
  password: z.string().min(1, pt('sifre_zorunludur')),
  totp: z.string().regex(/^\d{6}$/, pt('6_haneli_dogrulama_kodunu_girin')).optional().or(z.literal('')),
})
type LoginValues = z.infer<typeof loginSchema>

function loginMessage(status: number, code: string): string {
  if (status === 429 || code === 'locked') return pt('cok_fazla_deneme_yapildi_lutfen_daha_son')
  if (code === 'totp_required' || code === 'totp') return pt('iki_faktorlu_dogrulama_kodu_gerekli_veya')
  return pt('kullanici_adi_veya_sifre_hatali')
}

function LoginApp() {
  const [totpRequired, setTotpRequired] = useState(false)
  const [serverError, setServerError] = useState('')
  const [mode, setMode] = useState<'login' | 'forgot' | 'reset'>('login')
  const [forgotName, setForgotName] = useState('')
  const [forgotSent, setForgotSent] = useState(false)
  const [resetToken, setResetToken] = useState('')
  const [resetPassword, setResetPassword] = useState('')
  const [resetDone, setResetDone] = useState(false)
  const [busy, setBusy] = useState(false)
  const form = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { username: '', password: '', totp: '' },
  })

  async function submit(values: LoginValues): Promise<void> {
    setServerError('')
    try {
      const response = await fetch('/admin/api/auth_login.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(values),
      })
      const body = await response.json() as { ok?: boolean; error?: string }
      if (!response.ok || body.ok !== true) {
        const code = body.error ?? 'auth'
        setTotpRequired(code === 'totp_required' || code === 'totp')
        setServerError(loginMessage(response.status, code))
        return
      }
      window.location.assign('/admin/')
    } catch {
      setServerError(pt('sunucuya_ulasilamadi_baglantinizi_kontro'))
    }
  }

  async function submitForgot(e: React.FormEvent): Promise<void> {
    e.preventDefault()
    if (!forgotName.trim()) {
      setServerError(pt('kullanici_adinizi_girin'))
      return
    }
    setServerError('')
    setBusy(true)
    try {
      const response = await fetch('/admin/api/auth_forgot.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ username: forgotName.trim() }),
      })
      if (!response.ok) {
        setServerError(pt('istek_alinamadi_daha_sonra_tekrar_deneyi'))
        return
      }
      setForgotSent(true)
    } catch {
      setServerError(pt('sunucuya_ulasilamadi_baglantinizi_kontro'))
    } finally {
      setBusy(false)
    }
  }

  async function submitReset(e: React.FormEvent): Promise<void> {
    e.preventDefault()
    const token = resetToken.trim().toLowerCase()
    if (!/^[a-f0-9]{64}$/.test(token)) {
      setServerError(pt('jeton_64_karakter_hex_olmali'))
      return
    }
    if (resetPassword.length < 12) {
      setServerError(pt('yeni_parola_en_az_12_karakter_olmali'))
      return
    }
    setServerError('')
    setBusy(true)
    try {
      const response = await fetch('/admin/api/auth_reset.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ token, password: resetPassword }),
      })
      const body = await response.json() as { ok?: boolean; error?: string }
      if (!response.ok || body.ok !== true) {
        setServerError(body.error === 'token' ? pt('jeton_gecersiz_kullanilmis_ya_da_suresi') : 'Parola belirlenemedi.')
        return
      }
      setResetDone(true)
    } catch {
      setServerError(pt('sunucuya_ulasilamadi_baglantinizi_kontro'))
    } finally {
      setBusy(false)
    }
  }

  function backToLogin(): void {
    setMode('login'); setServerError(''); setForgotSent(false); setResetDone(false)
  }

  return (
    <main className="login-page">
      <div className="login-logo">
        <span className="login-logo-icon">H</span>
        HayOS
      </div>
      <div className="login-card" aria-labelledby="login-title">
        <h1 id="login-title" className="title">{mode === 'login' ? pt('hesabiniza_giris_yapin') : mode === 'forgot' ? pt('parolayi_sifirlayin') : 'Yeni parola belirleyin'}</h1>
        <p className="subtitle">{mode === 'login' ? pt('giris_yapmak_icin_e_posta_adresinizi_gir') : mode === 'forgot' ? pt('kullanici_adinizi_girin_sifirlama_jetonu') : pt('jetonunuzu_ve_yeni_parolanizi_girin')}</p>

        {mode === 'login' ? (
        <form onSubmit={form.handleSubmit(submit)} noValidate>
          <div className="field-group tight">
            <div className="label-row">
              <label htmlFor="username">{pt('kullanici_adi_veya_e_posta')}</label>
            </div>
            <input
              id="username"
              type="text"
              autoComplete="username"
              disabled={form.formState.isSubmitting}
              {...form.register('username')}
            />
            {form.formState.errors.username ? (
              <p className="field-error" role="alert">
                {form.formState.errors.username.message}
              </p>
            ) : null}
          </div>

          <div className="field-group">
            <div className="label-row">
              <label htmlFor="password">{pt('sifre')}</label>
            </div>
            <input
              id="password"
              type="password"
              autoComplete="current-password"
              disabled={form.formState.isSubmitting}
              {...form.register('password')}
            />
            {form.formState.errors.password ? (
              <p className="field-error" role="alert">
                {form.formState.errors.password.message}
              </p>
            ) : null}
            <div className="forgot-row">
              <button type="button" className="forgot forgot-btn" onClick={() => { setMode('forgot'); setServerError('') }}>{pt('sifrenizi_mi_unuttunuz')}</button>
            </div>
          </div>

          {totpRequired ? (
            <div className="field-group">
              <div className="label-row">
                <label htmlFor="totp">{pt('iki_faktorlu_kod')}</label>
              </div>
              <input
                id="totp"
                inputMode="numeric"
                autoComplete="one-time-code"
                maxLength={6}
                placeholder="000000"
                disabled={form.formState.isSubmitting}
                {...form.register('totp')}
              />
              {form.formState.errors.totp ? (
                <p className="field-error" role="alert">
                  {form.formState.errors.totp.message}
                </p>
              ) : null}
            </div>
          ) : null}

          {serverError ? (
            <div className="field-group">
              <p className="server-error" role="alert">
                {serverError}
              </p>
            </div>
          ) : null}

          <div className="actions">
            <button
              className="primary"
              type="submit"
              disabled={form.formState.isSubmitting}
            >
              {form.formState.isSubmitting ? pt('giris_yapiliyor') : pt('giris_yap')}
            </button>
          </div>
        </form>
        ) : null}
        {mode === 'forgot' ? (
        <form onSubmit={submitForgot} noValidate>
          {forgotSent ? (
            <div className="field-group">
              <p className="server-ok" role="status">{pt('istek_alindi_hesap_varsa_sifirlama_jeton')}</p>
            </div>
          ) : (
            <div className="field-group">
              <div className="label-row">
                <label htmlFor="forgot-username">{pt('kullanici_adi')}</label>
              </div>
              <input
                id="forgot-username"
                autoComplete="username"
                disabled={busy}
                value={forgotName}
                onChange={(e) => setForgotName(e.target.value)}
              />
            </div>
          )}
          {serverError ? (
            <div className="field-group">
              <p className="server-error" role="alert">
                {serverError}
              </p>
            </div>
          ) : null}
          <div className="actions">
            {forgotSent ? (
              <button className="primary" type="button" onClick={() => { setMode('reset'); setServerError('') }}>
                Jetonu Gir
              </button>
            ) : (
              <button className="primary" type="submit" disabled={busy}>
                {busy ? pt('gonderiliyor') : pt('sifirlama_istegi_gonder')}
              </button>
            )}
            <button className="link-btn" type="button" onClick={backToLogin}>{pt('girise_don')}</button>
          </div>
        </form>
        ) : null}
        {mode === 'reset' ? (
        <form onSubmit={submitReset} noValidate>
          {resetDone ? (
            <div className="field-group">
              <p className="server-ok" role="status">{pt('parolaniz_guncellendi_yeni_parolanizla_g')}</p>
            </div>
          ) : (
            <>
              <div className="field-group">
                <div className="label-row">
                  <label htmlFor="reset-token">{pt('sifirlama_jetonu')}</label>
                </div>
                <input
                  id="reset-token"
                  autoComplete="off"
                  placeholder={pt("64_karakter")}
                  className="mono"
                  disabled={busy}
                  value={resetToken}
                  onChange={(e) => setResetToken(e.target.value)}
                />
              </div>
              <div className="field-group">
                <div className="label-row">
                  <label htmlFor="reset-password">{pt('yeni_parola')}</label>
                </div>
                <input
                  id="reset-password"
                  type="password"
                  autoComplete="new-password"
                  aria-describedby="reset-password-help"
                  disabled={busy}
                  value={resetPassword}
                  onChange={(e) => setResetPassword(e.target.value)}
                />
                <p id="reset-password-help" className="hint">En az 12 karakter</p>
              </div>
            </>
          )}
          {serverError ? (
            <div className="field-group">
              <p className="server-error" role="alert">
                {serverError}
              </p>
            </div>
          ) : null}
          <div className="actions">
            {resetDone ? (
              <button className="primary" type="button" onClick={backToLogin}>{pt('girise_don')}</button>
            ) : (
              <button className="primary" type="submit" disabled={busy}>
                {busy ? 'Kaydediliyor…' : pt('parolayi_belirle')}
              </button>
            )}
            {resetDone ? null : (
              <button className="link-btn" type="button" onClick={backToLogin}>{pt('girise_don')}</button>
            )}
          </div>
        </form>
        ) : null}
      </div>
    </main>
  )
}

const root = document.getElementById('hayos-login')
if (root) {
  createRoot(root).render(
    <StrictMode>
      <ThemeProvider attribute="data-mode" defaultTheme="dark" enableSystem={false} storageKey="hayos-admin-theme-v2">
        <LoginApp />
      </ThemeProvider>
    </StrictMode>,
  )
}

import { useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Check, CircleAlert, CircleCheck, Copy, KeyRound, ShieldCheck } from 'lucide-react'
import { api } from '@/lib/api/client'
import type { AdminUser } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { panelLocale } from '@/lib/format-date'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

/** Sunucu hata kodunu okunur mesaja cevirir: fail() yanitinda message yok,
 *  o yuzden api istemcisi "islem tamamlanamadi" diyor ve kisi hangi alani
 *  duzeltecegini bilemiyor. */
function passwordErrorMessage(error: Error): string {
  const code = (error as { code?: string }).code
  if (code === 'wrong') return pt('mevcut_parola_hatali')
  if (code === 'weak') return pt('parola_en_az_12_karakter_olmali')
  return error.message
}

export default function SecurityPage() {
  const me = useQuery({ queryKey: ['auth', 'me'], queryFn: () => api.get<{ admin: AdminUser }>('auth_me.php').then((r) => r.admin) })
  const totp = useQuery({ queryKey: ['totp'], queryFn: () => api.get<{ enabled: boolean }>('totp.php?action=status') })
  const [oldPassword, setOldPassword] = useState('')
  const [nextPassword, setNextPassword] = useState('')
  const [code, setCode] = useState('')
  const [setupSecret, setSetupSecret] = useState<string | null>(null)
  // Parola degisiminin kalici onayi: toast 4 saniyede kayboluyordu, kullanici
  // islem olup olmadigini bilemiyordu. Bu satir sayfa yenilenene kadar durur.
  const [changedAt, setChangedAt] = useState<string | null>(null)
  // Buton artik disabled degil: autofill durumunda alanlar dolu gorunup React
  // state'i bos kalabiliyor, disabled buton sessizce olu kalıyordu ve kisi
  // hicbir geri bildirim almiyordu. Her tiklama bir sonuc uretir.
  const [formError, setFormError] = useState('')
  const password = useMutation({
    mutationFn: () => api.post('auth_passwd.php', { old: oldPassword, next: nextPassword }),
    onSuccess: () => {
      setOldPassword(''); setNextPassword('')
      setChangedAt(new Date().toLocaleTimeString(panelLocale(), { hour: '2-digit', minute: '2-digit' }))
      toast.success(pt('parola_degistirildi'))
    },
    onError: (error: Error) => toast.error(passwordErrorMessage(error)),
  })
  // Butona her tiklamada bir sonuc ciksin diye on-dogrulama burada yapilir;
  // buton disabled tutulmuyor (bkz. ustteki yorum).
  function submitPassword(): void {
    setFormError('')
    setChangedAt(null)
    if (oldPassword === '') { setFormError(pt('mevcut_parola_zorunlu')); return }
    if (nextPassword.length < 12) { setFormError(pt('parola_en_az_12_karakter_olmali')); return }
    password.mutate()
  }
  const passwordMessage = formError || (password.error ? passwordErrorMessage(password.error) : '')
  const setup = useMutation({
    mutationFn: () => api.post<{ otpauth: string }>('totp.php?action=setup', {}),
    onSuccess: (data) => { setSetupSecret(data.otpauth); toast.success(pt('kurulum_anahtari_olusturuldu')) },
    onError: (error: Error) => toast.error(error.message),
  })
  const verify = useMutation({
    mutationFn: () => api.post('totp.php?action=verify', { code }),
    onSuccess: () => { setCode(''); setSetupSecret(null); setup.reset(); toast.success(pt('iki_faktorlu_dogrulama_etkinlestirildi')); void totp.refetch() },
    onError: (error: Error) => toast.error(error.message),
  })
  const disable = useMutation({
    mutationFn: () => api.post('totp.php?action=disable', {}),
    onSuccess: () => { toast.success(pt('iki_faktorlu_dogrulama_kapatildi')); void totp.refetch() },
    onError: (error: Error) => toast.error(error.message),
  })
  if (me.isLoading || totp.isLoading) return <PageBody><LoadingState /></PageBody>
  if (me.error || totp.error) return <PageBody><ErrorState error={(me.error ?? totp.error) as Error} retry={() => { void me.refetch(); void totp.refetch() }} /></PageBody>
  return (
    <PageBody>
      <PageHeader title={pt("hesap_ve_guvenlik")} />
      <div className="grid gap-[13px] lg:grid-cols-2">
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('hesap')}</CardTitle><CardDescription>{pt('sec_active_admin', { ad: me.data?.username ?? '' })}</CardDescription></CardHeader>
          <CardContent className="space-y-4">
            <div className="space-y-2">
              <Label htmlFor="old-password">{pt('mevcut_parola')}</Label>
              <Input id="old-password" type="password" value={oldPassword} onChange={(event) => setOldPassword(event.target.value)} autoComplete="current-password" />
            </div>
            <div className="space-y-2">
              <Label htmlFor="next-password">{pt('yeni_parola')}</Label>
              <Input id="next-password" type="password" value={nextPassword} onChange={(event) => setNextPassword(event.target.value)} autoComplete="new-password" aria-describedby="next-password-help" />
              <p id="next-password-help" aria-live="polite" className={nextPassword.length > 0 && nextPassword.length < 12 ? 'text-xs text-destructive' : 'text-xs text-muted-foreground'}>
                {pt('en_az_12_karakter')}
                {nextPassword.length > 0 ? ` · ${nextPassword.length}/12` : ''}
              </p>
            </div>
            <Button onClick={submitPassword} disabled={password.isPending}>
              <KeyRound aria-hidden="true" />{pt('parolayi_degistir')}</Button>
            {passwordMessage ? (
              <p role="alert" className="flex items-start gap-2 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive">
                <CircleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                <span>{passwordMessage}</span>
              </p>
            ) : changedAt ? (
              <p role="status" className="flex items-center gap-2 rounded-md border border-primary/30 bg-primary/10 px-3 py-2 text-sm text-primary">
                <CircleCheck aria-hidden="true" className="size-4 shrink-0" />
                <span>{pt('parola_degistirildi')}</span>
                <span className="text-muted-foreground">{changedAt}</span>
              </p>
            ) : null}
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('iki_faktorlu_dogrulama')}</CardTitle><CardDescription>{totp.data?.enabled ? 'Etkin durumda.' : pt('henuz_etkin_degil')}</CardDescription></CardHeader>
          <CardContent className="space-y-4">
            {totp.data?.enabled ? (
              <div className="flex items-center justify-between gap-4">
                <p className="flex items-center gap-2 text-sm text-primary"><ShieldCheck className="size-4" />{pt('hesabiniz_iki_faktorlu_dogrulama_ile_kor')}</p>
                <AlertDialog>
                  <AlertDialogTrigger asChild><Button variant="outline" disabled={disable.isPending}>{pt('dogrulamayi_kapat')}</Button></AlertDialogTrigger>
                  <AlertDialogContent>
                    <AlertDialogHeader><AlertDialogTitle>{pt('iki_faktorlu_dogrulamayi_kapat')}</AlertDialogTitle><AlertDialogDescription>{pt('bu_hesabinizi_yalnizca_parolayla_korunur')}</AlertDialogDescription></AlertDialogHeader>
                    <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction onClick={() => disable.mutate()}>{pt('evet_kapat')}</AlertDialogAction></AlertDialogFooter>
                  </AlertDialogContent>
                </AlertDialog>
              </div>
            ) : (
              <>
                <Button variant="outline" onClick={() => setup.mutate()} disabled={setup.isPending}><ShieldCheck aria-hidden="true" />{pt('kurulum_anahtarini_olustur')}</Button>
                {setup.data || setupSecret ? (
                  <div className="space-y-2">
                    <Label>{pt('kurulum_anahtari')}</Label>
                    <div className="rounded-md border border-border bg-muted p-3">
                      <p className="break-all font-mono text-xs text-muted-foreground">{setup.data?.otpauth ?? setupSecret}</p>
                    </div>
                    <Button type="button" variant="ghost" size="sm" onClick={() => { void navigator.clipboard.writeText(setup.data?.otpauth ?? setupSecret ?? ''); toast.success(pt('anahtar_panoya_kopyalandi')) }}>
                      <Copy aria-hidden="true" />Kopyala
                    </Button>
                    <p className="text-xs text-muted-foreground">{pt('bu_adresi_dogrulama_uygulamaniza_or_goog')}</p>
                  </div>
                ) : null}
                <div className="space-y-2">
                  <Label htmlFor="totp-code">{pt('dogrulama_kodu')}</Label>
                  <Input id="totp-code" inputMode="numeric" maxLength={6} value={code} onChange={(event) => setCode(event.target.value.replace(/\D/g, ''))} />
                </div>
                <Button onClick={() => { const g = validateFirst([{ bad: code.trim().length !== 6, message: pt('yeni_parola_gerekli'), id: 'totp-code' }]); if (!g.ok) { toast.error(g.message); return } verify.mutate() }} disabled={verify.isPending}><Check aria-hidden="true" />{pt('dogrula_ve_etkinlestir')}</Button>
              </>
            )}
          </CardContent>
        </Card>
      </div>
    </PageBody>
  )
}
import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Mail, Send, ShieldAlert } from 'lucide-react'
import { api } from '@/lib/api/client'
import type { AdminUser } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

export default function MailPage() {
  const me = useQuery({ queryKey: ['auth', 'me'], queryFn: () => api.get<{ admin: AdminUser }>('auth_me.php').then((r) => r.admin) })
  if (me.isLoading) return <PageBody><LoadingState /></PageBody>
  if (me.error) return <PageBody><ErrorState error={me.error as Error} retry={() => void me.refetch()} /></PageBody>
  if (me.data?.role !== 'admin') {
    return (
      <PageBody>
        <PageHeader title={pt('mail')} />
        <div className="flex items-center gap-3 rounded-lg border border-border p-4 text-sm text-muted-foreground"><ShieldAlert className="size-5 shrink-0" aria-hidden="true" />{pt('mail_yetkin_yok')}</div>
      </PageBody>
    )
  }
  return (
    <PageBody>
      <PageHeader title={pt('mail')} />
      <div className="grid gap-[13px]">
        <SmtpCard />
        <TestSendCard />
      </div>
    </PageBody>
  )
}

function SmtpCard() {
  const client = useQueryClient()
  const smtp = useQuery({
    queryKey: ['settings', 'smtp'],
    queryFn: () => api.get<{ settings: Record<string, string> }>('settings_get.php').then((r) => r.settings),
  })
  const [host, setHost] = useState('')
  const [port, setPort] = useState('587')
  const [user, setUser] = useState('')
  const [pass, setPass] = useState('')
  const [from, setFrom] = useState('')
  const [loaded, setLoaded] = useState(false)
  useEffect(() => {
    if (smtp.data && !loaded) {
      setHost(smtp.data.smtp_host ?? ''); setPort(smtp.data.smtp_port ?? '587'); setUser(smtp.data.smtp_user ?? ''); setFrom(smtp.data.smtp_from ?? ''); setLoaded(true)
    }
  }, [smtp.data, loaded])
  const save = useMutation({
    mutationFn: () => api.post('settings_save.php', { smtp_host: host.trim(), smtp_port: port.trim(), smtp_user: user.trim(), ...(pass === '' ? {} : { smtp_pass: pass }), smtp_from: from.trim() }),
    onSuccess: () => { setPass(''); toast.success(pt('smtp_ayarlari_kaydedildi')); void client.invalidateQueries({ queryKey: ['settings'] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  const portOk = port.trim() === '' || (/^\d+$/.test(port.trim()) && Number(port.trim()) >= 1 && Number(port.trim()) <= 65535)
  return (
    <Card className="shadow-none">
      <CardHeader><CardTitle className="flex items-center gap-2"><Mail className="size-4" aria-hidden="true" />{pt('giden_eposta_smtp')}</CardTitle><CardDescription>{pt('bos_birakilirsa_php_mail_kullanilir_paro')}</CardDescription></CardHeader>
      <CardContent className="space-y-4">
        {smtp.isLoading ? <LoadingState /> : null}
        {smtp.error ? <ErrorState error={smtp.error} retry={() => void smtp.refetch()} /> : null}
        {smtp.data ? (
          <>
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2"><Label htmlFor="smtp-host">{pt('sunucu')}</Label><Input id="smtp-host" value={host} onChange={(event) => setHost(event.target.value)} placeholder="mail.ornek.com" autoComplete="off" /></div>
              <div className="space-y-2"><Label htmlFor="smtp-port">Port</Label><Input id="smtp-port" inputMode="numeric" value={port} onChange={(event) => setPort(event.target.value.replace(/\D/g, ''))} aria-invalid={!portOk} />{!portOk ? <p role="alert" className="text-sm text-destructive">{pt('1_65535_arasi_port_girin')}</p> : null}</div>
              <div className="space-y-2"><Label htmlFor="smtp-user">{pt('kullanici')}</Label><Input id="smtp-user" value={user} onChange={(event) => setUser(event.target.value)} autoComplete="off" /></div>
              <div className="space-y-2"><Label htmlFor="smtp-pass">{pt('parola')}</Label><Input id="smtp-pass" type="password" value={pass} onChange={(event) => setPass(event.target.value)} autoComplete="new-password" placeholder={pt("degistirmemek_icin_bos_birakin")} />{smtp.data?.smtp_pass_set === '1' && pass === '' ? <p className="text-xs text-muted-foreground">{pt('kayitli_parola_var_gizli_depoda')}</p> : null}</div>
            </div>
            <div className="space-y-2"><Label htmlFor="smtp-from">{pt('gonderen_adresi')}</Label><Input id="smtp-from" type="email" value={from} onChange={(event) => setFrom(event.target.value)} placeholder="no-reply@ornek.com" className="max-w-md" /></div>
            <Button onClick={() => { const g = validateFirst([{ bad: !portOk, message: pt('1_65535_arasi_port_girin'), id: 'smtp-port' }]); if (!g.ok) { toast.error(g.message); return } save.mutate() }} disabled={save.isPending}>{pt('smtp_ayarlarini_kaydet')}</Button>
          </>
        ) : null}
      </CardContent>
    </Card>
  )
}

function TestSendCard() {
  const [to, setTo] = useState('')
  const [subject, setSubject] = useState('')
  const toOk = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(to.trim())
  const send = useMutation({
    mutationFn: () => api.post('mail_test.php', { to: to.trim(), ...(subject.trim() === '' ? {} : { subject: subject.trim() }) }),
    onSuccess: () => { toast.success(pt('test_epostasi_gonderildi')) },
    onError: (error: Error) => toast.error(error.message),
  })
  return (
    <Card className="shadow-none">
      <CardHeader><CardTitle className="flex items-center gap-2"><Send className="size-4" aria-hidden="true" />{pt('test_gonder')}</CardTitle><CardDescription>{pt('test_epostasi_notu')}</CardDescription></CardHeader>
      <CardContent className="space-y-4">
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-2"><Label htmlFor="mail-test-to">{pt('alici_eposta_adresi')}</Label><Input id="mail-test-to" type="email" value={to} onChange={(event) => setTo(event.target.value)} placeholder="ornek@eposta.com" aria-invalid={to !== '' && !toOk} /></div>
          <div className="space-y-2"><Label htmlFor="mail-test-subject">{pt('konu')}</Label><Input id="mail-test-subject" value={subject} onChange={(event) => setSubject(event.target.value)} placeholder={pt('test_epostasi_varsayilan_konu')} maxLength={200} /></div>
        </div>
        <Button onClick={() => { const g = validateFirst([{ bad: !toOk, message: pt('gecersiz_e_posta_adresi'), id: 'test-to' }]); if (!g.ok) { toast.error(g.message); return } send.mutate() }} disabled={send.isPending}>{pt('test_gonder')}</Button>
      </CardContent>
    </Card>
  )
}
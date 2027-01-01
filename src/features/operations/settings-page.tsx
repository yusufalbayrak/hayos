import { Save } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { getPanelLang, pt, setPanelLang } from '@/lib/i18n'
import { MaintenanceSettingsCard } from './maintenance-settings-card'
import { AssetField, FeatureField, Field, FormInput, FormSelect, SocialLink, StaticPageField, TimezoneField } from './settings-fields'
import { AI_BOTS, parseBotCsv } from './settings-schema'
import { useSettingsPage, type SettingsResponse } from './use-settings-page'

export { mergeSettings } from './settings-schema'

export default function SettingsPage() {
  const { settings, form, save } = useSettingsPage()
  if (settings.isLoading) return <PageBody><LoadingState /></PageBody>
  if (settings.error) return <PageBody><ErrorState error={settings.error} retry={() => void settings.refetch()} /></PageBody>
  const saveNow = form.handleSubmit((values) => save.mutate(values))

  const data = settings.data as unknown as SettingsResponse | undefined
  const allPages = data?.all_pages ?? []
  const assignedPages = data?.static_pages ?? {}
  const timezones = data?.timezones ?? []

  return (
    <PageBody>
      <PageHeader title={pt("site_ayarlari")} action={<Button onClick={saveNow} disabled={save.isPending || !form.formState.isDirty}><Save aria-hidden="true" />{pt('kaydet')}</Button>} />
      <form className="grid gap-[13px] lg:grid-cols-2" onSubmit={saveNow}>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('marka')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <FormInput label={pt("site_adi")} id="site_name" error={form.formState.errors.site_name?.message} register={form.register('site_name')} />
            <Field label={pt("site_aciklamasi")} id="site_desc"><Textarea id="site_desc" rows={2} {...form.register('site_desc')} /></Field>
            <FormInput label={pt("alan_adi")} id="domain" error={form.formState.errors.domain?.message} register={form.register('domain')} />
            <FormSelect label={pt('unvan_rol')} form={form} name="role" options={[{ value: 'Marka Danışmanı', label: pt('marka_danismani') }, { value: 'SEO Danışmanı', label: pt('seo_danismani') }, { value: 'Web Stratejisti', label: pt('web_stratejisti') }, { value: 'Dijital Pazarlama Danışmanı', label: pt('dijital_pazarlama_danismani') }, { value: 'İçerik Stratejisti', label: pt('icerik_stratejisti') }, { value: 'Yönetici', label: pt('yonetici') }]} />
            <FormSelect label={pt("site_dili")} form={form} name="default_lang" options={[{ value: 'tr', label: pt('turkce') }, { value: 'en', label: pt('ingilizce') }]} />
            <Field label={pt('panel_dili')} id="panel-lang"><select id="panel-lang" value={getPanelLang()} onChange={(event) => setPanelLang(event.target.value === 'en' ? 'en' : 'tr')} className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"><option value="tr">{pt('turkce')}</option><option value="en">{pt('ingilizce')}</option></select></Field>
            <TimezoneField form={form} timezones={timezones} />
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('sabit_sayfalar')}</CardTitle></CardHeader>
          <CardContent>
            <p className="text-sm text-muted-foreground mb-4">{pt('sitenizin_temel_sayfalarini_buradan_atay')}</p>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
              <StaticPageField label={pt("anasayfa")} purpose="home" form={form} allPages={allPages} assignedPages={assignedPages} emptyLabel={pt("anasayfa")} />
              <StaticPageField label={pt("yazilar")} purpose="posts" form={form} allPages={allPages} assignedPages={assignedPages} emptyLabel="Tema varsayılanı (Notlar)" />
              <StaticPageField label={pt("odeme")} purpose="checkout" form={form} allPages={allPages} assignedPages={assignedPages} />
              <StaticPageField label={pt("gizlilik_politikasi")} purpose="privacy" form={form} allPages={allPages} assignedPages={assignedPages} />
              <StaticPageField label={pt("sartlar_ve_kosullar")} purpose="terms" form={form} allPages={allPages} assignedPages={assignedPages} />
              <StaticPageField label={pt("mesafeli_sozlesme")} purpose="distance" form={form} allPages={allPages} assignedPages={assignedPages} />
            </div>
            <div className="mt-5 space-y-4 border-t border-border pt-4">
              <div>
                <p className="text-sm font-medium">{pt('yazi_arsivi_ayarlari')}</p>
                <p className="text-xs text-muted-foreground">{pt('yazi_arsivi_ipucu')}</p>
              </div>
              <FormInput label={pt('yazi_arsivi_baslik')} id="posts_page_title" error={form.formState.errors.posts_page_title?.message} register={form.register('posts_page_title')} placeholder="Notlar" />
              <FormInput label={pt('yazi_arsivi_adresi')} id="posts_page_slug" error={form.formState.errors.posts_page_slug?.message} register={form.register('posts_page_slug')} placeholder={pt('yazi_arsivi_adresi_ipucu')} />
              <FormInput label={pt('yazi_arsivi_alt_baslik')} id="posts_page_subtitle" error={form.formState.errors.posts_page_subtitle?.message} register={form.register('posts_page_subtitle')} />
              <Field label={pt('yazi_arsivi_aciklama')} id="posts_page_description" error={form.formState.errors.posts_page_description?.message}>
                <Textarea id="posts_page_description" rows={2} maxLength={300} {...form.register('posts_page_description')} />
              </Field>
            </div>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('yazar')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <FormInput label={pt("yazar_adi")} id="author_name" error={form.formState.errors.author_name?.message} register={form.register('author_name')} />
            <Field label={pt("yazar_hakkinda")} id="author_bio"><Textarea id="author_bio" rows={3} {...form.register('author_bio')} /></Field>
            <AssetField label={pt("yazar_fotografi")} id="author_avatar" value={form.watch('author_avatar')} onChange={(value) => form.setValue('author_avatar', value, { shouldDirty: true })} />
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('logolar')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <AssetField label={pt("site_logosu")} id="logo" value={form.watch('logo')} onChange={(value) => form.setValue('logo', value, { shouldDirty: true })} />
            <AssetField label="Favicon" id="favicon" value={form.watch('favicon')} onChange={(value) => form.setValue('favicon', value, { shouldDirty: true })} />
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('iletisim')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <FormInput label="E-posta" id="email" error={form.formState.errors.email?.message} register={form.register('email')} type="email" />
            <FormInput label="Telefon" id="phone" error={form.formState.errors.phone?.message} register={form.register('phone')} />
            <FormInput label="Konum" id="location" error={form.formState.errors.location?.message} register={form.register('location')} />
            <FormInput label={pt("google_analytics_kimligi")} id="ga_id" error={form.formState.errors.ga_id?.message} register={form.register('ga_id')} placeholder="G-XXXXXXXXXX" />
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('yerel_is')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <p className="text-sm text-muted-foreground">{pt('yerel_is_aciklama')}</p>
            <FormInput label={pt('adres_satiri')} id="address_street" error={form.formState.errors.address_street?.message} register={form.register('address_street')} />
            <div className="grid gap-4 sm:grid-cols-2">
              <FormInput label={pt('adres_ilce')} id="address_locality" error={form.formState.errors.address_locality?.message} register={form.register('address_locality')} />
              <FormInput label={pt('adres_il')} id="address_region" error={form.formState.errors.address_region?.message} register={form.register('address_region')} />
              <FormInput label={pt('posta_kodu')} id="postal_code" error={form.formState.errors.postal_code?.message} register={form.register('postal_code')} />
              <Field label={pt('ulke_kodu')} id="address_country" error={form.formState.errors.address_country?.message}>
                <Input id="address_country" maxLength={2} placeholder="TR" {...form.register('address_country')} aria-invalid={Boolean(form.formState.errors.address_country)} />
                <p className="text-xs text-muted-foreground">{pt('ulke_kodu_yardim')}</p>
              </Field>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label={pt('enlem')} id="geo_lat" error={form.formState.errors.geo_lat?.message}>
                <Input id="geo_lat" inputMode="decimal" placeholder="41.090386" {...form.register('geo_lat')} aria-invalid={Boolean(form.formState.errors.geo_lat)} />
                <p className="text-xs text-muted-foreground">{pt('koordinat_yardim')}</p>
              </Field>
              <Field label={pt('boylam')} id="geo_lng" error={form.formState.errors.geo_lng?.message}>
                <Input id="geo_lng" inputMode="decimal" placeholder="28.796772" {...form.register('geo_lng')} aria-invalid={Boolean(form.formState.errors.geo_lng)} />
              </Field>
            </div>
            <Field label={pt('calisma_saatleri')} id="opening_hours" error={form.formState.errors.opening_hours?.message}>
              <Textarea id="opening_hours" rows={2} placeholder="Pzt-Cum 08:00-18:00; Cmt 09:00-13:00" {...form.register('opening_hours')} />
              <p className="text-xs text-muted-foreground">{pt('calisma_saatleri_yardim')}</p>
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
              <FormInput label={pt('fiyat_araligi')} id="price_range" error={form.formState.errors.price_range?.message} register={form.register('price_range')} placeholder="$$" />
              <Field label={pt('hizmet_alani')} id="area_served" error={form.formState.errors.area_served?.message}>
                <Input id="area_served" {...form.register('area_served')} aria-invalid={Boolean(form.formState.errors.area_served)} />
                <p className="text-xs text-muted-foreground">{pt('hizmet_alani_yardim')}</p>
              </Field>
            </div>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('sosyal_medya')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <SocialLink label="X (Twitter)" id="social_x" register={form.register('social_x')} error={form.formState.errors.social_x?.message} />
            <SocialLink label="LinkedIn" id="social_linkedin" register={form.register('social_linkedin')} error={form.formState.errors.social_linkedin?.message} />
            <SocialLink label="Instagram" id="social_instagram" register={form.register('social_instagram')} error={form.formState.errors.social_instagram?.message} />
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('bulten')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <FormSelect label={pt("saglayici")} form={form} name="newsletter_provider" mapValue={(value) => value === '' ? 'none' : value} mapChange={(value) => value === 'none' ? '' : value} options={[{ value: 'none', label: pt('kapali') }, { value: 'mailchimp', label: 'Mailchimp' }, { value: 'brevo', label: 'Brevo' }, { value: 'custom', label: pt('ozel_webhook') }]} />
            <SocialLink label={pt("webhook_adresi")} id="newsletter_webhook" register={form.register('newsletter_webhook')} error={form.formState.errors.newsletter_webhook?.message} placeholder="https://…" />
            <FeatureField label={pt("bulten_ozelligi")} description={pt("aboneler_ekranini_etkinlestirir")} checked={form.watch('feature_newsletter') === '1'} onChange={(value) => form.setValue('feature_newsletter', value ? '1' : '0', { shouldDirty: true })} />
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('seo_ayarlari')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <AssetField label={pt("varsayilan_paylasim_gorseli")} id="seo_default_image" value={form.watch('seo_default_image')} onChange={(value) => form.setValue('seo_default_image', value, { shouldDirty: true })} />
            {(typeof form.formState.errors.seo_default_image?.message === 'string') ? <p role="alert" className="text-sm text-destructive">{form.formState.errors.seo_default_image.message}</p> : null}
            <FeatureField label={pt("arama_motorlarina_kapali")} description={pt("robots_noindex_aciklamasi")} checked={form.watch('seo_robots') !== '1'} onChange={(value) => form.setValue('seo_robots', value ? '0' : '1', { shouldDirty: true })} />
            <FeatureField label={pt('indexnow_bildirimi')} description={pt('indexnow_bildirimi_aciklama')} checked={form.watch('indexnow_enabled') !== '0'} onChange={(value) => form.setValue('indexnow_enabled', value ? '1' : '0', { shouldDirty: true })} />
            <Field label={pt('gsc_property')} id="gsc_property">
              <Input id="gsc_property" placeholder="sc-domain:ornek.com" {...form.register('gsc_property')} />
              <p className="text-xs text-muted-foreground">{pt('gsc_property_aciklama')}</p>
            </Field>
            <Field label="SEO skor eşiği (0-100)" id="seo_score_min">
              <Input id="seo_score_min" type="number" min={0} max={100} step={1} {...form.register('seo_score_min')} />
              <p className="text-xs text-muted-foreground">0 = kapalı. Katı kapı modunda yayın öncesi SEO denetimi puanı bu eşiğin altındaysa yayın iptal edilir; uyarı modunda yalnızca rapora yazılır.</p>
            </Field>
            <Field label="Performans kapısı" id="perf_gate_mode">
              <FormSelect
                label="Performans kapısı"
                form={form}
                name="perf_gate_mode"
                options={[
                  { value: 'warn', label: 'Uyarı modu (yalnız rapor)' },
                  { value: 'strict', label: 'Katı mod (bütçe aşımında yayını engelle)' },
                  { value: 'off', label: 'Kapalı (ölçüm yapma)' },
                ]}
              />
              <p className="text-xs text-muted-foreground">Bütçe aşımlarında (render-blocking CSS, CSS/JS boyutu, font sayısı, görsel srcset/CLS, LCP ipucu) uyarı modu yalnız rapor üretir; katı mod yayını durdurur (PerfGate::strictBlock).</p>
            </Field>
            <Field label={pt('seo_kapisi')} id="seo_gate_mode">
              <FormSelect
                label={pt('seo_kapisi')}
                form={form}
                name="seo_gate_mode"
                options={[
                  { value: 'warn', label: pt('seo_kapisi_uyar') },
                  { value: 'strict', label: pt('seo_kapisi_kati') },
                  { value: 'off', label: pt('seo_kapisi_kapali') },
                ]}
              />
              <p className="text-xs text-muted-foreground">{pt('seo_kapisi_aciklama')}</p>
            </Field>
            <div className="space-y-3 border-t pt-4">
              <div>
                <p className="text-sm font-medium">{pt('ai_bot_politikasi')}</p>
                <p className="text-xs text-muted-foreground">{pt('ai_bot_politikasi_aciklama')}</p>
              </div>
              {AI_BOTS.map((bot) => {
                const disallowed = parseBotCsv(form.watch('seo_ai_disallow') ?? '')
                return (
                  <FeatureField
                    key={bot.key}
                    label={bot.agent}
                    description={pt(bot.desc)}
                    checked={disallowed.includes(bot.key)}
                    onChange={(blocked) => {
                      const current = parseBotCsv(form.watch('seo_ai_disallow') ?? '').filter((key) => key !== bot.key)
                      const next = blocked ? [...current, bot.key] : current
                      // Rengi/sırayı korumak için AI_BOTS sırasına göre yaz.
                      const ordered = AI_BOTS.map((b) => b.key).filter((key) => next.includes(key))
                      form.setValue('seo_ai_disallow', ordered.join(','), { shouldDirty: true })
                    }}
                  />
                )
              })}
            </div>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('ozellikler')}</CardTitle></CardHeader>
          <CardContent className="space-y-3">
            <FeatureField label={pt("ceviri")} checked={form.watch('feature_translate') === '1'} onChange={(value) => form.setValue('feature_translate', value ? '1' : '0', { shouldDirty: true })} />
            <FeatureField label="Analitik" checked={form.watch('feature_analytics') === '1'} onChange={(value) => form.setValue('feature_analytics', value ? '1' : '0', { shouldDirty: true })} />
            <FeatureField label={pt("iletisim_formu")} checked={form.watch('feature_contact_form') === '1'} onChange={(value) => form.setValue('feature_contact_form', value ? '1' : '0', { shouldDirty: true })} />
            <FeatureField label={pt("planli_yayin")} checked={form.watch('feature_scheduled_publish') === '1'} onChange={(value) => form.setValue('feature_scheduled_publish', value ? '1' : '0', { shouldDirty: true })} />
            <FeatureField label={pt("yorumlar_ozelligi")} description={pt("yorum_ozelligi_aciklama")} checked={form.watch('feature_comments') === '1'} onChange={(value) => form.setValue('feature_comments', value ? '1' : '0', { shouldDirty: true })} />
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('paket')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <p className="text-sm text-muted-foreground">{pt('paket_aciklama')}</p>
            <FormSelect
              label={pt('paket')}
              form={form}
              name="panel_edition"
              options={[
                { value: 'core', label: pt('paket_core') },
                { value: 'pro', label: pt('paket_pro') },
                { value: 'commerce', label: pt('paket_commerce') },
              ]}
            />
          </CardContent>
        </Card>
      </form>
      <MaintenanceSettingsCard />
    </PageBody>
  )
}

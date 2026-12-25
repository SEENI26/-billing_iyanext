import { Button, Field, LoadError, Loading, Notice, PageTitle, Panel, placeErrors, SaveBar, Switch, useLanguage, useToast } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Controller, useForm } from 'react-hook-form'
import { api, read } from '../../api'
import { refreshConfig, useApp } from '../../session'
import { ImagePicker } from '../ImagePicker'
import type { State } from '../Register'

interface Business { business_name: string; owner_name: string; mobile: string; email: string; address: string; state_id: number; district: string; pin_code: string; gst_status: string; gstin: string | null; financial_year_start_month: number; language: string; support_access_enabled: boolean; public_code: string; industry: { name: string; name_ta: string }; has_logo: boolean; has_signature: boolean }

const NAMES = ['business_name', 'owner_name', 'mobile', 'email', 'address', 'state_id', 'district', 'pin_code', 'gst_status', 'gstin', 'financial_year_start_month', 'support_access_enabled'] as const

const grid = 'grid gap-x-5 gap-y-4 sm:grid-cols-2'

export default function BusinessSettings() {
  const business = useQuery({ queryKey: ['settings', 'business'], queryFn: () => read<Business>('/settings/business') })
  const { t } = useLanguage()
  return (
    <>
      <PageTitle about={t('business_about')}>{t('business')}</PageTitle>
      {business.isPending ? <Loading /> : business.error ? <LoadError error={business.error} onRetry={() => void business.refetch()} /> : <Editor business={business.data} />}
    </>
  )
}

function Editor({ business }: { business: Business }) {
  const { t, named, language } = useLanguage()
  const { config, can } = useApp()
  const toast = useToast()
  const locked = !can('settings.edit')
  const [problem, setProblem] = useState<string | null>(null)
  const states = useQuery({ queryKey: ['states'], queryFn: () => read<State[]>('/states'), staleTime: Infinity })
  const { register, handleSubmit, setError, watch, control, formState: { errors, isSubmitting } } = useForm({ defaultValues: { ...business, state_id: String(business.state_id), gstin: business.gstin ?? '', financial_year_start_month: String(business.financial_year_start_month) } })
  const needed = { required: t('fill_this') }
  const months = Array.from({ length: 12 }, (_, i) => new Intl.DateTimeFormat(language === 'ta' ? 'ta-IN' : 'en-IN', { month: 'long' }).format(new Date(2024, i, 1)))

  const submit = handleSubmit(async (v) => {
    setProblem(null)
    try {
      await api.patch('/settings/business', { ...Object.fromEntries(NAMES.map((n) => [n, v[n]])), state_id: Number(v.state_id), financial_year_start_month: Number(v.financial_year_start_month) })
      await refreshConfig()
      toast.show(t('saved'))
    } catch (e) { setProblem(placeErrors(e, setError, NAMES)) }
  })

  return (
    <div className="space-y-6">
      <Panel><h2 className="mb-4 text-xl">{t('section_pictures')}</h2><div className="grid gap-6 sm:grid-cols-2">
        <ImagePicker label={t('logo')} path="/settings/images/logo" present={business.has_logo} version={config.version} disabled={locked} onChanged={refreshConfig} />
        <ImagePicker label={t('signature')} path="/settings/images/signature" present={business.has_signature} version={config.version} disabled={locked} onChanged={refreshConfig} />
      </div></Panel>
        <form onSubmit={submit} noValidate>
          <fieldset disabled={locked} className="space-y-6">
          <Panel><h2 className="text-xl">{t('section_contact')}</h2><p className="mb-4 text-soft">{t('industry_and_code', { industry: named(business.industry), code: business.public_code })}</p><div className={grid}>
            <Field label={t('business_name')} error={errors.business_name?.message}>{(p) => <input {...p} className="control" {...register('business_name', needed)} />}</Field>
            <Field label={t('owner_name')} error={errors.owner_name?.message}>{(p) => <input {...p} className="control" {...register('owner_name', needed)} />}</Field>
            <Field label={t('mobile')} error={errors.mobile?.message}>{(p) => <input {...p} type="tel" className="control figures" {...register('mobile', needed)} />}</Field>
            <Field label={t('email')} error={errors.email?.message}>{(p) => <input {...p} type="email" className="control" {...register('email', needed)} />}</Field>
          </div></Panel>
          <Panel><h2 className="mb-4 text-xl">{t('address')}</h2><div className={grid}>
            <Field className="sm:col-span-2" label={t('address')} error={errors.address?.message}>{(p) => <textarea {...p} rows={2} className="control" {...register('address', needed)} />}</Field>
            {states.data && <Field label={t('state')} error={errors.state_id?.message}>{(p) => <select {...p} className="control" {...register('state_id', needed)}>{states.data.map((s) => <option key={s.id} value={s.id}>{named(s)}</option>)}</select>}</Field>}
            <Field label={t('district')} error={errors.district?.message}>{(p) => <input {...p} className="control" {...register('district', needed)} />}</Field>
            <Field label={t('pin_code')} error={errors.pin_code?.message}>{(p) => <input {...p} inputMode="numeric" maxLength={6} className="control figures" {...register('pin_code', needed)} />}</Field>
          </div></Panel>
          <Panel><h2 className="mb-4 text-xl">{t('module_group_compliance')}</h2><div className={grid}>
            <Field label={t('year_starts')}>{(p) => <select {...p} className="control" {...register('financial_year_start_month')}>{months.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}</select>}</Field>
            <Field label={t('gst_status')}>{(p) => <select {...p} className="control" {...register('gst_status')}>{['registered', 'composition', 'unregistered'].map((s) => <option key={s} value={s}>{t(`gst_${s}`)}</option>)}</select>}</Field>
            {watch('gst_status') !== 'unregistered' && <Field label={t('gstin')} error={errors.gstin?.message}>{(p) => <input {...p} className="control figures uppercase" {...register('gstin', needed)} />}</Field>}
          </div></Panel>
          <Panel>
              <Controller control={control} name="support_access_enabled" render={({ field }) => <Switch label={t('allow_support')} checked={field.value} onChange={field.onChange} disabled={locked} />} />
              <p className="max-w-2xl text-soft">{t('allow_support_about')}</p>
          </Panel>
          </fieldset>
          {!locked && <SaveBar>{problem && <div className="w-full"><Notice tone="bad">{problem}</Notice></div>}<Button type="submit" busy={isSubmitting}>{t('save')}</Button></SaveBar>}
        </form>
    </div>
  )
}

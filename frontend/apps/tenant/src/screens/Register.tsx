import { BillSheet, Button, type ColumnDefinition, Field, Icon, type Language, LoadError, Notice, placeErrors, setLanguage, useLanguage, useToast } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useEffect, useRef, useState } from 'react'
import { type SubmitHandler, useForm } from 'react-hook-form'
import { Link } from 'react-router'
import { api, read } from '../api'
import { queryClient } from '../session'
import { uploadImage } from './ImagePicker'
import { Outside } from './Outside'
import { PasswordInput } from './PasswordInput'

export interface State { id: number; gst_code: string; name: string; name_ta: string }
interface Industry { key: string; name: string; name_ta: string; summary: string; summary_ta: string; icon: string; modules: { key: string; name: string; name_ta: string }[]; columns: ColumnDefinition[] }
type GstStatus = 'registered' | 'composition' | 'unregistered'

const defaults = {
  business_name: '', owner_name: '', mobile: '', email: '', password: '', password_confirmation: '',
  address: '', state_id: '', district: '', pin_code: '', industry: '', gst_status: 'registered' as GstStatus, gstin: '',
  financial_year_start_month: '4', language: 'en' as Language, invoice_prefix: 'INV/', invoice_start: '1', reset_numbers_yearly: true, paper: 'a4', prices_include_tax: 'no',
}
type Form = typeof defaults
type Name = keyof Form

const STEPS: Name[][] = [
  ['business_name', 'owner_name', 'mobile', 'email', 'password', 'password_confirmation'],
  ['industry', 'address', 'state_id', 'district', 'pin_code', 'gst_status', 'gstin'],
  ['financial_year_start_month', 'language', 'invoice_prefix', 'invoice_start', 'reset_numbers_yearly', 'paper', 'prices_include_tax'],
]
const ALL = STEPS.flat()

export function Register() {
  const { t, named, text, language } = useLanguage()
  const toast = useToast()
  const [step, setStep] = useState(0)
  const [logo, setLogo] = useState<File | null>(null)
  const [problem, setProblem] = useState<string | null>(null)
  const heading = useRef<HTMLHeadingElement>(null)
  const states = useQuery({ queryKey: ['states'], queryFn: () => read<State[]>('/states'), staleTime: Infinity })
  const industries = useQuery({ queryKey: ['industries'], queryFn: () => read<Industry[]>('/industries'), staleTime: Infinity })
  const form = useForm<Form>({ defaultValues: { ...defaults, language }, shouldUnregister: false })
  const { register, watch, trigger, setError, setValue, getValues, formState } = form
  const values = watch()
  const needed = { required: t('fill_this') }
  const industry = industries.data?.find((i) => i.key === values.industry)

  useEffect(() => { setValue('language', language) }, [language, setValue])
  const goTo = (next: number) => { setStep(next); setProblem(null); requestAnimationFrame(() => { heading.current?.focus(); window.scrollTo(0, 0) }) }

  // Typing a GSTIN tells us the state; save the person a choice.
  useEffect(() => {
    const code = values.gstin.trim().slice(0, 2)
    const match = states.data?.find((s) => s.gst_code === code)
    if (match && !getValues('state_id')) setValue('state_id', String(match.id), { shouldValidate: true })
  }, [values.gstin, states.data, getValues, setValue])

  const create: SubmitHandler<Form> = async (v) => {
    setProblem(null)
    try {
      const { data } = await api.post('/register', { ...v, state_id: Number(v.state_id), financial_year_start_month: Number(v.financial_year_start_month), invoice_start: Number(v.invoice_start), prices_include_tax: v.prices_include_tax === 'yes' })
      // The business exists now; a logo that will not upload can be added later.
      if (logo) await uploadImage('/settings/images/logo', logo).catch(() => toast.show(t('logo_later'), 'bad'))
      queryClient.removeQueries({ queryKey: ['config'] })
      queryClient.setQueryData(['me'], data.data)
    } catch (e) {
      setProblem(placeErrors(e, setError, ALL))
      const bad = Object.keys((e as { errors?: object }).errors ?? {})
      const first = STEPS.findIndex((names) => names.some((n) => bad.includes(n)))
      if (first >= 0) setStep(first)
    }
  }

  const next = async () => {
    if (step === 2) return form.handleSubmit(create)()
    if (await trigger(STEPS[step]!, { shouldFocus: true })) goTo(step + 1)
  }
  const error = (name: Name) => formState.errors[name]?.message
  const titles = [t('step_business'), t('step_where'), t('step_preferences')]
  const months = Array.from({ length: 12 }, (_, i) => new Intl.DateTimeFormat(language === 'ta' ? 'ta-IN' : 'en-IN', { month: 'long' }).format(new Date(2024, i, 1)))
  const failed = states.error ?? industries.error

  return (
    <Outside wide>
      <div className="grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,27rem)]">
        <form noValidate onSubmit={(e) => { e.preventDefault(); void next() }} className="rounded-control bg-white p-4 sm:p-8">
          <p className="figures text-soft">{t('step_of', { step: step + 1, total: 3 })}</p>
          <h1 ref={heading} tabIndex={-1} className="mb-6 text-3xl outline-none">{titles[step]}</h1>
          {problem && <div className="mb-4"><Notice tone="bad">{problem}</Notice></div>}
          {failed && <div className="mb-4"><LoadError error={failed} onRetry={() => { void states.refetch(); void industries.refetch() }} /></div>}

          {step === 0 && (
            <div className="grid gap-4 sm:grid-cols-2">
              <Field className="sm:col-span-2" label={t('business_name')} error={error('business_name')}>{(p) => <input {...p} className="control" autoComplete="organization" {...register('business_name', needed)} />}</Field>
              <Field className="sm:col-span-2" label={t('owner_name')} error={error('owner_name')}>{(p) => <input {...p} className="control" autoComplete="name" {...register('owner_name', needed)} />}</Field>
              <Field label={t('mobile')} error={error('mobile')}>{(p) => <input {...p} type="tel" inputMode="tel" className="control figures" autoComplete="tel" {...register('mobile', { ...needed, validate: (v) => /^(\+?91|0)?[6-9]\d{9}$/.test(v.replace(/[\s-]/g, '')) || t('valid_mobile') })} />}</Field>
              <Field label={t('email')} error={error('email')}>{(p) => <input {...p} type="email" className="control" autoComplete="email" {...register('email', { ...needed, pattern: { value: /^\S+@\S+\.\S+$/, message: t('valid_email') } })} />}</Field>
              <Field label={t('password')} hint={t('password_hint')} error={error('password')}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password', { ...needed, validate: (v) => (v.length >= 8 && /\p{L}/u.test(v) && /\d/.test(v)) || t('password_hint') })} />}</Field>
              <Field label={t('repeat_password')} error={error('password_confirmation')}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password_confirmation', { validate: (v) => v === getValues('password') || t('passwords_differ') })} />}</Field>
            </div>
          )}

          {step === 1 && (
            <div className="space-y-6">
              <fieldset>
                <legend className="mb-2 font-medium">{t('what_kind')}</legend>
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                  {industries.data?.map((i) => (
                    <label key={i.key} className="flex min-h-14 items-center gap-2.5 rounded-control border border-rule px-3 py-2 leading-tight hover:bg-carbon-wash has-checked:border-carbon has-checked:bg-carbon has-checked:font-semibold has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-carbon">
                      <input type="radio" value={i.key} className="sr-only" {...register('industry', needed)} /><Icon name={i.icon} />{named(i)}
                    </label>
                  ))}
                </div>
                {error('industry') && <p className="mt-1 text-bad">{error('industry')}</p>}
                {industry && <p className="mt-3" aria-live="polite">{text(industry.summary, industry.summary_ta)}</p>}
              </fieldset>
              <div className="grid gap-4 sm:grid-cols-2">
                <Field className="sm:col-span-2" label={t('address')} error={error('address')}>{(p) => <textarea {...p} rows={2} className="control" autoComplete="street-address" {...register('address', needed)} />}</Field>
                <Field label={t('state')} error={error('state_id')}>{(p) => <select {...p} className="control" {...register('state_id', needed)}><option value="">{t('choose')}</option>{states.data?.map((s) => <option key={s.id} value={s.id}>{named(s)}</option>)}</select>}</Field>
                <Field label={t('district')} error={error('district')}>{(p) => <input {...p} className="control" {...register('district', needed)} />}</Field>
                <Field label={t('pin_code')} error={error('pin_code')}>{(p) => <input {...p} inputMode="numeric" maxLength={6} className="control figures" autoComplete="postal-code" {...register('pin_code', { ...needed, pattern: { value: /^[1-9]\d{5}$/, message: t('valid_pin') } })} />}</Field>
              </div>
              <fieldset>
                <legend className="mb-1 font-medium">{t('gst_status')}</legend>
                <div className="space-y-1">
                  {(['registered', 'composition', 'unregistered'] as const).map((s) => <label key={s} className="flex min-h-11 items-center gap-3"><input type="radio" value={s} className="size-5 accent-carbon" {...register('gst_status')} />{t(`gst_${s}`)}</label>)}
                </div>
              </fieldset>
              {values.gst_status !== 'unregistered' && (
                <Field label={t('gstin')} hint={t('gstin_hint')} error={error('gstin')}>{(p) => <input {...p} maxLength={20} autoCapitalize="characters" className="control figures uppercase sm:max-w-xs" {...register('gstin', { validate: (v) => getValues('gst_status') === 'unregistered' || /^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z\d]Z[A-Z\d]$/i.test(v.replace(/\s/g, '')) || t('valid_gstin') })} />}</Field>
              )}
            </div>
          )}

          {step === 2 && (
            <div className="grid gap-x-5 gap-y-5 sm:grid-cols-2">
              <div className="sm:col-span-2">
                <Field label={t('logo')} optional hint={t('image_hint')}>{(p) => <input {...p} type="file" accept="image/png,image/jpeg,image/webp" className="control file:mr-3 file:rounded-control file:border-0 file:bg-carbon-wash file:px-3 file:py-1 file:font-semibold file:text-carbon" onChange={(e) => setLogo(e.target.files?.[0] ?? null)} />}</Field>
              </div>
              <Field label={t('language')}>{(p) => <select {...p} className="control" value={values.language} onChange={(e) => void setLanguage(e.target.value as Language)}><option value="en">English</option><option value="ta">தமிழ்</option></select>}</Field>
              <Field label={t('year_starts')}>{(p) => <select {...p} className="control" {...register('financial_year_start_month')}>{months.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}</select>}</Field>
              <Field label={t('invoice_prefix')} hint={t('first_number_is', { number: `${values.invoice_prefix}${String(values.invoice_start || 1).padStart(4, '0')}` })} error={error('invoice_prefix')}>{(p) => <input {...p} maxLength={10} className="control figures" {...register('invoice_prefix', { pattern: { value: /^[A-Za-z0-9/-]*$/, message: t('valid_prefix') } })} />}</Field>
              <Field label={t('starting_number')} error={error('invoice_start')}>{(p) => <input {...p} inputMode="numeric" className="control figures" {...register('invoice_start', { pattern: { value: /^[1-9]\d{0,7}$/, message: t('whole_number') }, ...needed })} />}</Field>
              <label className="flex min-h-11 items-center gap-3 sm:col-span-2"><input type="checkbox" className="size-5 accent-carbon" {...register('reset_numbers_yearly')} />{t('reset_yearly')}</label>
              <Field label={t('paper')}>{(p) => <select {...p} className="control" {...register('paper')}>{['a4', 'thermal_80', 'thermal_58'].map((v) => <option key={v} value={v}>{t(`paper_${v}`)}</option>)}</select>}</Field>
              <Field label={t('prices_include_tax')}>{(p) => <select {...p} className="control" {...register('prices_include_tax')}><option value="no">{t('no_tax_added')}</option><option value="yes">{t('yes_tax_inside')}</option></select>}</Field>
            </div>
          )}

          <div className="mt-8 flex flex-wrap gap-3">
            <Button type="submit" busy={formState.isSubmitting}>{t(step === 2 ? 'create_business' : 'continue')}</Button>
            {step > 0 && <Button look="quiet" onClick={() => goTo(step - 1)}>{t('back')}</Button>}
          </div>
          {step === 0 && <p className="mt-6">{t('already_registered')} <Link to="/login" className="font-semibold text-carbon underline underline-offset-4">{t('sign_in')}</Link></p>}
        </form>

        <aside className={`lg:sticky lg:top-8 ${step === 1 ? '' : 'hidden lg:block'}`}>
          <h2 className="mb-3 text-xl">{industry ? t('bill_for', { industry: named(industry) }) : t('your_bill_book')}</h2>
          <BillSheet key={industry?.key ?? 'none'} business={values.business_name} title={t('tax_invoice')} columns={(industry?.columns ?? plainColumns).filter((c) => values.gst_status === 'registered' || c.key !== 'gst')} />
          <p className="mt-3 text-soft">{industry ? t('columns_can_change') : t('pick_kind_to_see')}</p>
        </aside>
      </div>
    </Outside>
  )
}

/** Before a kind of business is chosen: what every bill has. */
const plainColumns: ColumnDefinition[] = [
  { key: 'product', label: 'Product', label_ta: 'பொருள்', is_numeric: false }, { key: 'quantity', label: 'Qty', label_ta: 'அளவு', is_numeric: true },
  { key: 'rate', label: 'Rate', label_ta: 'விலை', is_numeric: true }, { key: 'amount', label: 'Amount', label_ta: 'தொகை', is_numeric: true },
]

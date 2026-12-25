import { BillSheet, Button, type ColumnDefinition, Field, Icon, type Language, LoadError, Notice, placeErrors, setLanguage, useLanguage, useToast } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, LoaderCircle, Lock, Mail, Phone, Store, User } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { type SubmitHandler, useForm } from 'react-hook-form'
import { Link } from 'react-router'
import { api, read } from '../api'
import { queryClient } from '../session'
import { uploadImage } from './ImagePicker'
import { PasswordInput } from './PasswordInput'
import { Headline } from './sign-in/Showcase'
import { card, SignInPage } from './sign-in/SignInFrame'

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
    <SignInPage>
      <main className="mx-auto grid w-full max-w-[94rem] flex-1 items-start gap-8 px-4 pb-10 pt-5 max-lg:max-w-[46rem] sm:px-8 lg:grid-cols-[minmax(0,45fr)_minmax(0,55fr)] lg:gap-12 lg:px-12 lg:pt-8">
        <form noValidate onSubmit={(e) => { e.preventDefault(); void next() }} className={`${card} lg:px-11`}>
          <p className="figures font-medium text-soft">{t('step_of', { step: step + 1, total: STEPS.length })}</p>
          <div aria-hidden className="mb-4 mt-2 flex gap-2">{STEPS.map((names, i) => <span key={names[0]} className={`h-1.5 flex-1 rounded-full transition-colors duration-300 ${i <= step ? 'bg-carbon' : 'bg-rule'}`} />)}</div>
          <h1 ref={heading} tabIndex={-1} className="mb-6 text-[1.7rem] font-bold text-[#14264b] outline-none sm:text-3xl [:lang(ta)_&]:text-2xl">{titles[step]}</h1>
          {problem && <div className="mb-4"><Notice tone="bad">{problem}</Notice></div>}
          {failed && <div className="mb-4"><LoadError error={failed} onRetry={() => { void states.refetch(); void industries.refetch() }} /></div>}

          {step === 0 && (
            <div className="grid gap-4 sm:grid-cols-2 lg:max-xl:grid-cols-1">
              <Field className="col-span-full" label={t('business_name')} error={error('business_name')}>{(p) => <div className="with-icon"><Store size={22} aria-hidden /><input {...p} className="control" autoComplete="organization" {...register('business_name', needed)} /></div>}</Field>
              <Field className="col-span-full" label={t('owner_name')} error={error('owner_name')}>{(p) => <div className="with-icon"><User size={22} aria-hidden /><input {...p} className="control" autoComplete="name" {...register('owner_name', needed)} /></div>}</Field>
              <Field label={t('mobile')} error={error('mobile')}>{(p) => <div className="with-icon"><Phone size={22} aria-hidden /><input {...p} type="tel" inputMode="tel" className="control figures" autoComplete="tel" {...register('mobile', { ...needed, validate: (v) => /^(\+?91|0)?[6-9]\d{9}$/.test(v.replace(/[\s-]/g, '')) || t('valid_mobile') })} /></div>}</Field>
              <Field label={t('email')} error={error('email')}>{(p) => <div className="with-icon"><Mail size={22} aria-hidden /><input {...p} type="email" className="control" autoComplete="email" {...register('email', { ...needed, pattern: { value: /^\S+@\S+\.\S+$/, message: t('valid_email') } })} /></div>}</Field>
              <Field label={t('password')} hint={t('password_hint')} error={error('password')}>{(p) => <div className="with-icon"><Lock size={22} aria-hidden /><PasswordInput {...p} autoComplete="new-password" {...register('password', { ...needed, validate: (v) => (v.length >= 8 && /\p{L}/u.test(v) && /\d/.test(v)) || t('password_hint') })} /></div>}</Field>
              <Field className="[:lang(ta)_&]:[&>label]:[font-stretch:80%]" label={t('repeat_password')} error={error('password_confirmation')}>{(p) => <div className="with-icon"><Lock size={22} aria-hidden /><PasswordInput {...p} autoComplete="new-password" {...register('password_confirmation', { validate: (v) => v === getValues('password') || t('passwords_differ') })} /></div>}</Field>
            </div>
          )}

          {step === 1 && (
            <div className="space-y-6">
              <fieldset>
                <legend className="mb-2 font-medium">{t('what_kind')}</legend>
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:max-[90rem]:grid-cols-2">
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

          <div className="mt-8 flex gap-3">
            <Button type="submit" className="group min-h-[52px] flex-1 text-lg" busy={formState.isSubmitting}>
              {t(step === 2 ? 'create_business' : 'continue')}
              {formState.isSubmitting ? <LoaderCircle size={20} aria-hidden className="animate-spin" /> : <ArrowRight size={20} aria-hidden className="transition-transform group-hover:translate-x-1" />}
            </Button>
            {step > 0 && <Button look="quiet" className="min-h-[52px] text-lg" onClick={() => goTo(step - 1)}>{t('back')}</Button>}
          </div>
          {step === 0 && <p className="mt-5 text-center">{t('already_registered')} <Link to="/login" className="font-semibold text-carbon underline-offset-4 hover:underline">{t('sign_in')}</Link></p>}
        </form>

        <aside className={`lg:sticky lg:top-8 lg:order-first ${step === 1 ? '' : 'max-lg:hidden'}`}>
          <Headline className="mb-8 text-[clamp(2.1rem,3.2vw,3.3rem)] leading-[1.1] max-lg:hidden [:lang(ta)_&]:text-[clamp(1.6rem,2.3vw,2.4rem)] [:lang(ta)_&]:leading-[1.35]" />
          <h2 className="mb-3 text-xl">{industry ? t('bill_for', { industry: named(industry) }) : t('your_bill_book')}</h2>
          <BillSheet key={industry?.key ?? 'none'} business={values.business_name} title={t('tax_invoice')} columns={(industry?.columns ?? plainColumns).filter((c) => values.gst_status === 'registered' || c.key !== 'gst')} />
          <p className="mt-3 text-soft">{industry ? t('columns_can_change') : t('pick_kind_to_see')}</p>
        </aside>
      </main>
    </SignInPage>
  )
}

/** Before a kind of business is chosen: what every bill has. */
const plainColumns: ColumnDefinition[] = [
  { key: 'product', label: 'Product', label_ta: 'பொருள்', is_numeric: false }, { key: 'quantity', label: 'Qty', label_ta: 'அளவு', is_numeric: true },
  { key: 'rate', label: 'Rate', label_ta: 'விலை', is_numeric: true }, { key: 'amount', label: 'Amount', label_ta: 'தொகை', is_numeric: true },
]

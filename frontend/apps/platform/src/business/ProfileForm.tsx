import { Button, Field, Notice, SaveBar } from '@iyanext/ui'
import { type ReactNode, useEffect, useRef, useState } from 'react'
import { api, problemOf, queryClient } from '../api'
import { Loaded } from '../screens/parts'
import { type Detail, type Profile, restOf, useOptions, wrongWith } from './types'

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
const EMPTY: Profile = { business_name: '', owner_name: '', mobile: '', email: '', address: '', state_id: null, district: '', pin_code: '', gst_status: 'registered', gstin: '', financial_year_start_month: 4, language: 'en', business_code: '', timezone: 'Asia/Kolkata', currency: 'INR' }
const KEYS = Object.keys(EMPTY) as (keyof Profile)[]

/** Everything about the business itself. Makes a new draft, or changes one that exists. */
export function ProfileForm({ business, saveLabel, onSaved, bar }: { business: Detail | null; saveLabel: string; /** On a page of its own the button stays in view. */ bar?: boolean; onSaved: (id: number, logoProblem: string | null) => void }) {
  const options = useOptions()
  const [v, setV] = useState<Profile>(() => (business ? Object.fromEntries(KEYS.map((k) => [k, business[k] ?? ''])) as unknown as Profile : EMPTY))
  const [logo, setLogo] = useState<File | 'remove' | null>(null)
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)
  const form = useRef<HTMLFormElement>(null)
  // A complaint goes away once its box is changed.
  const [changed, setChanged] = useState<ReadonlySet<string>>(new Set())
  const wrong = (key: string) => (changed.has(key) ? undefined : wrongWith(error)(key))
  const set = <K extends keyof Profile>(key: K, value: Profile[K]) => { setV((old) => ({ ...old, [key]: value })); setChanged((old) => new Set(old).add(key)) }
  // The first box with a complaint gets the cursor.
  useEffect(() => { if (error) form.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus() }, [error])

  const save = async () => {
    setBusy(true); setError(null); setChanged(new Set())
    try {
      const body = { ...v, business_code: v.business_code || null, gstin: v.gst_status === 'unregistered' ? null : v.gstin }
      const id = business ? (await api.put(`/businesses/${business.id}/profile`, body), business.id) : (await api.post<{ data: { id: number } }>('/businesses', body)).data.data.id
      // The business is saved by now, so a picture that is refused must not look like nothing was.
      let logoProblem: string | null = null
      try {
        if (logo === 'remove') await api.delete(`/businesses/${id}/logo`)
        else if (logo) { const data = new FormData(); data.append('image', logo); await api.post(`/businesses/${id}/logo`, data) }
      } catch (e) { logoProblem = problemOf(e) }
      await queryClient.invalidateQueries({ predicate: (q) => q.queryKey[0] !== 'me' })
      onSaved(id, logoProblem)
    } catch (e) { setError(e) } finally { setBusy(false) }
  }

  const text = (key: 'business_name' | 'owner_name' | 'mobile' | 'email' | 'address' | 'district' | 'pin_code' | 'gstin' | 'business_code', label: string, more: { hint?: ReactNode; className?: string; inputMode?: 'numeric' | 'tel' | 'email'; maxLength?: number; optional?: boolean; upper?: boolean } = {}) => (
    <Field label={label} error={wrong(key)} hint={more.hint} optional={more.optional ?? false} className={more.className ?? ''}>{(p) => <input {...p} className={`control ${more.upper ? 'uppercase' : ''}`} inputMode={more.inputMode} maxLength={more.maxLength} value={v[key] ?? ''} onChange={(e) => set(key, e.target.value)} />}</Field>
  )
  const pick = (key: 'state_id' | 'gst_status' | 'financial_year_start_month' | 'language' | 'timezone' | 'currency', label: string, choices: [string | number, string][], more: { hint?: string; disabled?: boolean } = {}) => (
    <Field label={label} error={wrong(key)} hint={more.hint}>{(p) => (
      <select {...p} className="control" disabled={more.disabled} value={v[key] ?? ''} onChange={(e) => set(key, (key === 'state_id' || key === 'financial_year_start_month' ? Number(e.target.value) || null : e.target.value) as never)}>
        {v[key] === null && <option value="">Choose</option>}{choices.map(([value, name]) => <option key={value} value={value}>{name}</option>)}
      </select>
    )}</Field>
  )
  const problem = restOf(error, KEYS)
  return (
    <Loaded query={options}>{(o) => (
      <form ref={form} noValidate className="space-y-7" onSubmit={(e) => { e.preventDefault(); void save() }}>
        {problem && <Notice tone="bad">{problem}</Notice>}
        <Part name="The business">
          {text('business_name', 'Business name', { className: 'sm:col-span-2' })}
          {text('business_code', 'Business code', { upper: true, maxLength: 20, optional: !business, hint: business ? 'Used to find the business. No two are the same.' : 'Leave it empty to have one made' })}
          <LogoField business={business} logo={logo} onChange={setLogo} />
        </Part>
        <Part name="Contact">
          {text('owner_name', 'Owner name')}
          {text('mobile', 'Mobile', { inputMode: 'tel' })}
          {text('email', 'Email', { inputMode: 'email', className: 'sm:col-span-2' })}
        </Part>
        <Part name="Address">
          {text('address', 'Address', { className: 'sm:col-span-2' })}
          {text('district', 'District')}
          {pick('state_id', 'State', o.states.map((s) => [s.id, s.name]))}
          {text('pin_code', 'PIN code', { inputMode: 'numeric', maxLength: 6 })}
        </Part>
        <Part name="Tax and accounts">
          {pick('gst_status', 'GST status', [['registered', 'Registered'], ['composition', 'Composition scheme'], ['unregistered', 'Not registered']])}
          {v.gst_status !== 'unregistered' && text('gstin', 'GSTIN', { upper: true, maxLength: 15 })}
          {pick('financial_year_start_month', 'Financial year starts in', MONTHS.map((m, i) => [i + 1, m]))}
          {pick('currency', 'Currency', o.currencies.map((c) => [c.key, `${c.name} (${c.key})`]), business?.activated_at ? { disabled: true, hint: 'Fixed since the business was activated' } : {})}
          {pick('timezone', 'Time zone', o.timezones.map((t) => [t, t.replace(/_/g, ' ')]))}
          {pick('language', 'Preferred language', [['en', 'English'], ['ta', 'தமிழ்']])}
        </Part>
        {bar ? <SaveBar><Button type="submit" busy={busy}>{saveLabel}</Button></SaveBar> : <Button type="submit" busy={busy}>{saveLabel}</Button>}
      </form>
    )}</Loaded>
  )
}

const Part = ({ name, children }: { name: string; children: ReactNode }) => (
  <fieldset><legend className="mb-3 text-lg font-semibold text-heading">{name}</legend><div className="grid gap-4 sm:grid-cols-2">{children}</div></fieldset>
)

function LogoField({ business, logo, onChange }: { business: Detail | null; logo: File | 'remove' | null; onChange: (logo: File | 'remove' | null) => void }) {
  const [url, setUrl] = useState<string | null>(null)
  useEffect(() => {
    if (!(logo instanceof File)) return setUrl(null)
    const made = URL.createObjectURL(logo)
    setUrl(made)
    return () => URL.revokeObjectURL(made)
  }, [logo])
  const shown = url ?? (business?.has_logo && logo !== 'remove' ? `/api/v1/platform/businesses/${business.id}/logo` : null)
  return (
    <Field label="Logo" optional hint="PNG, JPEG or WebP, up to 2 MB">{(p) => (
      <div className="flex flex-wrap items-center gap-3">
        {shown && <img src={shown} alt="Logo" className="size-11 rounded-control border border-rule object-contain" />}
        <input {...p} type="file" accept="image/png,image/jpeg,image/webp" className="min-w-0 flex-1 file:mr-3 file:min-h-11 file:rounded-control file:border file:border-solid file:border-carbon/50 file:bg-white file:px-4 file:font-semibold file:text-carbon" onChange={(e) => onChange(e.target.files?.[0] ?? null)} />
        {business?.has_logo && logo === null && <Button look="quiet" onClick={() => onChange('remove')}>Remove logo</Button>}
      </div>
    )}</Field>
  )
}

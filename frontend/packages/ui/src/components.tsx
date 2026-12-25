import { Dialog as RadixDialog, Switch as RadixSwitch } from 'radix-ui'
import { X } from 'lucide-react'
import { type ComponentProps, type ReactNode, useId } from 'react'
import { Link } from 'react-router'
import { create } from 'zustand'
import { ApiError } from './api'
import { Icon } from './icons'
import { useLanguage } from './language'

/** How a button looks, for a link that acts like one. */
export const buttonLook = (look: keyof typeof looks = 'primary') => `inline-flex min-h-11 items-center justify-center gap-2 rounded-control px-4 py-2 text-center font-semibold transition active:translate-y-px ${looks[look]}`

const looks = {
  primary: 'bg-carbon text-white shadow-[0_8px_18px_-10px_rgb(36_84_214/0.8)] hover:bg-carbon-deep',
  plain: 'border border-edge/60 bg-white text-carbon hover:border-carbon hover:bg-carbon-wash',
  quiet: 'text-carbon hover:bg-carbon-wash',
  danger: 'bg-bad text-white hover:brightness-90',
  alarm: 'bg-bad-wash text-bad hover:bg-bad hover:text-white',
}

export function Button({ look = 'primary', busy, className = '', children, ...rest }: ComponentProps<'button'> & { look?: keyof typeof looks; busy?: boolean }) {
  return (
    <button type="button" {...rest} disabled={rest.disabled || busy} aria-busy={busy || undefined}
      className={`${buttonLook(look)} disabled:opacity-60 ${className}`}>
      {children}
    </button>
  )
}

interface FieldProps { label: string; error?: string | undefined; hint?: ReactNode; optional?: boolean; children: (props: { id: string; 'aria-invalid': boolean; 'aria-describedby': string | undefined }) => ReactNode; className?: string }

/** A label, one control, and what is wrong with it. */
export function Field({ label, error, hint, optional, children, className = '' }: FieldProps) {
  const { t } = useLanguage()
  const id = useId()
  const note = error ? `${id}-error` : hint ? `${id}-hint` : undefined
  return (
    <div className={className}>
      <label htmlFor={id} className="mb-1.5 block font-medium">{label}{optional && <span className="font-normal text-soft"> ({t('optional')})</span>}</label>
      {children({ id, 'aria-invalid': Boolean(error), 'aria-describedby': note })}
      {error ? <p id={`${id}-error`} className="mt-1 text-[0.94rem] text-bad">{error}</p> : hint && <p id={`${id}-hint`} className="mt-1 text-[0.94rem] text-soft">{hint}</p>}
    </div>
  )
}

export function Switch({ checked, onChange, label, disabled, hideLabel }: { checked: boolean; onChange: (on: boolean) => void; label: string; disabled?: boolean; hideLabel?: boolean }) {
  return (
    <label className="inline-flex min-h-11 items-center gap-3">
      <RadixSwitch.Root checked={checked} onCheckedChange={onChange} disabled={disabled} aria-label={label}
        className="relative h-7 w-12 shrink-0 rounded-full bg-[#6f7f9c] transition-colors data-[state=checked]:bg-carbon disabled:opacity-50">
        <RadixSwitch.Thumb className="block size-5 translate-x-1 rounded-full bg-white shadow-sm transition-transform data-[state=checked]:translate-x-6" />
      </RadixSwitch.Root>
      {!hideLabel && <span>{label}</span>}
    </label>
  )
}

const tones = { info: 'bg-carbon-wash text-ink', good: 'bg-good-wash text-good', warn: 'bg-warn-wash text-warn', bad: 'bg-bad-wash text-bad' }

export function Notice({ tone = 'info', children, action }: { tone?: keyof typeof tones; children: ReactNode; action?: ReactNode }) {
  return <div role={tone === 'bad' ? 'alert' : 'status'} className={`flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-control px-4 py-3 ${tones[tone]}`}><div>{children}</div>{action}</div>
}

export function Tag({ tone = 'info', children }: { tone?: keyof typeof tones; children: ReactNode }) {
  return <span className={`inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[0.9rem] font-medium ${tones[tone]}`}>{children}</span>
}

export function Dialog({ title, open, onClose, children, wide }: { title: string; open: boolean; onClose: () => void; children: ReactNode; wide?: boolean }) {
  const { t } = useLanguage()
  return (
    <RadixDialog.Root open={open} onOpenChange={(next) => { if (!next) onClose() }}>
      <RadixDialog.Portal>
        <RadixDialog.Overlay className="fixed inset-0 z-40 bg-heading/45 backdrop-blur-[2px]" />
        <RadixDialog.Content aria-describedby={undefined} className={`fixed inset-x-0 bottom-0 z-50 max-h-[92dvh] overflow-y-auto rounded-t-dialog bg-white p-5 shadow-lift sm:inset-auto sm:left-1/2 sm:top-1/2 sm:w-[calc(100%-2rem)] sm:-translate-x-1/2 sm:-translate-y-1/2 sm:rounded-dialog sm:p-6 ${wide ? 'sm:max-w-4xl' : 'sm:max-w-lg'}`}>
          <div className="mb-4 flex items-start justify-between gap-4">
            <RadixDialog.Title className="text-xl">{title}</RadixDialog.Title>
            <RadixDialog.Close aria-label={t('close')} className="-m-2 rounded-control p-2.5 text-soft hover:bg-desk"><X size={20} /></RadixDialog.Close>
          </div>
          {children}
        </RadixDialog.Content>
      </RadixDialog.Portal>
    </RadixDialog.Root>
  )
}

export function PageTitle({ children, about, action }: { children: ReactNode; about?: ReactNode; action?: ReactNode }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
      <div className="min-w-0 max-w-2xl"><h1 className="break-words text-[1.75rem] sm:text-[2rem]">{children}</h1>{about && <p className="mt-1 text-soft">{about}</p>}</div>
      {action}
    </div>
  )
}

export function Panel({ children, className = '' }: { children: ReactNode; className?: string }) {
  return <section className={`card p-4 sm:p-6 ${className}`}>{children}</section>
}

export function Pager({ meta, onPage }: { meta: { page: number; pages: number; total: number }; onPage: (page: number) => void }) {
  const { t } = useLanguage()
  if (meta.pages < 2) return null
  return (
    <nav className="mt-4 flex items-center gap-3" aria-label={t('pages')}>
      <Button look="plain" disabled={meta.page <= 1} onClick={() => onPage(meta.page - 1)}>{t('previous')}</Button>
      <span className="figures">{t('page_of', { page: meta.page, pages: meta.pages })}</span>
      <Button look="plain" disabled={meta.page >= meta.pages} onClick={() => onPage(meta.page + 1)}>{t('next')}</Button>
    </nav>
  )
}

const washes = { ...tones, info: 'bg-carbon-wash text-carbon', violet: 'bg-violet-wash text-violet' }

/** A small picture in a tinted square, to tell one thing from the next at a glance. */
export function Chip({ icon, tone = 'info', className = 'size-11' }: { icon: string; tone?: keyof typeof washes; className?: string }) {
  return <span aria-hidden className={`grid shrink-0 place-items-center rounded-control ${washes[tone]} ${className}`}><Icon name={icon} size={22} /></span>
}

const AVATARS = ['info', 'violet', 'good', 'warn'] as const
/** The first letter of a name. A Tamil letter may be several characters long, so it is cut where a reader would. */
export function Avatar({ name, className = 'size-10' }: { name: string; className?: string }) {
  const first = [...new Intl.Segmenter('ta').segment(name.trim())][0]?.segment.toUpperCase() ?? ''
  const tone = AVATARS[[...name].reduce((sum, c) => sum + c.codePointAt(0)!, 0) % AVATARS.length]!
  return <span aria-hidden className={`grid shrink-0 place-items-center rounded-control font-semibold ${washes[tone]} ${className}`}>{first}</span>
}

/** One figure and what it means. With `to`, the whole card leads there. */
export function Stat({ icon, tone, label, value, to }: { icon: string; tone?: keyof typeof washes; label: string; value: ReactNode; to?: string }) {
  const inside = <><Chip icon={icon} {...(tone ? { tone } : {})} /><span className="min-w-0"><span className="block text-soft">{label}</span><span className="figures block break-words text-2xl font-semibold leading-tight text-heading">{value}</span></span></>
  const look = 'card flex items-center gap-3.5 p-4 max-sm:gap-2.5 max-sm:p-3'
  return to ? <Link to={to} className={`${look} transition hover:-translate-y-0.5 hover:border-carbon/50 hover:shadow-lift`}>{inside}</Link> : <div className={look}>{inside}</div>
}

const tab = (on: boolean) => `inline-flex min-h-11 shrink-0 items-center rounded-[10px] px-4 transition-colors ${on ? 'bg-carbon font-semibold text-white' : 'text-soft hover:bg-carbon-wash hover:text-carbon'}`
const strip = 'mb-5 flex w-fit max-w-full gap-1 overflow-x-auto rounded-[14px] border border-rule bg-white p-1'
/** How a row of tabs looks, for one made of links. */
export const tabLook = { strip, tab }

export function Tabs<K extends string>({ label, value, onChange, tabs }: { label: string; value: K; onChange: (key: K) => void; tabs: { key: K; label: string }[] }) {
  return (
    <div role="tablist" aria-label={label} className={strip}>
      {tabs.map(({ key, label: name }) => <button key={key} type="button" role="tab" aria-selected={key === value} onClick={() => onChange(key)} className={tab(key === value)}>{name}</button>)}
    </div>
  )
}

/** Keeps a long form's Save in view. */
export function SaveBar({ children }: { children: ReactNode }) {
  return <div className="save-bar sticky bottom-[calc(var(--bar)+0.75rem)] z-10 mt-6 flex flex-wrap gap-3 rounded-card border border-rule bg-white/95 p-3 shadow-lift backdrop-blur-sm">{children}</div>
}

/** Loading and failure, the same everywhere. */
export function Loading() {
  const { t } = useLanguage()
  return (
    <div role="status" className="after-a-moment py-2">
      <span className="sr-only">{t('loading')}</span>
      <div aria-hidden className="card divide-y divide-rule">
        {['w-2/5', 'w-3/5', 'w-1/3', 'w-1/2'].map((width) => <div key={width} className="flex items-center gap-4 p-4"><span className="skeleton size-10" /><span className="flex-1 space-y-2"><span className={`skeleton block h-4 ${width}`} /><span className="skeleton block h-3 w-1/4" /></span></div>)}
      </div>
    </div>
  )
}

export function LoadError({ error, onRetry }: { error: unknown; onRetry: () => void }) {
  const { t } = useLanguage()
  return <Notice tone="bad" action={<Button look="plain" onClick={onRetry}>{t('try_again')}</Button>}>{messageOf(error, t('something_wrong'))}</Notice>
}

export const messageOf = (error: unknown, fallback: string) => (error instanceof ApiError ? error.message : fallback)

interface ToastState { message: string | null; tone: 'good' | 'bad'; show: (message: string, tone?: 'good' | 'bad') => void; clear: () => void }
let timer: ReturnType<typeof setTimeout> | undefined
export const useToast = create<ToastState>((set) => ({
  message: null, tone: 'good',
  show: (message, tone = 'good') => { clearTimeout(timer); set({ message, tone }); timer = setTimeout(() => set({ message: null }), 5000) },
  clear: () => set({ message: null }),
}))

export function Toast() {
  const { message, tone } = useToast()
  return (
    <div aria-live="polite" className="pointer-events-none fixed inset-x-4 bottom-[calc(var(--bar)+var(--save-bar)+1rem)] z-[60] flex justify-center">
      {message && <p className={`rounded-control px-5 py-3 font-medium text-white shadow-lift ${tone === 'good' ? 'bg-heading' : 'bg-bad'}`}>{message}</p>}
    </div>
  )
}

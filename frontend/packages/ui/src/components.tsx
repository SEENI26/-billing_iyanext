import { Dialog as RadixDialog, Switch as RadixSwitch } from 'radix-ui'
import { X } from 'lucide-react'
import { type ComponentProps, type ReactNode, useId } from 'react'
import { create } from 'zustand'
import { ApiError } from './api'
import { useLanguage } from './language'

/** How a button looks, for a link that acts like one. */
export const buttonLook = (look: keyof typeof looks = 'primary') => `inline-flex min-h-11 items-center justify-center gap-2 rounded-control px-4 py-2 font-semibold transition-colors ${looks[look]}`

const looks = {
  primary: 'bg-carbon text-white hover:bg-carbon-deep',
  plain: 'bg-white text-carbon border border-carbon/50 hover:bg-carbon-wash',
  quiet: 'text-carbon hover:bg-carbon-wash',
  danger: 'bg-bad text-white hover:brightness-90',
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
      <label htmlFor={id} className="mb-1 block font-medium">{label}{optional && <span className="font-normal text-soft"> ({t('optional')})</span>}</label>
      {children({ id, 'aria-invalid': Boolean(error), 'aria-describedby': note })}
      {error ? <p id={`${id}-error`} className="mt-1 text-[0.94rem] text-bad">{error}</p> : hint && <p id={`${id}-hint`} className="mt-1 text-[0.94rem] text-soft">{hint}</p>}
    </div>
  )
}

export function Switch({ checked, onChange, label, disabled, hideLabel }: { checked: boolean; onChange: (on: boolean) => void; label: string; disabled?: boolean; hideLabel?: boolean }) {
  return (
    <label className="inline-flex min-h-11 items-center gap-3">
      <RadixSwitch.Root checked={checked} onCheckedChange={onChange} disabled={disabled} aria-label={label}
        className="relative h-7 w-12 shrink-0 rounded-full bg-[#7b839f] transition-colors data-[state=checked]:bg-carbon disabled:opacity-50">
        <RadixSwitch.Thumb className="block size-5 translate-x-1 rounded-full bg-white transition-transform data-[state=checked]:translate-x-6" />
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
  return <span className={`inline-block whitespace-nowrap rounded-control px-2 py-0.5 text-[0.9rem] font-medium ${tones[tone]}`}>{children}</span>
}

export function Dialog({ title, open, onClose, children, wide }: { title: string; open: boolean; onClose: () => void; children: ReactNode; wide?: boolean }) {
  const { t } = useLanguage()
  return (
    <RadixDialog.Root open={open} onOpenChange={(next) => { if (!next) onClose() }}>
      <RadixDialog.Portal>
        <RadixDialog.Overlay className="fixed inset-0 z-40 bg-ink/50" />
        <RadixDialog.Content aria-describedby={undefined} className={`fixed inset-x-0 bottom-0 z-50 max-h-[92dvh] overflow-y-auto rounded-t-dialog bg-white p-5 sm:inset-auto sm:left-1/2 sm:top-1/2 sm:w-[calc(100%-2rem)] sm:-translate-x-1/2 sm:-translate-y-1/2 sm:rounded-dialog sm:p-6 ${wide ? 'sm:max-w-4xl' : 'sm:max-w-lg'}`}>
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
      <div className="max-w-2xl"><h1 className="text-[1.75rem]">{children}</h1>{about && <p className="mt-1 text-soft">{about}</p>}</div>
      {action}
    </div>
  )
}

export function Panel({ children, className = '' }: { children: ReactNode; className?: string }) {
  return <section className={`rounded-control bg-white p-4 sm:p-6 ${className}`}>{children}</section>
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

/** Loading and failure, the same everywhere. */
export function Loading() {
  const { t } = useLanguage()
  return <p role="status" className="py-10 text-soft">{t('loading')}</p>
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
    <div aria-live="polite" className="pointer-events-none fixed inset-x-4 bottom-4 z-[60] flex justify-center">
      {message && <p className={`rounded-control px-5 py-3 font-medium text-white shadow-lg ${tone === 'good' ? 'bg-ink' : 'bg-bad'}`}>{message}</p>}
    </div>
  )
}

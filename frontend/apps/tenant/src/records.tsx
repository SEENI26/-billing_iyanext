import { Button, Chip, type FieldDefinition, messageOf, type PageMeta, tabLook, useFieldText, useLanguage, useToast } from '@iyanext/ui'
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { ArrowLeft, Search, SlidersHorizontal } from 'lucide-react'
import { type ReactNode, useEffect, useId, useRef, useState } from 'react'
import { Link, NavLink, useLocation, useSearchParams } from 'react-router'
import { api } from './api'
import { queryClient } from './session'

/** Every list and record is kept under its address, so after a change they are all asked for again. */
export const refreshRecords = () => queryClient.invalidateQueries({ predicate: (query) => String(query.queryKey[0]).startsWith('/') })

/** A list whose search, filters and page live in the address bar, so Back returns to the same place. */
export function useListPage<Row, Extra = unknown>(path: string, filters: readonly string[] = [], fixed: Record<string, string> = {}) {
  const [params, setParams] = useSearchParams()
  const typed = params.get('q') ?? ''
  const [text, setText] = useState(typed)
  const sent = useRef(typed)
  const change = (values: Record<string, string>) => setParams((old) => {
    const next = new URLSearchParams(old)
    next.delete('page')
    for (const [key, value] of Object.entries(values)) if (value) next.set(key, value); else next.delete(key)
    return next
  }, { replace: true })
  const latest = useRef(change)
  latest.current = change

  useEffect(() => { if (typed !== sent.current) { sent.current = typed; setText(typed) } }, [typed])
  useEffect(() => {
    if (text.trim() === sent.current) return
    const timer = setTimeout(() => { sent.current = text.trim(); latest.current({ q: text.trim() }) }, 250)
    return () => clearTimeout(timer)
  }, [text])

  const asked: Record<string, string> = { ...fixed }
  for (const key of ['q', 'page', ...filters]) { const value = params.get(key); if (value) asked[key] = value }
  const list = useQuery({ queryKey: [path, asked], placeholderData: keepPreviousData, queryFn: () => api.get<{ data: Row[]; meta: PageMeta & Extra }>(path, { params: asked }).then((r) => r.data) })
  return { list, text, setText, value: (key: string) => params.get(key) ?? '', filter: (key: string, value: string) => change({ [key]: value }), setPage: (page: number) => change({ page: String(page) }), narrowed: ['q', ...filters].some((key) => params.get(key)) }
}

/** Does one thing to a record, says so, and shows the result everywhere. */
export function useAct<T = void>(act: (value: T) => Promise<unknown>, options: { said?: string; onDone?: () => void } = {}) {
  const { t } = useLanguage()
  const toast = useToast()
  return useMutation({
    mutationFn: async (value: T) => { await act(value); if (!options.onDone) await refreshRecords() },
    onSuccess: () => { toast.show(options.said ?? t('saved')); if (options.onDone) { options.onDone(); void refreshRecords() } },
    onError: (e) => toast.show(messageOf(e, t('something_wrong')), 'bad'),
  })
}

export function SearchBox({ value, onChange, hint }: { value: string; onChange: (text: string) => void; hint: string }) {
  const { t } = useLanguage()
  return (
    <div className="relative min-w-0 flex-[2_1_12rem]">
      <Search size={20} aria-hidden className="pointer-events-none absolute left-3.5 top-[13px] text-soft" />
      <input type="search" aria-label={t('search')} placeholder={hint} className="control pl-11" value={value} onChange={(e) => onChange(e.target.value)} />
    </div>
  )
}

/** The search box and, beside it, what narrows the list. On a phone the filters wait behind one button, so the list comes first. */
export function ListTools({ search, children, on }: { search: ReactNode; children: ReactNode; /** How many filters are in use. */ on: number }) {
  const { t } = useLanguage()
  const [open, setOpen] = useState(false)
  const id = useId()
  return (
    <div className="mb-4 flex flex-wrap gap-3">
      {search}
      <Button look="plain" className={`sm:hidden ${on ? '!border-carbon !bg-carbon-wash' : ''}`} aria-expanded={open} aria-controls={id} onClick={() => setOpen(!open)}><SlidersHorizontal size={18} aria-hidden />{on ? t('filters_on', { count: on }) : t('filters')}</Button>
      <div id={id} className={`${open ? 'flex w-full flex-col gap-3' : 'hidden'} sm:contents`}>{children}</div>
    </div>
  )
}

export function Filter({ label, value, onChange, options }: { label: string; value: string; onChange: (value: string) => void; options: { value: string; label: string }[] }) {
  return <select aria-label={label} className={`control sm:w-auto sm:min-w-0 sm:max-w-full sm:flex-[1_1_9rem] ${value ? 'border-carbon bg-carbon-wash font-medium' : ''}`} value={value} onChange={(e) => onChange(e.target.value)}>{options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select>
}

/** Back to the list as it was left, or from a form to its `record`, which still remembers the list. */
export function BackLink({ to, record }: { to: string; record?: boolean }) {
  const { t } = useLanguage()
  const { state } = useLocation() as { state: { from?: string } | null }
  return <Link to={record ? to : `${to}${state?.from ?? ''}`} state={record ? state : undefined} className="mb-2 inline-flex min-h-11 items-center gap-1.5 text-carbon underline-offset-4 hover:underline"><ArrowLeft size={18} aria-hidden />{t('back')}</Link>
}

export function TabLinks({ label, tabs }: { label: string; tabs: { to: string; label: string }[] }) {
  const { pathname } = useLocation()
  const strip = useRef<HTMLElement>(null)
  // The page being looked at may be the last of many tabs, out of sight on a phone.
  useEffect(() => { const [box, now] = [strip.current, strip.current?.querySelector<HTMLElement>('[aria-current]')]; if (box && now) box.scrollLeft = now.offsetLeft - (box.clientWidth - now.offsetWidth) / 2 }, [pathname])
  return (
    <nav ref={strip} aria-label={label} className={`${tabLook.strip} relative`}>
      {tabs.map((tab) => <NavLink key={tab.to} end to={tab.to} className={({ isActive }) => tabLook.tab(isActive)}>{tab.label}</NavLink>)}
    </nav>
  )
}

/** What matters most about a record, before the rest of it. */
export function KeyFacts({ facts }: { facts: { label: string; value: ReactNode }[] }) {
  const known = facts.filter(({ value }) => value !== null && value !== undefined && value !== '')
  if (known.length === 0) return null
  return <dl className="flex flex-wrap gap-x-10 gap-y-4">{known.map(({ label, value }) => <div key={label} className="min-w-0"><dt className="text-soft">{label}</dt><dd className="figures break-words text-xl font-semibold text-heading">{value}</dd></div>)}</dl>
}

/** What is known about a record. Empty fields are left out. */
export function Details({ fields, values, children }: { fields: FieldDefinition[]; values: Record<string, unknown>; children?: ReactNode }) {
  const { label } = useLanguage()
  const text = useFieldText()
  const known = fields.map((f) => ({ f, shown: text(f, values[f.key]) })).filter(({ shown }) => shown !== '')
  return (
    <dl className="grid gap-x-8 gap-y-3 sm:grid-cols-2">
      {known.map(({ f, shown }) => <div key={f.key} className="min-w-0"><dt className="text-soft">{label(f)}</dt><dd className={`break-words font-medium ${f.type === 'decimal' || f.type === 'number' ? 'figures' : ''}`}>{shown}</dd></div>)}
      {children}
    </dl>
  )
}

export function Empty({ children, action, icon }: { children: ReactNode; action?: ReactNode; icon?: string }) {
  return <div className="card px-4 py-12 text-center sm:px-6"><div className="mx-auto max-w-md">{icon && <Chip icon={icon} className="mx-auto mb-4 size-14" />}{children}</div>{action && <div className="mt-5 flex flex-wrap justify-center gap-3">{action}</div>}</div>
}

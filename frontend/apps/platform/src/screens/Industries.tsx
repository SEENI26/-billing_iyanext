import { ApiError, BillSheet, Button, Dialog, DynamicForm, Field, Icon, ICONS, Notice, PageTitle, Panel, Tag } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { ArrowDown, ArrowUp } from 'lucide-react'
import { useState } from 'react'
import { api, problemOf, read, useAct } from '../api'
import { type Catalogue, preview, useCatalogue, withNeeds } from '../catalogue'
import { Check, Loaded } from './parts'

interface Industry { id: number; key: string; name: string; name_ta: string; summary: string; summary_ta: string; icon: string; is_active: boolean; modules: { key: string; on_by_default: boolean }[]; document_columns: Record<string, string[]>; widgets: string[] }

export function Industries() {
  const industries = useQuery({ queryKey: ['industries'], queryFn: () => read<Industry[]>('/industries') })
  const catalogue = useCatalogue()
  const [editing, setEditing] = useState<Industry | 'new' | null>(null)
  const [applying, setApplying] = useState<Industry | null>(null)

  if (editing && catalogue.data) return <Editor key={editing === 'new' ? 'new' : editing.id} industry={editing === 'new' ? null : editing} catalogue={catalogue.data} onDone={() => setEditing(null)} />
  return (
    <>
      <PageTitle about="What a new business gets when it registers. A change here does not alter businesses that already exist." action={<Button disabled={!catalogue.data} onClick={() => setEditing('new')}>Add industry</Button>}>Industries</PageTitle>
      <Loaded query={industries}>{(list) => (
        <ul className="divide-y divide-rule rounded-control bg-white">
          {list.map((i) => (
            <li key={i.id} className="flex flex-wrap items-center gap-x-5 gap-y-2 p-4 sm:px-6">
              <Icon name={i.icon} /><div className="min-w-52 flex-1"><p className="font-semibold">{i.name} {!i.is_active && <Tag tone="warn">Hidden from registration</Tag>}</p><p className="text-soft">{i.summary}</p></div>
              <p className="figures text-soft">{i.modules.filter((m) => m.on_by_default).length} on, {i.modules.filter((m) => !m.on_by_default).length} offered</p>
              <Button look="quiet" onClick={() => setApplying(i)} aria-label={`Offer new modules of ${i.name} to existing businesses`}>Offer to existing</Button>
              <Button look="plain" disabled={!catalogue.data} onClick={() => setEditing(i)} aria-label={`Edit ${i.name}`}>Edit</Button>
            </li>
          ))}
        </ul>
      )}</Loaded>
      <Dialog open={applying !== null} onClose={() => setApplying(null)} title={applying ? `Offer ${applying.name} updates` : ''}>{applying && <Apply industry={applying} onDone={() => setApplying(null)} />}</Dialog>
    </>
  )
}

function Apply({ industry, onDone }: { industry: Industry; onDone: () => void }) {
  const list = useQuery({ queryKey: ['businesses', { industry_id: industry.id }], queryFn: () => read<{ id: number; business_name: string }[]>('/businesses', { industry_id: industry.id }) })
  const [chosen, setChosen] = useState<number[]>([])
  const act = useAct(() => api.post(`/industries/${industry.id}/apply`, { business_ids: chosen }), 'Update offered', onDone)
  return (
    <Loaded query={list}>{(businesses) => businesses.length === 0 ? <p>No business uses this industry yet.</p> : (
      <form onSubmit={(e) => { e.preventDefault(); act.mutate() }} className="space-y-4">
        <p>Adds the modules these businesses do not have yet. Nothing they use is switched off.</p>
        {act.error && <Notice tone="bad">{problemOf(act.error)}</Notice>}
        <div className="max-h-72 overflow-y-auto">{businesses.map((b) => <Check key={b.id} label={b.business_name} checked={chosen.includes(b.id)} onChange={(on) => setChosen((c) => (on ? [...c, b.id] : c.filter((x) => x !== b.id)))} />)}</div>
        {businesses.length === 25 && <p className="text-soft">Showing the newest 25.</p>}
        <Button type="submit" disabled={chosen.length === 0} busy={act.isPending}>Offer to {chosen.length} {chosen.length === 1 ? 'business' : 'businesses'}</Button>
      </form>
    )}</Loaded>
  )
}

const TEXTS = [['name', 'Name'], ['name_ta', 'Name in Tamil'], ['summary', 'One-line summary'], ['summary_ta', 'Summary in Tamil']] as const

function Editor({ industry, catalogue, onDone }: { industry: Industry | null; catalogue: Catalogue; onDone: () => void }) {
  const all = catalogue.data
  const [v, setV] = useState<Omit<Industry, 'id' | 'key'>>(industry ?? { name: '', name_ta: '', summary: '', summary_ta: '', icon: 'store', is_active: true, modules: [], document_columns: { default: ['product', 'quantity', 'rate', 'gst', 'amount'] }, widgets: [] })
  const [type, setType] = useState('default')
  const state = new Map(v.modules.map((m) => [m.key, m.on_by_default]))
  const on = withNeeds(v.modules.filter((m) => m.on_by_default).map((m) => m.key), all)
  const offered = withNeeds(v.modules.map((m) => m.key), all)
  const now = preview(on, all)
  const usable = preview(offered, all)
  const known = new Map(usable.columns.map((c) => [c.key, c]))
  const columns = v.document_columns[type] ?? v.document_columns.default!
  const own = type === 'default' || type in v.document_columns
  const setColumns = (next: string[]) => setV({ ...v, document_columns: { ...v.document_columns, [type]: next } })
  const move = (at: number, by: number) => { const next = [...columns]; const [key] = next.splice(at, 1); next.splice(at + by, 0, key!); setColumns(next) }
  const setModule = (key: string, choice: string) => setV({ ...v, modules: [...v.modules.filter((m) => m.key !== key), ...(choice === 'no' ? [] : [{ key, on_by_default: choice === 'on' }])] })

  const save = useAct(() => {
    const widgets = v.widgets.filter((w) => usable.widgets.some((x) => x.key === w))
    const document_columns = Object.fromEntries(Object.entries(v.document_columns).map(([t, keys]) => [t, keys.filter((k) => known.has(k))]))
    const body = { ...v, widgets, document_columns }
    return industry ? api.put(`/industries/${industry.id}`, body) : api.post('/industries', body)
  }, industry ? 'Industry saved' : 'Industry added', onDone)
  const wrong = save.error instanceof ApiError ? save.error.errors : {}

  return (
    <form noValidate onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      <PageTitle action={<div className="flex gap-3"><Button look="quiet" onClick={onDone}>Cancel</Button><Button type="submit" busy={save.isPending}>{industry ? 'Save industry' : 'Add industry'}</Button></div>}>{industry ? industry.name : 'New industry'}</PageTitle>
      {save.error && <div className="mb-4"><Notice tone="bad">{Object.values(wrong)[0]?.[0] ?? problemOf(save.error)}</Notice></div>}
      <div className="grid items-start gap-6 xl:grid-cols-2">
        <div className="min-w-0 space-y-6">
          <Panel>
            <div className="grid gap-4 sm:grid-cols-2">
              {TEXTS.map(([key, label]) => <Field key={key} label={label} error={wrong[key]?.[0]}>{(p) => <input {...p} className="control" lang={key.endsWith('_ta') ? 'ta' : 'en'} maxLength={key.startsWith('name') ? 100 : 250} value={v[key]} onChange={(e) => setV({ ...v, [key]: e.target.value })} />}</Field>)}
              <Field label="Icon" error={wrong.icon?.[0]}>{(p) => <div className="flex items-center gap-3"><Icon name={v.icon} size={26} /><select {...p} className="control" value={v.icon} onChange={(e) => setV({ ...v, icon: e.target.value })}>{Object.keys(ICONS).map((k) => <option key={k}>{k}</option>)}</select></div>}</Field>
              <div className="self-end"><Check label="Offer at registration" checked={v.is_active} onChange={(is_active) => setV({ ...v, is_active })} /></div>
            </div>
          </Panel>
          <Panel>
            <h2 className="mb-1 text-xl">Modules</h2>
            <p className="mb-3 text-soft">On: works from the first day. Offered: suggested when a business is created, but left off.</p>
            {all.filter((m) => !m.is_core && m.is_active).map((m) => {
              const choice = on.has(m.key) ? 'on' : offered.has(m.key) ? 'offered' : 'no'
              const forced = !state.has(m.key) && choice !== 'no'
              return (
                <div key={m.key} className="flex flex-wrap items-center justify-between gap-x-4 border-t border-rule py-1.5">
                  <span>{m.name}{forced && <span className="text-soft"> (needed by another module)</span>}</span>
                  <select aria-label={m.name} className="control !w-40" value={choice} disabled={forced} onChange={(e) => setModule(m.key, e.target.value)}><option value="no">Not offered</option><option value="offered">Offered</option><option value="on">On</option></select>
                </div>
              )
            })}
          </Panel>
          <Panel>
            <h2 className="mb-3 text-xl">Extra home screen panels</h2>
            {usable.widgets.filter((w) => !w.always).length === 0 && <p className="text-soft">These modules add none.</p>}
            {usable.widgets.filter((w) => !w.always).map((w) => <Check key={w.key} label={w.label} checked={v.widgets.includes(w.key)} onChange={(yes) => setV({ ...v, widgets: yes ? [...v.widgets, w.key] : v.widgets.filter((x) => x !== w.key) })} />)}
          </Panel>
        </div>
        <div className="min-w-0 space-y-6">
          <section>
            <div className="mb-3 flex flex-wrap items-end justify-between gap-3"><h2 className="text-xl">Bill</h2>
              <Field label="Columns for">{(p) => <select {...p} className="control" value={type} onChange={(e) => setType(e.target.value)}><option value="default">Every document</option>{catalogue.document_types.map((d) => <option key={d.key} value={d.key}>{d.name}</option>)}</select>}</Field></div>
            <BillSheet business={v.name} title={type === 'default' ? 'Tax invoice' : catalogue.document_types.find((d) => d.key === type)!.name} rows={2} columns={now.columns.length ? columns.filter((k) => now.columns.some((c) => c.key === k)).map((k) => known.get(k)!) : []} />
            <Panel className="mt-2">
              {!own && <p className="text-soft">Same as every document. Change something here to give it columns of its own.</p>}
              {type !== 'default' && own && <Button look="quiet" onClick={() => { const { [type]: _, ...rest } = v.document_columns; setV({ ...v, document_columns: rest }) }}>Use the same as every document</Button>}
              <ul className="grid gap-x-6 sm:grid-cols-2">
                {[...columns.filter((k) => known.has(k)), ...usable.columns.map((c) => c.key).filter((k) => !columns.includes(k))].map((key) => {
                  const at = columns.indexOf(key), name = known.get(key)!.label
                  return <li key={key} className="flex items-center justify-between"><Check label={name} checked={at >= 0} disabled={at >= 0 && columns.length === 1} onChange={(yes) => setColumns(yes ? [...columns, key] : columns.filter((k) => k !== key))} />
                    {at >= 0 && <span className="flex text-carbon"><button type="button" className="rounded-control p-3 hover:bg-carbon-wash disabled:opacity-30" disabled={at === 0} aria-label={`Move ${name} earlier`} onClick={() => move(at, -1)}><ArrowUp size={16} /></button><button type="button" className="rounded-control p-3 hover:bg-carbon-wash disabled:opacity-30" disabled={at === columns.length - 1} aria-label={`Move ${name} later`} onClick={() => move(at, 1)}><ArrowDown size={16} /></button></span>}</li>
                })}
              </ul>
            </Panel>
          </section>
          <section aria-label="Product form preview"><h2 className="mb-3 text-xl">Product form</h2><Panel><DynamicForm key={[...on].join()} fields={now.fields} readOnly /></Panel></section>
        </div>
      </div>
    </form>
  )
}

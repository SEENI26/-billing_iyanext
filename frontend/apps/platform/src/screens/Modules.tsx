import { ApiError, Button, Dialog, type Entity, Field, type FieldType, Notice, PageTitle, Tag } from '@iyanext/ui'
import { ChevronDown } from 'lucide-react'
import { useState } from 'react'
import { api, problemOf, useAct } from '../api'
import { type Catalogue, type CatalogueField, type CatalogueModule, useCatalogue } from '../catalogue'
import { Check, Loaded } from './parts'

const TYPES: Record<FieldType, string> = { text: 'Text', number: 'Whole number', decimal: 'Number with decimals', date: 'Date', boolean: 'Yes or no', select: 'One choice', multiselect: 'Several choices' }
const ENTITIES: Record<Entity, string> = { product: 'Products', customer: 'Customers', supplier: 'Suppliers', document: 'Bills', document_line: 'Bill lines' }
const GROUPS: Record<string, string> = { core: 'Always on', products: 'Products', stock: 'Stock', people: 'Customers and suppliers', buying: 'Buying', selling: 'Selling', accounts: 'Payments and accounts', service: 'Service', compliance: 'GST and compliance' }
type Editing = { module: CatalogueModule | null } | { field: CatalogueField | null; of: CatalogueModule }

export function Modules() {
  const catalogue = useCatalogue()
  const [editing, setEditing] = useState<Editing | null>(null)
  const title = !editing ? '' : 'module' in editing ? (editing.module ? `Edit ${editing.module.name}` : 'Add module') : editing.field ? `Edit ${editing.field.label}` : `Add a field to ${editing.of.name}`
  return (
    <>
      <PageTitle about="A module switches on abilities that are already in the software, and the fields that go with them." action={<Button onClick={() => setEditing({ module: null })}>Add module</Button>}>Modules and fields</PageTitle>
      <Loaded query={catalogue}>{(c) => (
        <>
          {[...new Set(c.data.map((m) => m.group))].map((group) => (
            <section key={group} className="mb-8">
              <h2 className="mb-3 text-xl">{GROUPS[group] ?? group}</h2>
              <div className="card divide-y divide-rule overflow-hidden">
                {c.data.filter((m) => m.group === group).map((m) => (
                  <details key={m.key} className="group">
                    <summary className="flex cursor-pointer flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3.5 transition-colors hover:bg-carbon-wash/60 focus-visible:-outline-offset-2 sm:px-6 [&::-webkit-details-marker]:hidden"><span className="font-semibold">{m.name}</span>{!m.is_active && <Tag tone="warn">Off for everyone</Tag>}{!m.is_built && <Tag>Not built yet</Tag>}{m.requires_gstin && <Tag>Needs a GSTIN</Tag>}<span className="ml-auto flex items-center gap-3 whitespace-nowrap text-soft">{m.fields.length} {m.fields.length === 1 ? 'field' : 'fields'}<ChevronDown size={18} aria-hidden className="shrink-0 transition-transform group-open:rotate-180" /></span></summary>
                    <div className="space-y-3 px-4 pb-4 sm:px-6">
                      <p className="text-soft">{m.description}</p>
                      <ul>{m.fields.map((f) => <li key={f.id} className="flex flex-wrap items-center gap-x-4 border-t border-rule py-1"><span className="min-w-44 flex-1">{f.label} <span className="text-soft">{f.label_ta}</span></span><span className="text-soft">{ENTITIES[f.entity]}, {TYPES[f.type].toLowerCase()}{f.is_required && ', must fill'}</span><Button look="quiet" onClick={() => setEditing({ field: f, of: m })} aria-label={`Edit field ${f.label}`}>Edit</Button></li>)}</ul>
                      <div className="flex gap-3"><Button look="plain" onClick={() => setEditing({ module: m })}>Edit module</Button><Button look="plain" onClick={() => setEditing({ field: null, of: m })}>Add field</Button></div>
                    </div>
                  </details>
                ))}
              </div>
            </section>
          ))}
          <Dialog open={editing !== null} onClose={() => setEditing(null)} title={title}>{editing && ('module' in editing ? <ModuleForm module={editing.module} catalogue={c} onDone={() => setEditing(null)} /> : <FieldForm field={editing.field} of={editing.of} onDone={() => setEditing(null)} />)}</Dialog>
        </>
      )}</Loaded>
    </>
  )
}

function ModuleForm({ module, catalogue, onDone }: { module: CatalogueModule | null; catalogue: Catalogue; onDone: () => void }) {
  const [v, setV] = useState(() => module ?? { name: '', name_ta: '', description: '', description_ta: '', group: 'products', requires_gstin: false, is_active: true, capabilities: [] as string[], needs: [] as string[] })
  const save = useAct(() => { const { name, name_ta, description, description_ta, group, requires_gstin, is_active, capabilities, needs } = v; const body = { name, name_ta, description, description_ta, group, requires_gstin, is_active, capabilities, needs }; return module ? api.put(`/modules/${module.id}`, body) : api.post('/modules', body) }, module ? 'Module saved' : 'Module added', onDone)
  const wrong = save.error instanceof ApiError ? save.error.errors : {}
  const toggle = (list: 'capabilities' | 'needs', key: string, on: boolean) => setV({ ...v, [list]: on ? [...v[list], key] : v[list].filter((k) => k !== key) })
  return (
    <form noValidate className="space-y-4" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      {save.error && <Notice tone="bad">{Object.values(wrong)[0]?.[0] ?? problemOf(save.error)}</Notice>}
      {([['name', 'Name'], ['name_ta', 'Name in Tamil'], ['description', 'Description'], ['description_ta', 'Description in Tamil']] as const).map(([k, label]) => <Field key={k} label={label} error={wrong[k]?.[0]}>{(p) => <input {...p} className="control" value={v[k]} onChange={(e) => setV({ ...v, [k]: e.target.value })} />}</Field>)}
      <Field label="Group">{(p) => <select {...p} className="control" value={v.group} onChange={(e) => setV({ ...v, group: e.target.value })}>{Object.entries(GROUPS).filter(([k]) => k !== 'core' || module?.is_core).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>}</Field>
      <div>{!module?.is_core && <Check label="Available" checked={v.is_active} onChange={(is_active) => setV({ ...v, is_active })} />}<Check label="Only for businesses with a GSTIN" checked={v.requires_gstin} onChange={(requires_gstin) => setV({ ...v, requires_gstin })} /></div>
      <fieldset><legend className="font-medium">Abilities it switches on</legend>{catalogue.capabilities.map((c) => <Check key={c.key} label={c.description} checked={v.capabilities.includes(c.key)} onChange={(on) => toggle('capabilities', c.key, on)} />)}</fieldset>
      <fieldset><legend className="font-medium">Other modules it needs</legend>{catalogue.data.filter((m) => m.key !== module?.key).map((m) => <Check key={m.key} label={m.name} checked={v.needs.includes(m.key)} onChange={(on) => toggle('needs', m.key, on)} />)}</fieldset>
      <Button type="submit" busy={save.isPending}>{module ? 'Save module' : 'Add module'}</Button>
    </form>
  )
}

function FieldForm({ field, of, onDone }: { field: CatalogueField | null; of: CatalogueModule; onDone: () => void }) {
  const [v, setV] = useState(() => ({
    label: field?.label ?? '', label_ta: field?.label_ta ?? '', unit: field?.unit ?? '', entity: field?.entity ?? ('product' as Entity), type: field?.type ?? ('text' as FieldType),
    is_required: field?.is_required ?? false, is_searchable: field?.is_searchable ?? false, show_in_list: field?.show_in_list ?? false,
    min: String(field?.rules?.min ?? ''), max: String(field?.rules?.max ?? ''), options: (field?.options ?? []).map((o) => ({ ...o })),
  }))
  const choice = v.type === 'select' || v.type === 'multiselect'
  const save = useAct(() => {
    // A pattern is set in code only, so keep it out of what the console sends.
    const rules = { ...(v.min !== '' ? { min: Number(v.min) } : {}), ...(v.max !== '' ? { max: Number(v.max) } : {}) }
    const body = { label: v.label, label_ta: v.label_ta, unit: v.unit || null, is_required: v.is_required, is_searchable: v.is_searchable, show_in_list: v.show_in_list, rules: Object.keys(rules).length ? rules : null, options: choice ? v.options.map((o) => ({ ...o, value: o.value || o.label })) : null }
    return field ? api.put(`/fields/${field.id}`, body) : api.post('/fields', { ...body, module: of.key, entity: v.entity, type: v.type })
  }, field ? 'Field saved' : 'Field added', onDone)
  const wrong = save.error instanceof ApiError ? save.error.errors : {}
  const setOption = (at: number, change: object) => setV({ ...v, options: v.options.map((o, i) => (i === at ? { ...o, ...change } : o)) })
  return (
    <form noValidate className="space-y-4" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      {save.error && <Notice tone="bad">{Object.values(wrong)[0]?.[0] ?? problemOf(save.error)}</Notice>}
      <Field label="Name" error={wrong.label?.[0]}>{(p) => <input {...p} className="control" value={v.label} onChange={(e) => setV({ ...v, label: e.target.value })} />}</Field>
      <Field label="Name in Tamil" error={wrong.label_ta?.[0]}>{(p) => <input {...p} lang="ta" className="control" value={v.label_ta} onChange={(e) => setV({ ...v, label_ta: e.target.value })} />}</Field>
      <div className="grid grid-cols-2 gap-4">
        <Field label="Used on">{(p) => <select {...p} className="control" disabled={Boolean(field)} value={v.entity} onChange={(e) => setV({ ...v, entity: e.target.value as Entity })}>{Object.entries(ENTITIES).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>}</Field>
        <Field label="Kind of answer" hint={field && 'Cannot change once saved'}>{(p) => <select {...p} className="control" disabled={Boolean(field)} value={v.type} onChange={(e) => setV({ ...v, type: e.target.value as FieldType })}>{Object.entries(TYPES).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>}</Field>
      </div>
      {['text', 'number', 'decimal'].includes(v.type) && <div className="grid grid-cols-3 gap-4">
        {([['min', v.type === 'text' ? 'Fewest letters' : 'Smallest'], ['max', v.type === 'text' ? 'Most letters' : 'Largest'], ['unit', 'Unit']] as const).map(([k, label]) => <Field key={k} label={label} error={wrong[k === 'unit' ? k : `rules.${k}`]?.[0]}>{(p) => <input {...p} className="control" value={v[k]} onChange={(e) => setV({ ...v, [k]: e.target.value })} />}</Field>)}
      </div>}
      {choice && <fieldset className="space-y-2"><legend className="mb-1 font-medium">Choices</legend>
        {v.options.map((o, i) => <div key={i} className="flex gap-2"><input aria-label={`Choice ${i + 1}`} className="control" value={o.label} onChange={(e) => setOption(i, { label: e.target.value })} /><input aria-label={`Choice ${i + 1} in Tamil`} lang="ta" className="control" value={o.label_ta} onChange={(e) => setOption(i, { label_ta: e.target.value })} /><Button look="quiet" aria-label={`Remove choice ${i + 1}`} onClick={() => setV({ ...v, options: v.options.filter((_, x) => x !== i) })}>Remove</Button></div>)}
        <Button look="plain" onClick={() => setV({ ...v, options: [...v.options, { value: '', label: '', label_ta: '' }] })}>Add choice</Button></fieldset>}
      <div><Check label="Must be filled in" disabled={field?.is_locked} checked={v.is_required} onChange={(is_required) => setV({ ...v, is_required })} /><Check label="Can be searched" checked={v.is_searchable} onChange={(is_searchable) => setV({ ...v, is_searchable })} /><Check label="Show in lists" checked={v.show_in_list} onChange={(show_in_list) => setV({ ...v, show_in_list })} /></div>
      <Button type="submit" busy={save.isPending}>{field ? 'Save field' : 'Add field'}</Button>
    </form>
  )
}

import { Button, Dialog, type Entity, Field, type FieldType, LoadError, Loading, Notice, PageTitle, placeErrors, Switch, Tag, useLanguage, useToast } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { api, read } from '../../api'
import { refreshConfig, useApp } from '../../session'
import { useSave } from './parts'

interface Row { id: number; entity: Entity; key: string; type: FieldType; is_custom: boolean; is_locked: boolean; is_hidden: boolean; is_required: boolean; label: string; label_ta: string; default_label: string; default_label_ta: string; options?: { value: string }[] | null }

const ENTITIES: Entity[] = ['product', 'customer', 'supplier', 'document', 'document_line']
const TYPES: FieldType[] = ['text', 'number', 'decimal', 'date', 'boolean', 'select', 'multiselect']
const pathOf = (r: Row) => (r.is_custom ? `/settings/custom-fields/${r.id}` : `/settings/fields/${r.id}`)

export default function Fields() {
  const { t, label } = useLanguage()
  const { can } = useApp()
  const editable = can('settings.edit')
  const [entity, setEntity] = useState<Entity>('product')
  const [editing, setEditing] = useState<Row | 'new' | null>(null)
  const fields = useQuery({ queryKey: ['settings', 'fields'], queryFn: () => read<Row[]>('/settings/fields') })
  const save = useSave(({ row, change }: { row: Row; change: Partial<Row> }) => api.patch(pathOf(row), change))
  const rows = fields.data?.filter((f) => f.entity === entity) ?? []

  return (
    <>
      <PageTitle about={t('fields_about')} action={editable && <Button onClick={() => setEditing('new')}>{t('add_field')}</Button>}>{t('fields')}</PageTitle>
      <div role="tablist" aria-label={t('fields')} className="mb-4 flex gap-1 overflow-x-auto pb-1">
        {ENTITIES.map((e) => <button key={e} type="button" role="tab" aria-selected={e === entity} onClick={() => setEntity(e)} className={`min-h-11 shrink-0 rounded-control px-3 ${e === entity ? 'bg-carbon font-semibold text-white' : 'text-carbon hover:bg-carbon-wash'}`}>{t(`entity_${e}`)}</button>)}
      </div>
      {fields.isPending ? <Loading /> : fields.error ? <LoadError error={fields.error} onRetry={() => void fields.refetch()} /> : rows.length === 0 ? <p className="py-6 text-soft">{t('no_fields')}</p> : (
        <ul className="divide-y divide-rule rounded-control bg-white">
          {rows.map((r) => (
            <li key={`${r.is_custom}-${r.id}`} className="flex flex-wrap items-center gap-x-5 gap-y-1 px-4 py-3 sm:px-6">
              <div className="min-w-40 flex-1 basis-full sm:basis-0"><p className={`font-semibold ${r.is_hidden ? 'text-soft line-through' : ''}`}>{label(r)}</p><p className="text-soft">{t(`type_${r.type}`)}{r.is_custom && <> <Tag>{t('your_own')}</Tag></>}</p></div>
              {r.is_locked ? <p className="py-2 text-soft">{t('always_needed')}</p> : (
                <>
                  <Switch label={t('show')} checked={!r.is_hidden} disabled={!editable || save.isPending} onChange={(on) => save.mutate({ row: r, change: { is_hidden: !on } })} />
                  <Switch label={t('required')} checked={r.is_required} disabled={!editable || r.is_hidden || save.isPending} onChange={(on) => save.mutate({ row: r, change: { is_required: on } })} />
                </>
              )}
              {editable && <Button look="quiet" onClick={() => setEditing(r)} aria-label={t('rename_field', { field: label(r) })}>{t('rename')}</Button>}
            </li>
          ))}
        </ul>
      )}
      <Dialog open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? t('add_field') : editing ? t('rename_field', { field: label(editing) }) : ''}>
        {editing && <FieldForm key={editing === 'new' ? 'new' : editing.id} row={editing === 'new' ? null : editing} entity={entity} onDone={() => setEditing(null)} />}
      </Dialog>
    </>
  )
}

function FieldForm({ row, entity, onDone }: { row: Row | null; entity: Entity; onDone: () => void }) {
  const { t } = useLanguage()
  const toast = useToast()
  const [problem, setProblem] = useState<string | null>(null)
  const { register, handleSubmit, watch, setError, formState: { errors, isSubmitting } } = useForm({ defaultValues: { entity, type: 'text' as FieldType, label: row?.label ?? '', label_ta: row?.label_ta ?? '', options: '', is_required: false } })
  const choice = ['select', 'multiselect'].includes(watch('type'))
  const submit = handleSubmit(async (v) => {
    try {
      const names = { label: v.label, label_ta: v.label_ta || null }
      if (row) await api.patch(pathOf(row), row.is_custom ? { ...names, label_ta: v.label_ta || v.label } : names)
      else await api.post('/settings/custom-fields', { ...names, entity: v.entity, type: v.type, is_required: v.is_required, ...(choice ? { options: v.options.split('\n').map((o) => o.trim()).filter(Boolean) } : {}) })
      await refreshConfig()
      toast.show(t('saved'))
      onDone()
    } catch (e) { setProblem(placeErrors(e, setError, ['label', 'label_ta', 'options', 'type'])) }
  })
  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      {problem && <Notice tone="bad">{problem}</Notice>}
      <Field label={t('name_english')} error={errors.label?.message}>{(p) => <input {...p} className="control" {...register('label', row && !row.is_custom ? {} : { required: t('fill_this') })} />}</Field>
      <Field label={t('name_tamil')} optional error={errors.label_ta?.message}>{(p) => <input {...p} lang="ta" className="control" {...register('label_ta')} />}</Field>
      {!row && (
        <>
          <Field label={t('used_on')}>{(p) => <select {...p} className="control" {...register('entity')}>{ENTITIES.map((e) => <option key={e} value={e}>{t(`entity_${e}`)}</option>)}</select>}</Field>
          <Field label={t('kind_of_answer')} error={errors.type?.message}>{(p) => <select {...p} className="control" {...register('type')}>{TYPES.map((x) => <option key={x} value={x}>{t(`type_${x}`)}</option>)}</select>}</Field>
          {choice && <Field label={t('choices')} hint={t('choices_hint')} error={errors.options?.message}>{(p) => <textarea {...p} rows={4} className="control" {...register('options', { validate: (v) => !choice || v.trim() !== '' || t('fill_this') })} />}</Field>}
          <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-5 accent-carbon" {...register('is_required')} />{t('must_be_filled')}</label>
        </>
      )}
      <Button type="submit" busy={isSubmitting}>{t(row ? 'save' : 'add_field')}</Button>
    </form>
  )
}

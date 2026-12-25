import { ApiError, Button, difference, Field, messageOf, negated, Notice, PageTitle, Panel, Picker, quantity, SaveBar, useLanguage, useToast } from '@iyanext/ui'
import { useMutation } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { useNavigate } from 'react-router'
import { api, read } from '../../api'
import { useApp } from '../../session'
import { BackLink, refreshRecords } from '../../records'
import type { Product } from '../products/shared'

export const REASONS = ['damaged', 'lost', 'own_use', 'found', 'count', 'other'] as const
type Reason = (typeof REASONS)[number]
interface Line { id: number; name: string; unit: string; onRecord: string | null; typed: string }

/** Written out because crypto.randomUUID is missing on plain http inside a shop's own network. */
function newKey(): string {
  const b = crypto.getRandomValues(new Uint8Array(16))
  b[6] = (b[6]! & 0x0f) | 0x40
  b[8] = (b[8]! & 0x3f) | 0x80
  const hex = [...b].map((x) => x.toString(16).padStart(2, '0')).join('')
  return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-')
}
const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}` }

export function AdjustmentForm() {
  const { t } = useLanguage()
  const { can } = useApp()
  const navigate = useNavigate()
  const toast = useToast()
  // One key for one opened form: however often Save is pressed, it is saved once.
  const [key] = useState(newKey)
  const [reason, setReason] = useState<Reason | ''>('')
  const [out, setOut] = useState(true)
  const [date, setDate] = useState(today)
  const [note, setNote] = useState('')
  const [lines, setLines] = useState<Line[]>([])
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [problem, setProblem] = useState<string | null>(null)
  const picker = useRef<HTMLInputElement>(null)
  const boxes = useRef(new Map<number, HTMLInputElement>())
  const counting = reason === 'count'
  const takesOut = reason === 'damaged' || reason === 'lost' || reason === 'own_use' || (reason === 'other' && out)
  const question = t(counting ? 'how_many_there' : takesOut ? 'how_many_went' : 'how_many_came')

  const save = useMutation({
    mutationFn: async () => {
      const reply = await api.post<{ data: { status: string } }>('/stock/adjustments', {
        client_key: key, reason, note: note.trim() || null, adjusted_on: date,
        lines: lines.map((l) => ({ product_id: l.id, ...(counting ? { counted: l.typed.trim() } : { change: takesOut ? negated(l.typed) : l.typed.trim() }) })),
      })
      await refreshRecords()
      // 200 instead of 201: an earlier try had arrived although its answer never did, and that one counts.
      return { ...reply.data.data, earlier: reply.status === 200 }
    },
    onSuccess: (saved) => { toast.show(t(saved.earlier ? 'already_saved' : saved.status === 'waiting' ? 'sent_for_approval' : 'saved')); void navigate('/stock/adjustments', { replace: true }) },
    onError: (e) => {
      const found: Record<string, string> = {}
      const loose: string[] = []
      for (const [name, messages] of Object.entries(e instanceof ApiError ? e.errors : {})) {
        const line = /^lines\.(\d+)\./.exec(name)
        if (line) found[`line${lines[Number(line[1])]?.id}`] = messages[0]!
        else if (['reason', 'note', 'adjusted_on'].includes(name)) found[name] = messages[0]!
        else loose.push(messages[0]!)
      }
      setErrors(found)
      setProblem(loose[0] ?? (Object.keys(found).length ? null : messageOf(e, t('something_wrong'))))
    },
  })

  const submit = () => {
    const found: Record<string, string> = {}
    if (!reason) found.reason = t('fill_this')
    if (reason === 'other' && !note.trim()) found.note = t('fill_this')
    if (!lines.length) found.lines = t('add_one_product')
    for (const l of lines) {
      const amount = difference(l.typed, '0')
      if (amount === null || amount.startsWith('-') || (!counting && amount === '0')) found[`line${l.id}`] = t('valid_quantity')
    }
    setErrors(found)
    setProblem(null)
    const wrong = lines.find((l) => found[`line${l.id}`])
    if (wrong) boxes.current.get(wrong.id)?.focus()
    if (Object.keys(found).length === 0) save.mutate()
  }
  const add = (p: Product) => {
    if (lines.some((l) => l.id === p.id)) return boxes.current.get(p.id)?.focus()
    setLines([...lines, { id: p.id, name: String(p.values.name), unit: String(p.values.unit ?? ''), onRecord: p.stock?.quantity ?? null, typed: '' }])
    setErrors(({ lines: _, ...rest }) => rest)
  }
  const explain = (l: Line) => {
    if (l.onRecord === null) return ''
    const values = { record: quantity(l.onRecord, l.unit) }
    if (!counting) return t('on_record', values)
    const change = difference(l.typed, l.onRecord)
    if (change === null) return t('on_record', values)
    if (change === '0') return t('as_on_record', values)
    return t(change.startsWith('-') ? 'less_than_record' : 'more_than_record', { ...values, change: quantity(change.replace('-', ''), l.unit) })
  }

  return (
    <>
      <BackLink to="/stock" />
      <PageTitle about={t(can('stock.approve') ? 'correct_stock_about' : 'correct_stock_waits')}>{t('correct_stock')}</PageTitle>
      <form noValidate onSubmit={(e) => { e.preventDefault(); submit() }} className="space-y-6">
        <Panel>
          <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2">
            <Field label={t('what_happened')} error={errors.reason}>{(p) => <select {...p} className="control" value={reason} onChange={(e) => setReason(e.target.value as Reason)}><option value="">{t('choose')}</option>{REASONS.map((r) => <option key={r} value={r}>{t(`reason_${r}`)}</option>)}</select>}</Field>
            <Field label={t('bill_date')} error={errors.adjusted_on}>{(p) => <input {...p} type="date" className="control" max={today()} value={date} onChange={(e) => setDate(e.target.value)} />}</Field>
            {reason === 'other' && <Field label={t('which_way')}>{(p) => <select {...p} className="control" value={out ? 'out' : 'in'} onChange={(e) => setOut(e.target.value === 'out')}><option value="out">{t('taken_out')}</option><option value="in">{t('put_in')}</option></select>}</Field>}
            <Field label={t('note')} optional={reason !== 'other'} error={errors.note} className="sm:col-span-2">{(p) => <input {...p} className="control" maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />}</Field>
          </div>
        </Panel>
        {reason && (
          <Panel>
            <div className="max-w-xl">
              <Picker<Product> inputRef={picker} label={t('add_a_product')} hint={t('type_or_scan')} error={errors.lines} onPick={add} name={(p) => String(p.values.name)} about={(p) => p.stock && quantity(p.stock.quantity, p.values.unit as string)}
                exact={(p, q) => [p.values.code, p.values.barcode].some((v) => String(v ?? '').toLowerCase() === q.toLowerCase())}
                search={async (q) => (await read<Product[]>('/products/search', { q })).filter((p) => p.stock?.status !== 'service')} />
            </div>
            {lines.length > 0 && (
              <ul className="mt-5 divide-y divide-rule border-t border-rule">
                {lines.map((l) => (
                  <li key={l.id} className="flex flex-wrap items-start gap-x-4 gap-y-2 py-4">
                    <p className="min-w-40 flex-1 break-words pt-1 font-semibold">{l.name}</p>
                    <Field label={`${question}${l.unit && ` (${l.unit})`}`} error={errors[`line${l.id}`]} hint={explain(l)} className="w-full sm:w-72">
                      {(p) => <input {...p} aria-label={`${question} ${l.name}`} ref={(box) => { if (box) boxes.current.set(l.id, box); else boxes.current.delete(l.id) }} autoFocus inputMode="decimal" className="control figures" value={l.typed}
                        onChange={(e) => setLines(lines.map((x) => (x === l ? { ...x, typed: e.target.value } : x)))} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); picker.current?.focus() } }} />}
                    </Field>
                    <Button look="quiet" className="sm:mt-7" aria-label={`${t('remove')}, ${l.name}`} onClick={() => setLines(lines.filter((x) => x !== l))}>{t('remove')}</Button>
                  </li>
                ))}
              </ul>
            )}
          </Panel>
        )}
        <SaveBar>{problem && <div className="w-full"><Notice tone="bad">{problem}</Notice></div>}<Button type="submit" busy={save.isPending}>{t(can('stock.approve') ? 'save' : 'send_for_approval')}</Button></SaveBar>
      </form>
    </>
  )
}

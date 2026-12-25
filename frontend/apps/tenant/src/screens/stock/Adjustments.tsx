import { Button, Dialog, Field, LoadError, Loading, messageOf, Notice, Pager, quantity, Tag, useLanguage } from '@iyanext/ui'
import { useState } from 'react'
import { api } from '../../api'
import { useApp } from '../../session'
import { Empty, useAct, useListPage } from '../../records'

interface Adjustment {
  id: number; reason: string; note: string | null; status: 'waiting' | 'applied' | 'rejected'; adjusted_on: string; created_by: string | null; decided_by: string | null; decision_note: string | null
  lines: { product_id: number; name: string; unit: string; change: string; counted: string | null; system_quantity: string }[]
}
const tones = { waiting: 'warn', applied: 'good', rejected: 'bad' } as const

export function Adjustments({ waiting }: { waiting?: boolean }) {
  const { t, date } = useLanguage()
  const { can } = useApp()
  const { list, setPage } = useListPage<Adjustment>('/stock/adjustments', [], waiting ? { status: 'waiting' } : {})
  const [refusing, setRefusing] = useState<Adjustment | null>(null)
  const approve = useAct((id: number) => api.post(`/stock/adjustments/${id}/approve`), { said: t('approved') })
  if (list.error) return <LoadError error={list.error} onRetry={() => void list.refetch()} />
  if (!list.data) return <Loading />
  if (list.data.data.length === 0) return <Empty>{t(waiting ? 'nothing_waiting' : 'no_corrections')}</Empty>
  return (
    <>
      <ul className="divide-y divide-rule rounded-control bg-white">
        {list.data.data.map((a) => (
          <li key={a.id} className="px-4 py-4 sm:px-6">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
              <h2 className="text-lg">{t(`reason_${a.reason}`)} <Tag tone={tones[a.status]}>{t(`correction_${a.status}`)}</Tag></h2>
              <p className="text-soft">{date(a.adjusted_on)}, {a.created_by}</p>
            </div>
            {a.note && <p className="break-words">{a.note}</p>}
            <ul className="mt-2 space-y-1">
              {a.lines.map((l) => <li key={l.product_id} className="flex flex-wrap gap-x-3"><span className="break-words">{l.name}</span><span className="figures font-semibold">{l.change.startsWith('-') ? '' : '+'}{quantity(l.change, l.unit)}</span>{l.counted !== null && <span className="figures text-soft">{t('counted_of', { counted: quantity(l.counted), record: quantity(l.system_quantity) })}</span>}</li>)}
            </ul>
            {a.status === 'rejected' && <p className="mt-2 break-words text-soft">{t('refused_because', { name: a.decided_by ?? '', note: a.decision_note ?? '' })}</p>}
            {a.status === 'waiting' && can('stock.approve') && (
              <div className="mt-3 flex flex-wrap gap-3">
                <Button busy={approve.isPending && approve.variables === a.id} onClick={() => approve.mutate(a.id)}>{t('action_approve')}</Button>
                <Button look="plain" onClick={() => setRefusing(a)}>{t('refuse')}</Button>
              </div>
            )}
          </li>
        ))}
      </ul>
      <Pager meta={list.data.meta} onPage={setPage} />
      <Dialog open={refusing !== null} onClose={() => setRefusing(null)} title={t('refuse_correction')}>{refusing && <Refuse id={refusing.id} onDone={() => setRefusing(null)} />}</Dialog>
    </>
  )
}

function Refuse({ id, onDone }: { id: number; onDone: () => void }) {
  const { t } = useLanguage()
  const [note, setNote] = useState('')
  const [missing, setMissing] = useState(false)
  const refuse = useAct(() => api.post(`/stock/adjustments/${id}/reject`, { note: note.trim() }), { said: t('refused'), onDone })
  return (
    <form noValidate className="space-y-4" onSubmit={(e) => { e.preventDefault(); setMissing(!note.trim()); if (note.trim()) refuse.mutate() }}>
      {refuse.error && <Notice tone="bad">{messageOf(refuse.error, t('something_wrong'))}</Notice>}
      <Field label={t('why_refused')} error={missing ? t('fill_this') : undefined}>{(p) => <input {...p} autoFocus className="control" maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />}</Field>
      <Button type="submit" look="danger" busy={refuse.isPending}>{t('refuse')}</Button>
    </form>
  )
}

import { ApiError, Button, buttonLook, DataList, LoadError, Loading, messageOf, Notice, PageTitle, Panel, useLanguage } from '@iyanext/ui'
import { useMutation, useQuery } from '@tanstack/react-query'
import { useEffect, useRef } from 'react'
import { Link, useSearchParams } from 'react-router'
import { api, read } from '../../api'
import { BackLink, refreshRecords } from '../../records'

type Kind = 'products' | 'customers' | 'suppliers'
interface Run { id: number; kind: Kind; status: 'checking' | 'ready' | 'importing' | 'done' | 'failed'; file_name: string; position: number; ignored: string[]; counts: { total: number; new: number; exists: number; problem: number }; problems: { line: number; errors: string[] }[] }
const working = (run?: Run) => run?.status === 'checking' || run?.status === 'importing'

/** The run is named in the address, so leaving or reloading the page loses nothing. */
export function Import({ kind }: { kind: Kind }) {
  const { t } = useLanguage()
  const [params, setParams] = useSearchParams()
  const id = params.get('run')
  const run = useQuery({ queryKey: ['import', id], enabled: Boolean(id), queryFn: () => read<Run>(`/imports/${id}`), refetchInterval: (query) => (working(query.state.data) ? 2000 : false), staleTime: 0 })
  const status = run.data?.status
  useEffect(() => { if (status === 'done') void refreshRecords() }, [status])

  return (
    <>
      <BackLink to={`/${kind}`} />
      <PageTitle about={t('import_about')}>{t(`import_${kind}`)}</PageTitle>
      {!id ? <Choose kind={kind} onSent={(sent) => setParams({ run: String(sent) }, { replace: true })} />
        : run.error ? <LoadError error={run.error} onRetry={() => void run.refetch()} />
        : !run.data ? <Loading /> : <Progress run={run.data} onChanged={() => void run.refetch()} onAgain={() => setParams({}, { replace: true })} />}
    </>
  )
}

const Step = ({ n }: { n: number }) => <span aria-hidden className="figures grid size-10 shrink-0 place-items-center rounded-full bg-carbon-wash text-lg font-semibold text-carbon">{n}</span>

function Choose({ kind, onSent }: { kind: Kind; onSent: (id: number) => void }) {
  const { t } = useLanguage()
  const input = useRef<HTMLInputElement>(null)
  const send = useMutation({
    mutationFn: async (file: File) => {
      const body = new FormData()
      body.append('kind', kind)
      body.append('file', file)
      return (await api.post<{ data: Run }>('/imports', body)).data.data.id
    },
    onSuccess: onSent,
  })
  const problem = send.error instanceof ApiError ? send.error.errors.file?.[0] ?? send.error.message : send.error && messageOf(send.error, t('something_wrong'))
  return (
    <div className="space-y-4">
      {problem && <Notice tone="bad">{problem}</Notice>}
      <Panel className="flex gap-4"><Step n={1} /><div className="min-w-0">
        <h2 className="text-xl">{t('import_sheet')}</h2>
        <p className="mb-4 mt-1 max-w-2xl text-soft">{t('import_sheet_about')}</p>
        <a href={`/api/v1/imports/sample/${kind}`} download className={buttonLook('plain')}>{t('download_sheet')}</a>
      </div></Panel>
      <Panel className="flex gap-4"><Step n={2} /><div className="min-w-0">
        <h2 className="text-xl">{t('import_send')}</h2>
        <p className="mb-4 mt-1 max-w-2xl text-soft">{t('import_send_about')}</p>
        <input ref={input} type="file" accept=".csv,text/csv" className="sr-only" tabIndex={-1} aria-label={t('choose_file')} onChange={(e) => { const file = e.target.files?.[0]; if (file) send.mutate(file); e.target.value = '' }} />
        <Button busy={send.isPending} onClick={() => input.current?.click()}>{t(send.isPending ? 'sending' : 'choose_file')}</Button>
      </div></Panel>
    </div>
  )
}

function Progress({ run, onChanged, onAgain }: { run: Run; onChanged: () => void; onAgain: () => void }) {
  const { t } = useLanguage()
  const { counts } = run
  const confirm = useMutation({ mutationFn: () => api.post(`/imports/${run.id}/confirm`), onSettled: onChanged })
  const again = <Button look="plain" onClick={onAgain}>{t('choose_another_file')}</Button>

  if (run.status === 'failed') return <Notice tone="bad" action={again}>{t('import_failed')}</Notice>
  if (working(run)) {
    return (
      <Panel>
        <p role="status" className="mb-3 font-medium">{t(run.status === 'checking' ? 'checking_rows' : 'importing_rows', { done: run.position, total: counts.total })}</p>
        <progress className="h-3 w-full overflow-hidden rounded-full accent-carbon" max={counts.total} value={run.position} aria-label={run.file_name} />
        <p className="mt-2 text-soft">{t('import_goes_on')}</p>
      </Panel>
    )
  }
  const done = run.status === 'done'
  return (
    <div className="space-y-6">
      {confirm.error && <Notice tone="bad">{messageOf(confirm.error, t('something_wrong'))}</Notice>}
      <Panel>
        <h2 className="break-words text-xl">{run.file_name}</h2>
        <ul className="figures mt-2 space-y-1">
          <li className="font-semibold">{t(done ? 'rows_brought_in' : 'rows_new', { count: counts.new })}</li>
          {counts.exists > 0 && <li>{t('rows_here', { count: counts.exists })}</li>}
          {counts.problem > 0 && <li className="text-bad">{t('rows_problem', { count: counts.problem })}</li>}
        </ul>
        {run.ignored.length > 0 && <p className="mt-3 break-words text-soft">{t('columns_ignored', { names: run.ignored.join(', ') })}</p>}
        <div className="mt-5 flex flex-wrap gap-3">
          {!done && counts.new > 0 && <Button busy={confirm.isPending} onClick={() => confirm.mutate()}>{t('bring_in_count', { count: counts.new })}</Button>}
          {done && <Link to={`/${run.kind}`} className={buttonLook()}>{t(`see_${run.kind}`)}</Link>}
          {counts.problem > 0 && <a href={`/api/v1/imports/${run.id}/skipped`} download className={buttonLook('plain')}>{t('download_to_mend')}</a>}
          {again}
        </div>
      </Panel>
      {run.problems.length > 0 && (
        <section aria-labelledby="problems">
          <h2 id="problems" className="mb-3 text-xl">{t('rows_to_mend')}</h2>
          <DataList label={t('rows_to_mend')} rows={run.problems.map((p) => ({ id: p.line, ...p }))} extra={[{ key: 'line', label: t('row'), render: (p) => <><span className="md:hidden">{t('row')} </span>{p.line}</> }, { key: 'what', label: t('what_is_wrong'), render: (p) => p.errors.join(' ') }]} />
          {counts.problem > run.problems.length && <p className="mt-2 text-soft">{t('only_first_shown', { count: run.problems.length })}</p>}
        </section>
      )}
    </div>
  )
}

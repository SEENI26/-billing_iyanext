import { type KeyboardEvent, type ReactNode, type Ref, useEffect, useId, useRef, useState } from 'react'
import { Field } from './components'
import { useLanguage } from './language'

interface Props<T> { label: string; hint?: ReactNode; error?: string | undefined; search: (text: string) => Promise<T[]>; onPick: (item: T) => void; name: (item: T) => string; about?: (item: T) => ReactNode; exact?: (item: T, text: string) => boolean; inputRef?: Ref<HTMLInputElement> }

/** Finds a record by typing or by scanning. A scanner types the code and presses Enter. */
export function Picker<T extends { id: number }>({ label, hint, error, search, onPick, name, about, exact, inputRef }: Props<T>) {
  const { t } = useLanguage()
  const list = useId()
  const [text, setText] = useState('')
  const [found, setFound] = useState<{ text: string; items: T[] } | null>(null)
  const [active, setActive] = useState(0)
  const latest = useRef('')
  const lookUp = useRef(search)
  lookUp.current = search

  const wanted = text.trim()
  latest.current = wanted
  const fresh = found !== null && found.text === wanted

  const run = async (q: string) => {
    const items = await lookUp.current(q).catch(() => [])
    // An answer to something no longer in the box is of no use.
    if (latest.current !== q) return null
    setFound({ text: q, items })
    setActive(0)
    return items
  }
  useEffect(() => {
    if (!wanted) return setFound(null)
    const timer = setTimeout(() => { void run(wanted) }, 250)
    return () => clearTimeout(timer)
  }, [wanted])

  const pick = (item: T) => { latest.current = ''; setText(''); setFound(null); onPick(item) }
  const press = async (e: KeyboardEvent) => {
    const items = fresh ? found.items : []
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault()
      if (items.length) setActive((active + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length)
    } else if (e.key === 'Escape' && wanted) {
      e.stopPropagation()
      setText('')
    } else if (e.key === 'Enter') {
      e.preventDefault()
      if (!wanted) return
      if (fresh && items[active]) return pick(items[active])
      // Pressed before the list was seen: take only what is beyond doubt.
      const now = await run(wanted)
      const sure = now?.filter((i) => exact?.(i, wanted)) ?? []
      if (sure.length === 1) pick(sure[0]!)
      else if (now?.length === 1) pick(now[0]!)
    }
  }

  return (
    <div className="relative">
      <Field label={label} hint={hint} error={error}>
        {(props) => (
          <input {...props} ref={inputRef} className="control" role="combobox" autoComplete="off" aria-autocomplete="list" aria-expanded={fresh} aria-controls={list}
            aria-activedescendant={fresh && found.items[active] ? `${list}-${found.items[active].id}` : undefined} value={text} onChange={(e) => setText(e.target.value)} onKeyDown={(e) => void press(e)} />
        )}
      </Field>
      {fresh && (
        <div className="absolute inset-x-0 top-full z-20 mt-1 max-h-72 overflow-y-auto rounded-control border border-rule bg-white shadow-lift">
          <ul id={list} role="listbox" aria-label={label}>
            {found.items.map((item, i) => (
              <li key={item.id} id={`${list}-${item.id}`} role="option" aria-selected={i === active} onMouseDown={(e) => e.preventDefault()} onClick={() => pick(item)} onMouseEnter={() => setActive(i)}
                className={`flex min-h-11 cursor-pointer flex-wrap items-center justify-between gap-x-4 px-4 py-2 ${i === active ? 'bg-carbon-wash' : ''}`}><span>{name(item)}</span><span className="figures text-soft">{about?.(item)}</span></li>
            ))}
          </ul>
          {found.items.length === 0 && <p role="status" className="px-4 py-3 text-soft">{t('nothing_matches')}</p>}
        </div>
      )}
    </div>
  )
}

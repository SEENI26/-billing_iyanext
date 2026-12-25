import { type ReactNode, useEffect, useId, useState } from 'react'
import { Controller, type FieldValues, type RegisterOptions, useForm } from 'react-hook-form'
import { Button, Field, Notice, Panel, SaveBar, Switch } from './components'
import { moneySign } from './format'
import { placeErrors } from './forms'
import { useLanguage } from './language'
import type { FieldDefinition } from './types'

/** Units that are words, so they need translating; the rest (%, kg) are the same in every language. */
const WORD_UNITS = ['days', 'months']

type Values = Record<string, unknown>
interface Props { fields: FieldDefinition[]; onSubmit?: (values: Values) => Promise<unknown> | unknown; defaultValues?: Values; readOnly?: boolean; submitLabel?: string; footer?: ReactNode
  /** Names already in use, offered while typing. Anything else may be typed too. */
  suggestions?: Record<string, string[]>
  /** Fields this form neither shows nor sends. */
  omit?: string[]
  /** Another way to save, beside the first. */
  second?: { label: string; onSubmit: (values: Values) => Promise<unknown> | unknown }
  /** Fields that belong together, each group on a card of its own. Whatever no group names comes last, as "More". */
  sections?: { title: string; keys: string[] }[]
  /** What other fields become when this one is typed. */
  derive?: (key: string, value: string) => Values | undefined
}

const grid = 'grid gap-x-5 gap-y-4 sm:grid-cols-2'
const empty = (field: FieldDefinition) => (field.type === 'boolean' ? false : field.type === 'multiselect' ? [] : '')

/** Draws whatever fields the business has. No screen names a field itself. */
export function DynamicForm({ fields: all, onSubmit, defaultValues, readOnly, submitLabel, footer, suggestions, omit, second, derive, sections }: Props) {
  const shown = omit ? all.filter((f) => !omit.includes(f.key)) : all
  const groups = sections && [...sections, { title: '', keys: shown.map((f) => f.key).filter((key) => !sections.some((s) => s.keys.includes(key))) }]
    .map((s) => ({ title: s.title, fields: shown.filter((f) => s.keys.includes(f.key)) })).filter((s) => s.fields.length > 0)
  const fields = groups ? groups.flatMap((s) => s.fields) : shown
  const id = useId()
  const { t, label, language } = useLanguage()
  // The catalogue writes money as ₹; a business may count in another.
  const unitText = (unit: string) => (WORD_UNITS.includes(unit) ? t(`unit_${unit}`) : unit === '₹' ? moneySign(language) : unit)
  const form = useForm<FieldValues>({ defaultValues: Object.fromEntries(fields.map((f) => [f.key, defaultValues?.[f.key] ?? empty(f)])) })
  const { errors, isSubmitting } = form.formState
  const [problem, setProblem] = useState<string | null>(null)

  useEffect(() => { form.clearErrors() }, [form, t])

  const submit = (send: Props['onSubmit']) => form.handleSubmit(async (values) => {
    const cleaned = Object.fromEntries(fields.map((f) => {
      const value = values[f.key]
      if (value === '' || value === undefined) return [f.key, null]
      // Decimals stay as text, so money is never rounded by the browser.
      return [f.key, f.type === 'number' ? Number(value) : value]
    }))
    setProblem(null)
    try {
      await send?.(cleaned)
    } catch (error) {
      setProblem(placeErrors(error, form.setError, fields.map((f) => f.key)))
    }
  })

  const rules = (field: FieldDefinition): RegisterOptions => {
    const { min, max, regex } = field.rules ?? {}
    const numeric = field.type === 'number' || field.type === 'decimal'
    return {
      onChange: (event: { target: { value: unknown } }) => { for (const [key, value] of Object.entries(derive?.(field.key, String(event.target.value)) ?? {})) form.setValue(key, value, { shouldValidate: form.formState.isSubmitted }) },
      validate: (value: unknown) => {
        const blank = value === '' || value === null || value === undefined || (Array.isArray(value) && value.length === 0)
        if (blank) return !field.is_required || t('fill_this')
        const text = String(value)
        if (field.type === 'number' && !/^-?\d+$/.test(text)) return t('whole_number')
        if (field.type === 'decimal' && !/^-?\d+(\.\d{1,4})?$/.test(text)) return t('valid_number')
        const size = numeric ? Number(text) : text.length
        if (field.type !== 'boolean' && min !== undefined && size < min) return t(numeric ? 'at_least' : 'at_least_characters', { min })
        if (field.type !== 'boolean' && max !== undefined && size > max) return t(numeric ? 'at_most' : 'at_most_characters', { max })
        if (regex && !new RegExp(regex, 'u').test(text)) return t('wrong_format')
        return true
      },
    }
  }

  const draw = (field: FieldDefinition) => {
    const error = errors[field.key]?.message as string | undefined
    const name = field.unit ? `${label(field)} (${unitText(field.unit)})` : label(field)
    if (field.type === 'boolean') {
      return <Controller key={field.key} control={form.control} name={field.key} rules={rules(field)} render={({ field: input }) => <div className="self-end"><Switch label={name} checked={Boolean(input.value)} onChange={input.onChange} {...(readOnly ? { disabled: true } : {})} />{error && <p className="text-bad">{error}</p>}</div>} />
    }
    if (field.type === 'multiselect') {
      return (
        <fieldset key={field.key} disabled={readOnly} className="sm:col-span-2">
          <legend className="mb-1 font-medium">{name}</legend>
          <div className="flex flex-wrap gap-x-5">{field.options?.map((o) => <label key={o.value} className="flex min-h-11 items-center gap-2"><input type="checkbox" value={o.value} className="size-5 accent-carbon" {...form.register(field.key, rules(field))} />{label(o)}</label>)}</div>
          {error && <p className="text-bad">{error}</p>}
        </fieldset>
      )
    }
    return (
      <Field key={field.key} label={name} error={error} optional={!field.is_required}>
        {(props) => field.type === 'select' ? (
          <select {...props} className="control" disabled={readOnly} {...form.register(field.key, rules(field))}>
            <option value="">{t('choose')}</option>
            {field.options?.map((o) => <option key={o.value} value={o.value}>{label(o)}</option>)}
          </select>
        ) : (
          <>
          <input {...props} list={suggestions?.[field.key]?.length ? `${id}-${field.key}` : undefined} className={`control ${field.type === 'number' || field.type === 'decimal' ? 'figures' : ''}`} readOnly={readOnly} type={field.type === 'date' ? 'date' : 'text'}
            inputMode={field.type === 'number' ? 'numeric' : field.type === 'decimal' ? 'decimal' : undefined} {...form.register(field.key, rules(field))} />
          {suggestions?.[field.key]?.length ? <datalist id={`${id}-${field.key}`}>{suggestions[field.key]!.map((name) => <option key={name} value={name} />)}</datalist> : null}
          </>
        )}
      </Field>
    )
  }

  // A preview sends nothing, and may itself stand inside a form.
  const Root = readOnly ? 'div' : 'form'
  return (
    <Root {...(readOnly ? {} : { onSubmit: submit(onSubmit), noValidate: true })}>
      {groups ? <div className="space-y-5">{groups.map((group) => <Panel key={group.title}><h2 className="mb-4 text-xl">{group.title || t('more')}</h2><div className={grid}>{group.fields.map(draw)}</div></Panel>)}</div> : <div className={grid}>{fields.map(draw)}</div>}
      {footer}
      {!readOnly && onSubmit && <SaveBar>{problem && <div className="w-full"><Notice tone="bad">{problem}</Notice></div>}<Button type="submit" busy={isSubmitting}>{submitLabel ?? t('save')}</Button>{second && <Button look="plain" busy={isSubmitting} onClick={() => void submit(second.onSubmit)()}>{second.label}</Button>}</SaveBar>}
    </Root>
  )
}

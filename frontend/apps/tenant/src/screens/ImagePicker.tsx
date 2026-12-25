import { Button, Chip, messageOf, useLanguage, useToast } from '@iyanext/ui'
import { useMutation } from '@tanstack/react-query'
import { useRef } from 'react'
import { api } from '../api'

export function uploadImage(path: string, file: File) {
  const body = new FormData()
  body.append('image', file)
  return api.post(path, body)
}

/** `path` is where the picture is read from, sent to and removed; `version` changes when the picture does. */
export function ImagePicker({ label, path, present, version, disabled, large, onChanged }: { label: string; path: string; present: boolean; version: string; disabled?: boolean; /** The picture leads, as on a record's own page. */ large?: boolean; onChanged: () => Promise<unknown> }) {
  const { t } = useLanguage()
  const toast = useToast()
  const input = useRef<HTMLInputElement>(null)
  const save = useMutation({
    mutationFn: async (file: File | null) => { await (file ? uploadImage(path, file) : api.delete(path)); await onChanged() },
    onSuccess: () => toast.show(t('saved')), onError: (e) => toast.show(messageOf(e, t('something_wrong')), 'bad'),
  })
  return (
    <div>
      {!large && <p className="mb-1.5 font-medium">{label}</p>}
      <div className="flex flex-wrap items-center gap-3">
        {large && !present && <Chip icon="package" className="size-24" />}
        {present && <img src={`/api/v1${path}?v=${encodeURIComponent(version)}`} alt={label} className={`rounded-control border border-rule bg-white object-contain p-1 ${large ? 'size-24' : 'h-16 max-w-40'}`} />}
        <input ref={input} type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" tabIndex={-1} aria-label={label} onChange={(e) => { const file = e.target.files?.[0]; if (file) save.mutate(file); e.target.value = '' }} />
        <Button look="plain" disabled={disabled} busy={save.isPending} onClick={() => input.current?.click()}>{t(present ? 'replace_image' : 'choose_image')}</Button>
        {present && <Button look="quiet" disabled={disabled || save.isPending} onClick={() => save.mutate(null)}>{t('remove')}</Button>}
      </div>
      <p className="mt-1 text-[0.94rem] text-soft">{t('image_hint')}</p>
    </div>
  )
}

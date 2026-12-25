import { useLanguage } from '@iyanext/ui'
import { Eye, EyeOff } from 'lucide-react'
import { type ComponentProps, useState } from 'react'

export function PasswordInput(props: ComponentProps<'input'>) {
  const { t } = useLanguage()
  const [shown, setShown] = useState(false)
  return (
    <div className="relative">
      <input {...props} type={shown ? 'text' : 'password'} className="control pr-12" />
      <button type="button" onClick={() => setShown(!shown)} aria-label={t(shown ? 'hide_password' : 'show_password')} className="absolute inset-y-0 right-0 grid w-11 place-items-center rounded-control text-soft hover:text-ink">{shown ? <EyeOff size={20} /> : <Eye size={20} />}</button>
    </div>
  )
}

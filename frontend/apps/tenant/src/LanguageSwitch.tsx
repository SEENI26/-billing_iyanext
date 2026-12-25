import { type Language, setLanguage, useLanguage } from '@iyanext/ui'
import { api } from './api'
import { queryClient } from './session'

export function LanguageSwitch({ signedIn, pill }: { signedIn?: boolean; pill?: boolean }) {
  const { language, t } = useLanguage()
  const choose = async (next: Language) => {
    if (signedIn) {
      const { data } = await api.patch('/auth/me', { language: next })
      queryClient.setQueryData(['me'], data.data)
    }
    await setLanguage(next)
  }
  const look = (on: boolean) => (pill
    ? `rounded-full px-3 sm:px-4 transition-colors ${on ? 'bg-carbon font-semibold text-white' : 'hover:bg-carbon-wash'}`
    : `rounded-control px-3 ${on ? 'font-semibold text-carbon underline decoration-2 underline-offset-4' : 'text-soft hover:text-ink'}`)
  return (
    <div role="group" aria-label={t('language')} className={`inline-flex ${pill ? 'shrink-0 rounded-full border border-rule bg-white p-0.5 sm:p-1' : ''}`}>
      {(['en', 'ta'] as const).map((l) => (
        <button key={l} type="button" lang={l} aria-pressed={language === l} onClick={() => void choose(l)} className={`min-h-11 ${look(language === l)}`}>{l === 'en' ? 'English' : 'தமிழ்'}</button>
      ))}
    </div>
  )
}

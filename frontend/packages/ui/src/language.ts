import i18next from 'i18next'
import { useCallback } from 'react'
import { initReactI18next, useTranslation } from 'react-i18next'
import en from './i18n/en.json'
import ta from './i18n/ta.json'
import type { Labelled, Language, Named } from './types'

const STORED = 'iyanext.language'
const stored = () => { try { return localStorage.getItem(STORED) } catch { return null } }

void i18next.use(initReactI18next).init({
  lng: stored() === 'ta' ? 'ta' : 'en', fallbackLng: 'en', resources: { en: { translation: en }, ta: { translation: ta } },
  keySeparator: false, nsSeparator: false, interpolation: { escapeValue: false }, initAsync: false,
})

const mark = (language: string) => { document.documentElement.lang = language }
mark(i18next.language)

export async function setLanguage(language: Language) {
  try { localStorage.setItem(STORED, language) } catch { /* private window: lasts for this visit */ }
  await i18next.changeLanguage(language)
  mark(language)
}

export const currentLanguage = () => i18next.language as Language
export const translate = (key: string) => i18next.t(key)

/** Interface text, plus the right-language label of anything that comes from the server. */
export function useLanguage() {
  const { t: lookUp, i18n } = useTranslation()
  // One function per language, so effects may depend on it.
  const t = useCallback((key: string, values: Record<string, string | number> = {}): string => lookUp(key, values), [lookUp])
  const language = i18n.language as Language
  return {
    t,
    language,
    label: (item: Labelled) => (language === 'ta' && item.label_ta) || item.label,
    named: (item: { name: string; name_ta?: string | null }) => (language === 'ta' && item.name_ta) || item.name,
    text: (enText: string, taText: string) => (language === 'ta' && taText) || enText,
    date: (iso: string, withTime = false) => new Intl.DateTimeFormat(language === 'ta' ? 'ta-IN' : 'en-IN', { dateStyle: 'medium', ...(withTime ? { timeStyle: 'short' as const } : {}) }).format(new Date(iso)),
  }
}
export type { Named }

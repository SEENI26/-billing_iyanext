import type { ReactNode } from 'react'
import { LanguageSwitch } from '../LanguageSwitch'

export function Brand() {
  return <p className="flex items-center gap-2.5 text-xl font-bold [font-stretch:80%]"><img src="/icon.svg" alt="" className="size-8" />Iyanext Billing</p>
}

/** The plain frame around a screen that stands between a person and their business. */
export function Outside({ children }: { children: ReactNode }) {
  return (
    <div className="min-h-dvh px-4 pb-10 sm:px-8">
      <header className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 py-4"><Brand /><LanguageSwitch /></header>
      <main className="mx-auto max-w-md pt-4 sm:pt-10">{children}</main>
    </div>
  )
}

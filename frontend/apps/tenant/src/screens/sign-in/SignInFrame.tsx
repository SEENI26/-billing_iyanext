import type { ReactNode } from 'react'
import { LanguageSwitch } from '../../LanguageSwitch'
import { Logo } from './Logo'
import { Showcase } from './Showcase'

/** The white card that holds the form. */
export const card = 'sign-in-arrive w-full rounded-[20px] border border-rule bg-white p-5 shadow-[0_18px_50px_-18px_rgb(20_38_75/0.22)] sm:p-9'

/** The IYANEXT page: its background, the logo and the language switch. */
export function SignInPage({ children }: { children: ReactNode }) {
  return (
    <div className="sign-in relative isolate flex min-h-dvh flex-col overflow-clip">
      <svg viewBox="0 0 1440 300" preserveAspectRatio="none" aria-hidden className="absolute inset-x-0 bottom-0 -z-10 h-[34vh] w-full max-lg:h-[18vh]">
        <path d="M0 96c210 10 330 104 560 134s430-10 600-98 200-92 280-112v280H0Z" fill="#e3edff" /><path d="M0 232c190-34 340 26 560 44s560 10 880-120v144H0Z" fill="#cfe0ff" />
      </svg>
      <header className="mx-auto flex w-full max-w-[94rem] flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 pt-4 sm:px-8 lg:px-12 lg:pt-6">
        <div className="flex items-center gap-2 sm:gap-4">
          <Logo className="w-28 sm:w-44 lg:w-52" />
          <span className="rounded-[8px] bg-carbon px-2 py-0.5 text-[0.94rem] font-semibold leading-tight text-white sm:px-2.5 sm:py-1 sm:text-lg">Billing</span>
        </div>
        <LanguageSwitch pill />
      </header>
      {children}
    </div>
  )
}

/** Signing in and getting back in: the product on one side, one card on the other. */
export function SignInFrame({ title, about, children, foot }: { title: string; about?: string; children: ReactNode; foot?: ReactNode }) {
  return (
    <SignInPage>
      <div className="mx-auto grid w-full max-w-[94rem] flex-1 gap-6 px-4 pb-8 pt-5 max-lg:content-start sm:px-8 lg:grid-cols-[minmax(0,55fr)_minmax(0,45fr)] lg:gap-12 lg:px-12 lg:pt-8 lg:short:pb-5 lg:short:pt-4">
        <Showcase />
        <main className={`${card} self-center justify-self-center sm:max-w-[34rem] lg:px-11 lg:py-8 lg:short:py-5`}>
          <div className="mb-5 flex flex-col items-center max-lg:hidden short:mb-3"><Logo className="w-56 short:w-40" /><p className="mt-1 text-lg font-semibold leading-tight text-carbon">Billing</p></div>
          <h1 className="text-center text-[1.7rem] font-bold text-[#14264b] sm:text-3xl [:lang(ta)_&]:text-2xl">{title}</h1>
          {about && <p className="mt-1 text-center text-soft">{about}</p>}
          <div className="mt-6 short:mt-4">{children}</div>
          {foot && <div className="mt-5 text-center short:mt-3">{foot}</div>}
        </main>
      </div>
    </SignInPage>
  )
}

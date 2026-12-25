import { Button, Icon, Notice, useLanguage, useToast } from '@iyanext/ui'
import { useMutation } from '@tanstack/react-query'
import { LogOut, Menu, X } from 'lucide-react'
import { type ReactNode, useEffect, useState } from 'react'
import { NavLink, useLocation } from 'react-router'
import { api } from './api'
import { LanguageSwitch } from './LanguageSwitch'
import { screenRegistry, visibleMenu } from './screenRegistry'
import { signOut, useApp, useMe } from './session'

export function Logo({ size = 'size-10' }: { size?: string }) {
  const { config } = useApp()
  return config.business.has_logo ? <img src={`/api/v1/settings/images/logo?v=${config.version}`} alt="" className={`${size} shrink-0 rounded-sm object-contain`} /> : null
}

export function Shell({ children }: { children: ReactNode }) {
  const { t, label } = useLanguage()
  const { config } = useApp()
  const { pathname } = useLocation()
  const [open, setOpen] = useState(false)
  useEffect(() => { setOpen(false); window.scrollTo(0, 0) }, [pathname])

  const menu = visibleMenu(config.menu)
  const groups = [...new Set(menu.map((m) => m.group))]
  const link = ({ isActive }: { isActive: boolean }) => `flex min-h-11 items-center gap-3 rounded-control px-3 py-2 ${isActive ? 'bg-carbon-wash font-semibold text-carbon' : 'hover:bg-desk'}`

  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:bg-white focus:p-3">{t('skip_to_content')}</a>
      <header className="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-rule bg-white px-4 py-2 lg:hidden">
        <div className="flex min-w-0 items-center gap-2"><Logo size="size-8" /><p className="truncate text-lg font-bold [font-stretch:80%]">{config.business.name}</p></div>
        <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-controls="menu" aria-label={t('menu')} className="rounded-control p-2.5 text-carbon hover:bg-carbon-wash">{open ? <X /> : <Menu />}</button>
      </header>

      {/* A tap on the page already open changes no address, so close on the tap itself too. */}
      <div id="menu" onClick={(e) => { if ((e.target as Element).closest('a')) setOpen(false) }} className={`${open ? 'fixed inset-x-0 bottom-0 top-[3.6rem] z-20 overflow-y-auto' : 'hidden'} border-rule bg-white p-3 lg:sticky lg:top-0 lg:flex lg:h-dvh lg:flex-col lg:overflow-y-auto lg:border-r`}>
        <div className="mb-4 hidden items-center gap-3 px-3 pt-2 lg:flex"><Logo /><p className="min-w-0 break-words text-xl font-bold leading-tight [font-stretch:80%]">{config.business.name}</p></div>
        <nav aria-label={t('menu')} className="flex-1">
          <NavLink to="/" end className={link}><Icon name="home" />{t('home')}</NavLink>
          {groups.map((group) => (
            <div key={group} className="mt-4">
              <p className="px-3 pb-1 text-soft">{t(`group_${group}`)}</p>
              {menu.filter((m) => m.group === group).map((m) => <NavLink key={m.screen} to={screenRegistry[m.screen]!.path} className={link}><Icon name={m.icon} />{label(m)}</NavLink>)}
            </div>
          ))}
        </nav>
        <div className="mt-6 border-t border-rule pt-3">
          <LanguageSwitch signedIn />
          <NavLink to="/account" className={link}><Icon name="user" />{t('my_account')}</NavLink>
          <button type="button" onClick={() => void signOut()} className="flex min-h-11 w-full items-center gap-3 rounded-control px-3 py-2 hover:bg-desk"><LogOut size={20} strokeWidth={1.75} />{t('sign_out')}</button>
        </div>
      </div>

      <main id="main" tabIndex={-1} className="min-w-0 px-4 py-5 outline-none sm:px-8 sm:py-8"><div className="mx-auto max-w-5xl">{children}</div></main>
    </div>
  )
}

export function Reminders() {
  const { t, date } = useLanguage()
  const { config } = useApp()
  const me = useMe().data!
  const toast = useToast()
  const resend = useMutation({ mutationFn: () => api.post('/auth/resend-verification'), onSuccess: () => toast.show(t('verification_sent')), onError: (e) => toast.show(e.message, 'bad') })
  const { status, ends_on, ends_soon } = config.business
  const ends = status === 'trial' || ends_soon ? ends_on : null

  if (me.email_verified && !ends) return null
  return (
    <div className="mb-6 space-y-2">
      {ends && <Notice tone={ends_soon ? 'warn' : undefined}>{t(status === 'trial' ? 'trial_until' : 'subscription_until', { date: date(ends) })}</Notice>}
      {!me.email_verified && <Notice tone="warn" action={<Button look="plain" busy={resend.isPending} onClick={() => resend.mutate()}>{t('send_again')}</Button>}>{t('verify_email', { email: me.email ?? '' })}</Notice>}
    </div>
  )
}
